<?php

namespace App\Models;

use App\Services\PrintServiceCatalog;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $order_number
 * @property string|null $tracking_code
 * @property int $print_shop_id
 * @property int $customer_id
 * @property string|null $walk_in_customer_name
 * @property string|null $walk_in_customer_contact
 * @property string|null $service_key
 * @property string $order_source
 * @property string $order_status
 * @property string $payment_status
 * @property string $payment_option
 * @property float $subtotal_amount
 * @property float $rush_fee_amount
 * @property float $discount_amount
 * @property float $total_amount
 * @property float $amount_paid
 * @property float $balance_due
 * @property float $refund_due
 * @property string $refund_status
 * @property bool $is_rush
 * @property CarbonInterface|null $target_completion_date
 * @property string|null $payment_proof_path
 * @property string|null $payment_reference_no
 * @property CarbonInterface|null $payment_verified_at
 * @property int|null $payment_verified_by
 * @property int|null $assigned_staff_id
 * @property string|null $assigned_machine
 * @property string $production_stage
 * @property CarbonInterface|null $production_started_at
 * @property CarbonInterface|null $production_completed_at
 * @property CarbonInterface|null $completed_at
 * @property string|null $staff_notes
 * @property string|null $rejection_reason
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'order_number',
    'tracking_code',
    'print_shop_id',
    'customer_id',
    'walk_in_customer_name',
    'walk_in_customer_contact',
    'service_key',
    'order_source',
    'order_status',
    'payment_status',
    'payment_option',
    'subtotal_amount',
    'rush_fee_amount',
    'discount_amount',
    'total_amount',
    'amount_paid',
    'balance_due',
    'refund_due',
    'refund_status',
    'is_rush',
    'target_completion_date',
    'payment_proof_path',
    'payment_reference_no',
    'payment_verified_at',
    'payment_verified_by',
    'assigned_staff_id',
    'assigned_machine',
    'production_stage',
    'production_started_at',
    'production_completed_at',
    'completed_at',
    'staff_notes',
    'rejection_reason',
])]
class Order extends Model
{
    // Order Lifecycle Statuses
    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_ON_HOLD = 'on_hold';

    public const STATUS_IN_QUEUE = 'in_queue';

    public const STATUS_IN_PRODUCTION = 'in_production';

    public const STATUS_QUALITY_CHECK = 'quality_check';

    public const STATUS_PARTIALLY_READY = 'partially_ready';

    public const STATUS_READY_FOR_PICKUP = 'ready_for_pickup';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    // Production Specific Sub-Stages
    public const STAGE_QUEUE = 'queue';

    public const STAGE_PRINTING = 'printing';

    public const STAGE_BINDING = 'binding';

    public const STAGE_QUALITY_CHECK = 'quality_check';

    public const STAGE_READY_FOR_PICKUP = 'ready_for_pickup';

    public const STAGE_COMPLETED = 'completed';

    // Payment Statuses
    public const PAYMENT_UNPAID = 'unpaid';

    public const PAYMENT_PENDING_VERIFICATION = 'pending_verification';

    public const PAYMENT_PARTIALLY_PAID = 'partially_paid';

    public const PAYMENT_VERIFIED_PAID = 'verified_paid';

    public const PAYMENT_PAID = 'verified_paid';

    public const PAYMENT_REJECTED = 'rejected';

    // Payment Options
    public const PAYMENT_OPTION_DOWNPAYMENT_50 = 'downpayment_50';

    public const PAYMENT_OPTION_FULL_100 = 'full_100';

    public const PAYMENT_OPTION_COUNTER_OFFLINE = 'counter_offline';

    // Refund Statuses
    public const REFUND_NONE = 'none';

    public const REFUND_MANUAL_PENDING = 'manual_refund_pending';

    public const REFUND_SETTLED = 'settled';

    // Order Sources
    public const SOURCE_ONLINE = 'online';

    public const SOURCE_WALK_IN_POS = 'walk_in_pos';

    /**
     * Determine whether this order originated from the Walk-In Counter POS.
     */
    public function isWalkInPos(): bool
    {
        return $this->order_source === self::SOURCE_WALK_IN_POS;
    }

