<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PlatformSetting;
use App\Models\PrintShop;
use App\Models\User;
use App\Notifications\StorageQuotaWarningNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class StorageTelemetryService
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Determine exact byte size for an uploaded file or stored local disk path.
     */
    public function resolveFileSizeBytes(?string $path = null, ?UploadedFile $uploadedFile = null): int
    {
        if ($uploadedFile !== null) {
            $size = $uploadedFile->getSize();
            if (is_int($size) && $size > 0) {
                return $size;
            }
        }

        if (is_string($path) && $path !== '' && ! str_contains($path, '..')) {
            try {
                if (Storage::disk('local')->exists($path)) {
                    return max(0, (int) Storage::disk('local')->size($path));
                }
            } catch (\Throwable) {
                return 0;
            }
        }

        return 0;
    }

    /**
     * Format bytes into a concise human-readable unit string.
     */
    public static function formatBytes(int $bytes): string
    {
        $safe = max(0, $bytes);

        if ($safe >= 1073741824) {
            return number_format($safe / 1073741824, 2).' GB';
        }

        if ($safe >= 1048576) {
            return number_format($safe / 1048576, 2).' MB';
        }

        if ($safe >= 1024) {
            return number_format($safe / 1024, 1).' KB';
        }

        return $safe.' B';
    }

    /**
     * Compute live storage telemetry and retention health for a single print shop.
     *
     * @return array{
     *     shop_id: int,
     *     shop_name: string,
     *     approval_status: string,
     *     active_artwork_files: int,
     *     active_artwork_bytes: int,
     *     payment_proof_files: int,
     *     payment_proof_bytes: int,
     *     total_used_bytes: int,
     *     quota_mb: int,
     *     quota_bytes: int,
     *     usage_percent: float,
     *     purge_eligible_files: int,
     *     purge_eligible_bytes: int,
     *     expiring_soon_files: int,
     *     reclaimed_bytes_total: int,
     *     retention_days: int,
     *     is_warning: bool,
     *     is_full: bool
     * }
     */
    public function shopSummary(PrintShop $shop, ?PlatformSetting $settings = null): array
    {
        $settings ??= PlatformSetting::current();
        $retentionDays = $shop->effectiveFileRetentionDays($settings);
        $quotaMb = $shop->effectiveStorageQuotaMb($settings);
        $quotaBytes = $quotaMb * 1048576;
        $warningThreshold = max(1, min(100, (int) ($settings->storage_warning_threshold_percent ?: 80)));

        $activeArtworkItems = OrderItem::query()
            ->whereNull('file_purged_at')
            ->whereNotNull('document_file_path')
            ->whereHas('order', fn ($query) => $query->where('print_shop_id', $shop->id))
            ->with(['order:id,order_status,completed_at'])
            ->get(['id', 'order_id', 'document_file_path', 'document_file_size_bytes', 'production_stage']);

        $activeArtworkFiles = 0;
        $activeArtworkBytes = 0;
        $purgeEligibleFiles = 0;
        $purgeEligibleBytes = 0;
        $expiringSoonFiles = 0;

        $cutoff = now()->subDays($retentionDays);
        $soonCutoff = now()->subDays(max(0, $retentionDays - 3));

        foreach ($activeArtworkItems as $item) {
            $activeArtworkFiles++;
            $bytes = $item->document_file_size_bytes !== null
                ? (int) $item->document_file_size_bytes
                : $this->resolveFileSizeBytes($item->document_file_path);
            $activeArtworkBytes += $bytes;

            $order = $item->order;
            if ($order !== null && $order->order_status === Order::STATUS_COMPLETED && $order->completed_at !== null) {
                if ($order->completed_at->lte($cutoff)) {
                    $purgeEligibleFiles++;
                    $purgeEligibleBytes += $bytes;
                } elseif ($order->completed_at->lte($soonCutoff)) {
                    $expiringSoonFiles++;
                }
            }
        }

        $paymentProofs = Payment::query()
            ->where('print_shop_id', $shop->id)
            ->whereNotNull('proof_path')
            ->get(['id', 'proof_path', 'proof_file_size_bytes']);

        $paymentProofFiles = 0;
        $paymentProofBytes = 0;
        $seenProofPaths = [];

        foreach ($paymentProofs as $payment) {
            $path = (string) $payment->proof_path;
            $seenProofPaths[$path] = true;
            $paymentProofFiles++;
            $paymentProofBytes += $payment->proof_file_size_bytes !== null
                ? (int) $payment->proof_file_size_bytes
                : $this->resolveFileSizeBytes($path);
        }

        // Also include legacy orders with payment_proof_path stored directly on orders table.
        $legacyOrderProofs = Order::query()
            ->where('print_shop_id', $shop->id)
            ->whereNotNull('payment_proof_path')
            ->pluck('payment_proof_path');

        foreach ($legacyOrderProofs as $legacyPath) {
            if (! is_string($legacyPath) || $legacyPath === '' || isset($seenProofPaths[$legacyPath])) {
                continue;
            }
            $seenProofPaths[$legacyPath] = true;
            $paymentProofFiles++;
            $paymentProofBytes += $this->resolveFileSizeBytes($legacyPath);
        }

        $totalUsedBytes = $activeArtworkBytes + $paymentProofBytes;
        $usagePercent = $quotaBytes > 0 ? round(min(999.9, ($totalUsedBytes / $quotaBytes) * 100), 1) : 0.0;

        $reclaimedBytesTotal = (int) AuditLog::query()
            ->where('print_shop_id', $shop->id)
            ->where('action', 'files.purged')
            ->get(['metadata'])
            ->sum(static fn (AuditLog $log): int => (int) ($log->metadata['freed_bytes'] ?? 0));

        return [
            'shop_id' => $shop->id,
            'shop_name' => $shop->name,
            'approval_status' => (string) $shop->getAttribute('approval_status'),
            'active_artwork_files' => $activeArtworkFiles,
            'active_artwork_bytes' => $activeArtworkBytes,
            'payment_proof_files' => $paymentProofFiles,
            'payment_proof_bytes' => $paymentProofBytes,
            'total_used_bytes' => $totalUsedBytes,
            'quota_mb' => $quotaMb,
            'quota_bytes' => $quotaBytes,
            'usage_percent' => $usagePercent,
            'purge_eligible_files' => $purgeEligibleFiles,
            'purge_eligible_bytes' => $purgeEligibleBytes,
            'expiring_soon_files' => $expiringSoonFiles,
            'reclaimed_bytes_total' => $reclaimedBytesTotal,
            'retention_days' => $retentionDays,
            'is_warning' => $usagePercent >= $warningThreshold,
            'is_full' => $totalUsedBytes >= $quotaBytes,
        ];
    }

    /**
     * Compute platform-wide storage telemetry across all tenants (storage metadata only, zero financial data).
     *
     * @return array{
     *     total_used_bytes: int,
     *     total_quota_bytes: int,
     *     total_active_files: int,
     *     total_artwork_files: int,
     *     total_payment_proofs: int,
     *     total_purge_eligible_files: int,
     *     total_purge_eligible_bytes: int,
     *     total_expiring_soon_files: int,
     *     total_reclaimed_bytes: int,
     *     shops: list<array<string, mixed>>
     * }
     */
    public function platformSummary(): array
    {
        $settings = PlatformSetting::current();
        $shops = PrintShop::query()
            ->where(function ($query): void {
                $query->where('approval_status', PrintShop::STATUS_APPROVED)
                    ->where('is_setup_completed', true)
                    ->orWhereHas('orders');
            })
            ->orderBy('name')
            ->get();

        $totalUsedBytes = 0;
        $totalQuotaBytes = 0;
        $totalArtworkFiles = 0;
        $totalPaymentProofs = 0;
        $totalPurgeEligibleFiles = 0;
        $totalPurgeEligibleBytes = 0;
        $totalExpiringSoonFiles = 0;
        $totalReclaimedBytes = 0;
        $rows = [];

        foreach ($shops as $shop) {
            $row = $this->shopSummary($shop, $settings);
            $totalUsedBytes += $row['total_used_bytes'];
            $totalQuotaBytes += $row['quota_bytes'];
            $totalArtworkFiles += $row['active_artwork_files'];
            $totalPaymentProofs += $row['payment_proof_files'];
            $totalPurgeEligibleFiles += $row['purge_eligible_files'];
            $totalPurgeEligibleBytes += $row['purge_eligible_bytes'];
            $totalExpiringSoonFiles += $row['expiring_soon_files'];
            $totalReclaimedBytes += $row['reclaimed_bytes_total'];
            $rows[] = $row;
        }

        usort($rows, static fn (array $a, array $b): int => $b['total_used_bytes'] <=> $a['total_used_bytes']);

        return [
            'total_used_bytes' => $totalUsedBytes,
            'total_quota_bytes' => $totalQuotaBytes,
            'total_active_files' => $totalArtworkFiles + $totalPaymentProofs,
            'total_artwork_files' => $totalArtworkFiles,
            'total_payment_proofs' => $totalPaymentProofs,
            'total_purge_eligible_files' => $totalPurgeEligibleFiles,
            'total_purge_eligible_bytes' => $totalPurgeEligibleBytes,
            'total_expiring_soon_files' => $totalExpiringSoonFiles,
            'total_reclaimed_bytes' => $totalReclaimedBytes,
            'shops' => $rows,
        ];
    }

    /**
     * Guard against exceeding a print shop's allocated storage quota and fire a warning alert when nearing capacity.
     *
     * @throws ValidationException
     */
    public function assertShopHasStorageCapacity(PrintShop $shop, int $incomingBytes, string $field = 'document_file'): void
    {
        if ($incomingBytes <= 0) {
            return;
        }

        $settings = PlatformSetting::current();
        $summary = $this->shopSummary($shop, $settings);
        $projectedBytes = $summary['total_used_bytes'] + $incomingBytes;

        if ($projectedBytes > $summary['quota_bytes']) {
            $usedLabel = self::formatBytes($summary['total_used_bytes']);
            $quotaLabel = self::formatBytes($summary['quota_bytes']);

            throw ValidationException::withMessages([
                $field => "This print shop has reached its storage quota ({$usedLabel} / {$quotaLabel}). Ask the shop to purge completed files or contact support.",
            ]);
        }

        $warningThreshold = max(1, min(100, (int) ($settings->storage_warning_threshold_percent ?: 80)));
        $projectedPercent = $summary['quota_bytes'] > 0
            ? round(($projectedBytes / $summary['quota_bytes']) * 100, 1)
            : 0.0;

        if ($projectedPercent >= $warningThreshold) {
            $shop->loadMissing('user');
            $owner = $shop->user;
            if ($owner instanceof User) {
                $recentlyNotified = $owner->notifications()
                    ->where('type', StorageQuotaWarningNotification::class)
                    ->where('created_at', '>=', now()->subDay())
                    ->exists();

                if (! $recentlyNotified) {
                    $owner->notify(new StorageQuotaWarningNotification(
                        shop: $shop,
                        usagePercent: $projectedPercent,
                        usedLabel: self::formatBytes($projectedBytes),
                        quotaLabel: self::formatBytes($summary['quota_bytes']),
                    ));
                }
            }
        }
    }

    /**
     * Purge expired customer artwork files past each shop's completion-gated retention window while preserving receipts.
     *
     * @return array{purged_files: int, freed_bytes: int}
     */
    public function purgeExpiredFiles(?int $printShopId = null, ?User $actor = null): array
    {
        $settings = PlatformSetting::current();
        $purgedFiles = 0;
        $freedBytes = 0;

        OrderItem::query()
            ->whereNull('file_purged_at')
            ->whereNotNull('document_file_path')
            ->whereHas('order', function ($query) use ($printShopId): void {
                if ($printShopId !== null) {
                    $query->where('print_shop_id', $printShopId);
                }

                $query->where('order_status', Order::STATUS_COMPLETED)
                    ->whereNotNull('completed_at')
                    ->whereDoesntHave('items', function ($itemQuery): void {
                        $itemQuery->whereIn('production_stage', [
                            OrderItem::STAGE_QUEUE,
                            OrderItem::STAGE_ON_HOLD,
                            OrderItem::STAGE_PRINTING,
                            OrderItem::STAGE_BINDING,
                            OrderItem::STAGE_QUALITY_CHECK,
                            OrderItem::STAGE_READY_FOR_PICKUP,
                        ]);
                    });
            })
            ->with(['order.printShop'])
            ->orderBy('id')
            ->chunkById(100, function ($items) use ($settings, $actor, &$purgedFiles, &$freedBytes): void {
                foreach ($items as $item) {
                    $order = $item->order;
                    $shop = $order?->printShop;

                    if (! $order instanceof Order || $shop === null || $order->completed_at === null) {
                        continue;
                    }

                    $retentionDays = $shop->effectiveFileRetentionDays($settings);
                    $cutoff = now()->subDays($retentionDays);

                    if ($order->completed_at->gt($cutoff)) {
                        continue;
                    }

                    $path = $item->document_file_path;
                    $itemFreedBytes = $item->document_file_size_bytes !== null
                        ? (int) $item->document_file_size_bytes
                        : $this->resolveFileSizeBytes($path);

                    if (is_string($path) && $path !== '' && ! str_contains($path, '..') && Storage::disk('local')->exists($path)) {
                        $diskSize = $this->resolveFileSizeBytes($path);
                        if ($diskSize > 0) {
                            $itemFreedBytes = $diskSize;
                        }
                        Storage::disk('local')->delete($path);
                    }

                    $item->update([
                        'file_purged_at' => now(),
                        'document_file_size_bytes' => 0,
                    ]);

                    $purgedFiles++;
                    $freedBytes += $itemFreedBytes;

                    $this->auditLogger->log(
                        action: 'files.purged',
                        auditable: $item,
                        printShopId: $shop->id,
                        actor: $actor,
                        metadata: [
                            'order_id' => $order->id,
                            'order_number' => $order->order_number,
                            'retention_days' => $retentionDays,
                            'freed_bytes' => $itemFreedBytes,
                            'completed_at' => $order->completed_at->toIso8601String(),
                            'trigger' => $actor !== null ? 'manual_admin' : 'scheduled',
                        ],
                    );
                }
            });

        return [
            'purged_files' => $purgedFiles,
            'freed_bytes' => $freedBytes,
        ];
    }
}
