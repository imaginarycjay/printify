<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Printer;
use App\Models\PrintSpoolJob;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DirectPrintBridgeService
{
    public function __construct(
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Generate and hash a new bearer pairing token for a shop printer workstation.
     */
    public function generatePairingToken(Printer $printer, User $actor): string
    {
        $rawToken = 'pqb_'.Str::random(48);

        $printer->update([
            'connection_mode' => Printer::CONNECTION_BRIDGE,
            'bridge_token_hash' => hash('sha256', $rawToken),
        ]);

        $this->auditLogger->log(
            action: 'print_bridge.token_rotated',
            auditable: $printer,
            printShopId: $printer->print_shop_id,
            actor: $actor,
            metadata: [
                'printer_id' => $printer->id,
                'printer_name' => $printer->name,
                'bridge_device_name' => $printer->bridge_device_name,
            ],
        );

        return $rawToken;
    }

    /**
     * Resolve a paired printer strictly from its bearer token.
     */
    public function authenticateByToken(?string $rawToken): ?Printer
    {
        if (! is_string($rawToken) || trim($rawToken) === '') {
            return null;
        }

        $hash = hash('sha256', trim($rawToken));

        return Printer::query()
            ->where('connection_mode', Printer::CONNECTION_BRIDGE)
            ->where('bridge_token_hash', $hash)
            ->first();
    }

    /**
     * Record a live heartbeat from a paired local bridge agent.
     *
     * @param  array<string, mixed>  $meta
     */
    public function recordHeartbeat(Printer $printer, array $meta = []): Printer
    {
        $sanitizedMeta = array_filter([
            'host_os' => isset($meta['host_os']) && is_string($meta['host_os']) ? Str::limit(trim($meta['host_os']), 80, '') : null,
            'agent_version' => isset($meta['agent_version']) && is_string($meta['agent_version']) ? Str::limit(trim($meta['agent_version']), 40, '') : null,
            'device_name' => isset($meta['device_name']) && is_string($meta['device_name']) ? Str::limit(trim($meta['device_name']), 160, '') : $printer->bridge_device_name,
            'simulated' => isset($meta['simulated']) ? (bool) $meta['simulated'] : false,
        ], static fn (mixed $v): bool => $v !== null);

        $printer->update([
            'bridge_last_seen_at' => now(),
            'bridge_meta' => $sanitizedMeta,
        ]);

        return $printer->fresh() ?? $printer;
    }

    /**
     * Queue a locked silent hardware print job for an assigned bridge printer.
     *
     * @throws ValidationException
     */
    public function dispatchSpoolJob(OrderItem $item, Printer $printer, User $actor): PrintSpoolJob
    {
        $item->loadMissing('order');
        $order = $item->order;
        abort_unless($order instanceof Order, 404);
        abort_unless($printer->print_shop_id === $order->print_shop_id, 403, 'Printer does not belong to this shop.');

        $actorShop = $actor->operationalShop();
        abort_unless($actorShop !== null && $actorShop->id === $order->print_shop_id, 403);

        if (! $printer->isBridgeMode()) {
            throw ValidationException::withMessages([
                'printer' => 'This printer is configured for Inline Browser mode. Enable Direct Print Bridge in Shop Settings first.',
            ]);
        }

        if (! $printer->isOnline()) {
            throw ValidationException::withMessages([
                'printer' => "Printer {$printer->name} is currently {$printer->status}. Reassign to an online printer first.",
            ]);
        }

        $path = $item->document_file_path;
        if (! is_string($path) || $path === '' || $item->file_purged_at !== null || ! Storage::disk('local')->exists($path)) {
            throw ValidationException::withMessages([
                'document' => 'Artwork file is unavailable or has already been purged.',
            ]);
        }

        $colorMode = (string) ($item->custom_fields_data['color_mode'] ?? ($item->color_pages_count > 0 && $item->bw_pages_count > 0 ? 'mixed' : ($item->color_pages_count > 0 ? 'color' : 'bw')));

        $jobTicket = [
            'order_number' => $order->order_number,
            'tracking_code' => $order->tracking_code,
            'document_name' => $item->document_original_name ?: basename($path),
            'printer_queue' => $printer->bridge_device_name ?: $printer->name,
            'copies' => max(1, (int) $item->copies_count),
            'paper_size' => (string) ($item->paper_size ?: 'A4'),
            'duplex' => $item->isDuplex(),
            'color_mode' => $colorMode,
            'bw_pages_count' => (int) $item->bw_pages_count,
            'color_pages_count' => (int) $item->color_pages_count,
            'total_pages_count' => (int) $item->total_pages_count,
            'custom_color_pages' => (string) ($item->custom_fields_data['custom_color_pages'] ?? ''),
        ];

        $job = PrintSpoolJob::create([
            'print_shop_id' => $order->print_shop_id,
            'printer_id' => $printer->id,
            'order_item_id' => $item->id,
            'dispatched_by' => $actor->id,
            'status' => PrintSpoolJob::STATUS_QUEUED,
            'job_ticket' => $jobTicket,
        ]);

        $this->auditLogger->log(
            action: 'print_bridge.dispatched',
            auditable: $job,
            printShopId: $order->print_shop_id,
            actor: $actor,
            metadata: [
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'printer_id' => $printer->id,
                'printer_name' => $printer->name,
                'copies' => $jobTicket['copies'],
                'paper_size' => $jobTicket['paper_size'],
                'duplex' => $jobTicket['duplex'],
            ],
        );

        return $job;
    }

    /**
     * Atomically claim the oldest queued spool job for a paired printer.
     */
    public function claimNextJob(Printer $printer): ?PrintSpoolJob
    {
        return DB::transaction(function () use ($printer): ?PrintSpoolJob {
            $job = PrintSpoolJob::query()
                ->where('printer_id', $printer->id)
                ->where('print_shop_id', $printer->print_shop_id)
                ->where('status', PrintSpoolJob::STATUS_QUEUED)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (! $job instanceof PrintSpoolJob) {
                return null;
            }

            $job->update([
                'status' => PrintSpoolJob::STATUS_CLAIMED,
                'claimed_at' => now(),
            ]);

            return $job->fresh() ?? $job;
        });
    }

    /**
     * Update spool job status reported by the paired local print bridge agent.
     */
    public function updateJobStatus(PrintSpoolJob $job, Printer $printer, string $status, ?string $errorMessage = null): PrintSpoolJob
    {
        abort_unless(
            $job->printer_id === $printer->id && $job->print_shop_id === $printer->print_shop_id,
            403,
            'Spool job does not belong to this paired printer.'
        );

        $valid = [
            PrintSpoolJob::STATUS_PRINTING,
            PrintSpoolJob::STATUS_COMPLETED,
            PrintSpoolJob::STATUS_FAILED,
            PrintSpoolJob::STATUS_CANCELLED,
        ];
        abort_unless(in_array($status, $valid, true), 422, 'Unsupported spool status transition.');

        $updates = [
            'status' => $status,
            'error_message' => $status === PrintSpoolJob::STATUS_FAILED ? Str::limit((string) ($errorMessage ?: 'Spooler error'), 1000) : null,
        ];

        if ($status === PrintSpoolJob::STATUS_COMPLETED) {
            $updates['completed_at'] = now();
        }

        $job->update($updates);

        $this->auditLogger->log(
            action: 'print_bridge.'.$status,
            auditable: $job,
            printShopId: $job->print_shop_id,
            metadata: [
                'printer_id' => $printer->id,
                'order_item_id' => $job->order_item_id,
                'error_message' => $updates['error_message'],
            ],
        );

        return $job->fresh() ?? $job;
    }
}