    /**
     * Resolve the human-readable customer label for online or walk-in counter orders.
     */
    public function displayCustomerName(): string
    {
        if (is_string($this->walk_in_customer_name) && trim($this->walk_in_customer_name) !== '') {
            return trim($this->walk_in_customer_name);
        }

        return $this->customer->name ?? 'Walk-In Customer';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subtotal_amount' => 'float',
            'rush_fee_amount' => 'float',
            'discount_amount' => 'float',
            'total_amount' => 'float',
            'amount_paid' => 'float',
            'balance_due' => 'float',
            'refund_due' => 'float',
            'is_rush' => 'boolean',
            'target_completion_date' => 'date',
            'payment_verified_at' => 'datetime',
            'production_started_at' => 'datetime',
            'production_completed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Customer who placed the order.
     *
     * @return BelongsTo<User, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /**
     * Print shop fulfilling the order.
     *
     * @return BelongsTo<PrintShop, $this>
     */
    public function printShop(): BelongsTo
    {
        return $this->belongsTo(PrintShop::class);
    }

    /**
     * Line items within this order.
     *
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Payment ledger records submitted or settled for this order.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest();
    }

    /**
     * User who verified the payment.
     *
     * @return BelongsTo<User, $this>
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payment_verified_by');
    }

    /**
     * Production staff member assigned to the order.
     *
     * @return BelongsTo<User, $this>
     */
    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_staff_id');
    }

    /**
     * Generate unique sequential order number (e.g. ORD-2026-0001).
     */
    public static function generateOrderNumber(): string
    {
        $year = date('Y');
        $lastOrder = static::whereYear('created_at', $year)->latest('id')->first();
        $nextNum = $lastOrder ? ((int) substr($lastOrder->order_number, -4)) + 1 : 1;

        return sprintf('ORD-%s-%04d', $year, $nextNum);
    }

    /**
     * Generate a unique customer-facing tracking code (e.g. TRK-AB12CD34).
     */
    public static function generateTrackingCode(): string
    {
        do {
            $code = 'TRK-'.strtoupper(Str::random(8));
        } while (static::where('tracking_code', $code)->exists());

        return $code;
    }

    /**
     * Minimum required upfront payment amount (50% of total order value).
     */
    public function minimumUpfrontAmount(): float
    {
        return round(((float) $this->total_amount) * 0.50, 2);
    }

    /**
     * Determine whether this order contains items from more than one print service.
     */
    public function isMultiService(): bool
    {
        return $this->items
            ->map(fn (OrderItem $item): string => $item->resolvedServiceKey())
            ->unique()
            ->count() > 1;
    }

    /**
     * Human-readable service summary supporting both single and multi-service orders.
     */
    public function displayServiceLabel(): string
    {
        $keys = $this->items
            ->map(fn (OrderItem $item): string => $item->resolvedServiceKey())
            ->filter()
            ->unique()
            ->values();

        if ($keys->count() > 1) {
            return 'Multi-Service Order';
        }

        $key = $keys->first() ?? $this->service_key ?? 'printing_order';

        return PrintServiceCatalog::label($key);
    }

    /**
     * Check whether this order has any unverified proof older than the given hours.
     */
    public function hasAgingUnverifiedPayment(int $hours = 2): bool
    {
        if ($this->relationLoaded('payments')) {
            return $this->payments->contains(fn (Payment $payment): bool => $payment->isAging($hours));
        }

        $cutoff = now()->subHours($hours);

        return $this->payments()
            ->where('status', Payment::STATUS_PENDING)
            ->where(function ($query) use ($cutoff): void {
                $query->where('submitted_at', '<=', $cutoff)
                    ->orWhere(function ($nested) use ($cutoff): void {
                        $nested->whereNull('submitted_at')->where('created_at', '<=', $cutoff);
                    });
            })
            ->exists();
    }

    /**
     * Check if physical paper intake is pending for Cover-Only order.
     */
    public function isPaperIntakePending(): bool
    {
        $item = $this->items->first();

        return $item && $item->isCoverOnly() && ! $item->is_paper_received;
    }

    /**
     * Advance order to the next logical production stage.
     */
    public function advanceStage(?int $staffId = null, ?string $machine = null): void
    {
        $current = $this->production_stage ?? self::STAGE_QUEUE;

        if ($staffId) {
            $this->assigned_staff_id = $staffId;
        }
        if ($machine) {
            $this->assigned_machine = $machine;
        }

        switch ($current) {
            case self::STAGE_QUEUE:
                $this->production_stage = self::STAGE_PRINTING;
                $this->order_status = self::STATUS_IN_PRODUCTION;
                $this->production_started_at = $this->production_started_at ?? now();
                break;

            case self::STAGE_PRINTING:
                $this->production_stage = self::STAGE_BINDING;
                $this->order_status = self::STATUS_IN_PRODUCTION;
                break;

            case self::STAGE_BINDING:
                $this->production_stage = self::STAGE_QUALITY_CHECK;
                $this->order_status = self::STATUS_QUALITY_CHECK;
                break;

            case self::STAGE_QUALITY_CHECK:
                $this->production_stage = self::STAGE_READY_FOR_PICKUP;
                $this->order_status = self::STATUS_READY_FOR_PICKUP;
                $this->production_completed_at = now();
                break;

            case self::STAGE_READY_FOR_PICKUP:
                $this->production_stage = self::STAGE_COMPLETED;
                $this->order_status = self::STATUS_COMPLETED;
                $this->completed_at = $this->completed_at ?? now();
                if ($this->payment_status !== self::PAYMENT_VERIFIED_PAID && $this->payment_status !== self::PAYMENT_REJECTED) {
                    $this->payment_status = self::PAYMENT_VERIFIED_PAID;
                    $this->payment_verified_at = now();
                    if ($staffId) {
                        $this->payment_verified_by = $staffId;
                    }
                }
                break;
        }

        $this->save();
    }

    /**
     * Step back to the previous production stage (e.g. if QC fails).
     */
    public function stepBackStage(?string $reason = null): void
    {
        $current = $this->production_stage ?? self::STAGE_QUEUE;

        if ($reason) {
            $this->staff_notes = ($this->staff_notes ? $this->staff_notes."\n" : '').'['.now()->format('M d, H:i').'] QC Rejection: '.$reason;
        }

        switch ($current) {
            case self::STAGE_COMPLETED:
                $this->production_stage = self::STAGE_READY_FOR_PICKUP;
                $this->order_status = self::STATUS_READY_FOR_PICKUP;
                break;

            case self::STAGE_READY_FOR_PICKUP:
                $this->production_stage = self::STAGE_QUALITY_CHECK;
                $this->order_status = self::STATUS_QUALITY_CHECK;
                break;

            case self::STAGE_QUALITY_CHECK:
                $this->production_stage = self::STAGE_BINDING;
                $this->order_status = self::STATUS_IN_PRODUCTION;
                break;

            case self::STAGE_BINDING:
                $this->production_stage = self::STAGE_PRINTING;
                $this->order_status = self::STATUS_IN_PRODUCTION;
                break;

            case self::STAGE_PRINTING:
                $this->production_stage = self::STAGE_QUEUE;
                $this->order_status = self::STATUS_IN_QUEUE;
                break;
        }

        $this->save();
    }

    /**
     * Human-readable label for production stage.
     */
    public function stageLabel(): string
    {
        return match ($this->production_stage) {
            self::STAGE_PRINTING => 'Printing in Progress',
            self::STAGE_BINDING => 'Cover Assembly & Stamping',
            self::STAGE_QUALITY_CHECK => 'Quality Inspection (QC)',
            self::STAGE_READY_FOR_PICKUP => 'Ready for Pickup',
            self::STAGE_COMPLETED => 'Order Completed & Received',
            default => 'Queued for Production',
        };
    }

    /**
     * Get the 1-indexed stage number (1 to 5) for the customer progress stepper.
     */
    public function currentStageIndex(): int
    {
        // Check fine-grained production stage if available
        if ($this->production_stage) {
            return match ($this->production_stage) {
                self::STAGE_QUEUE => 2,
                self::STAGE_PRINTING, self::STAGE_BINDING => 3,
                self::STAGE_QUALITY_CHECK => 4,
                self::STAGE_READY_FOR_PICKUP, self::STAGE_COMPLETED => 5,
                default => 2,
            };
        }

        return match ($this->order_status) {
            self::STATUS_PENDING_PAYMENT => 1,
            self::STATUS_IN_QUEUE => 2,
            self::STATUS_IN_PRODUCTION => 3,
            self::STATUS_QUALITY_CHECK => 4,
            self::STATUS_READY_FOR_PICKUP, self::STATUS_COMPLETED => 5,
            default => 1,
        };
    }

    /**
     * Synchronize parent order lifecycle status and stage from constituent item states.
     */
    public function syncParentStateFromItems(): void
    {
        if ($this->order_status === self::STATUS_CANCELLED) {
            return;
        }

        $items = $this->items()->get();
        if ($items->isEmpty()) {
            return;
        }

        $totalCount = $items->count();
        $claimedCount = $items->filter(fn (OrderItem $item): bool => $item->isClaimed())->count();
        $readyCount = $items->filter(fn (OrderItem $item): bool => $item->isReadyForPickup())->count();
        $onHoldCount = $items->filter(fn (OrderItem $item): bool => ($item->production_stage ?? OrderItem::STAGE_QUEUE) === OrderItem::STAGE_ON_HOLD)->count();
        $printingCount = $items->filter(fn (OrderItem $item): bool => in_array($item->production_stage ?? OrderItem::STAGE_QUEUE, [OrderItem::STAGE_PRINTING, OrderItem::STAGE_BINDING], true))->count();
        $qcCount = $items->filter(fn (OrderItem $item): bool => ($item->production_stage ?? OrderItem::STAGE_QUEUE) === OrderItem::STAGE_QUALITY_CHECK)->count();

        if ($claimedCount === $totalCount && (float) $this->balance_due <= 0.001) {
            $this->order_status = self::STATUS_COMPLETED;
            $this->production_stage = self::STAGE_COMPLETED;
            $this->production_completed_at = $this->production_completed_at ?? now();
            $this->completed_at = $this->completed_at ?? now();
        } elseif (($readyCount + $claimedCount) > 0 && ($readyCount + $claimedCount) < $totalCount) {
            $this->order_status = self::STATUS_PARTIALLY_READY;
            if ($printingCount > 0) {
                $this->production_stage = $items->contains('production_stage', OrderItem::STAGE_BINDING)
                    ? self::STAGE_BINDING
                    : self::STAGE_PRINTING;
            } elseif ($qcCount > 0) {
                $this->production_stage = self::STAGE_QUALITY_CHECK;
            } elseif ($readyCount > 0) {
                $this->production_stage = self::STAGE_READY_FOR_PICKUP;
            } else {
                $this->production_stage = self::STAGE_QUEUE;
            }
        } elseif (($readyCount + $claimedCount) === $totalCount && $readyCount > 0) {
            $this->order_status = self::STATUS_READY_FOR_PICKUP;
            $this->production_stage = self::STAGE_READY_FOR_PICKUP;
            $this->production_completed_at = $this->production_completed_at ?? now();
        } elseif ($this->order_status === self::STATUS_PENDING_PAYMENT) {
            $this->save();

            return;
        } elseif ($onHoldCount > 0 && ($onHoldCount + $claimedCount) === $totalCount) {
            $this->order_status = self::STATUS_ON_HOLD;
        } elseif ($printingCount > 0) {
            $this->order_status = self::STATUS_IN_PRODUCTION;
            $this->production_stage = $items->contains('production_stage', OrderItem::STAGE_BINDING)
                ? self::STAGE_BINDING
                : self::STAGE_PRINTING;
            $this->production_started_at = $this->production_started_at ?? now();
        } elseif ($qcCount > 0) {
            $this->order_status = self::STATUS_QUALITY_CHECK;
            $this->production_stage = self::STAGE_QUALITY_CHECK;
        } else {
            $this->order_status = self::STATUS_IN_QUEUE;
            $this->production_stage = self::STAGE_QUEUE;
        }

        $this->save();
    }

    /**
     * Get user-friendly status badge styling classes.
     */
    public function statusBadgeColor(): string
    {
        return match ($this->order_status) {
            self::STATUS_PENDING_PAYMENT => 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800',
            self::STATUS_ON_HOLD => 'bg-rose-50 text-rose-800 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-800',
            self::STATUS_IN_QUEUE => 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800',
            self::STATUS_IN_PRODUCTION => 'bg-indigo-50 text-indigo-800 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800',
            self::STATUS_QUALITY_CHECK => 'bg-cyan-50 text-cyan-800 border-cyan-200 dark:bg-cyan-950/60 dark:text-cyan-300 dark:border-cyan-800',
            self::STATUS_PARTIALLY_READY => 'bg-teal-50 text-teal-800 border-teal-200 dark:bg-teal-950/60 dark:text-teal-300 dark:border-teal-800',
            self::STATUS_READY_FOR_PICKUP, self::STATUS_COMPLETED => 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800',
            self::STATUS_CANCELLED => 'bg-rose-50 text-rose-800 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-800',
            default => 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        };
    }

    /**
     * Human-readable label for payment status.
     */
    public function paymentStatusLabel(): string
    {
        return match ($this->payment_status) {
            self::PAYMENT_VERIFIED_PAID => 'Verified Paid',
            self::PAYMENT_PARTIALLY_PAID => 'Partially Paid (DP Verified)',
            self::PAYMENT_PENDING_VERIFICATION => 'Pending Verification',
            self::PAYMENT_UNPAID => 'Pay at Counter (Unpaid)',
            self::PAYMENT_REJECTED => 'Payment Rejected',
            default => ucfirst(str_replace('_', ' ', $this->payment_status)),
        };
    }

    /**
     * Get user-friendly payment status badge styling classes.
     */
    public function paymentStatusBadgeColor(): string
    {
        return match ($this->payment_status) {
            self::PAYMENT_VERIFIED_PAID => 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800',
            self::PAYMENT_PARTIALLY_PAID => 'bg-sky-50 text-sky-800 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800',
            self::PAYMENT_PENDING_VERIFICATION => 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800',
            self::PAYMENT_UNPAID => 'bg-orange-50 text-orange-800 border-orange-200 dark:bg-orange-950/60 dark:text-orange-300 dark:border-orange-800',
            self::PAYMENT_REJECTED => 'bg-rose-50 text-rose-800 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-800',
            default => 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700',
        };
    }
}
