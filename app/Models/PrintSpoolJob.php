<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $print_shop_id
 * @property int $printer_id
 * @property int $order_item_id
 * @property int|null $dispatched_by
 * @property string $status
 * @property array<string, mixed> $job_ticket
 * @property string|null $error_message
 * @property CarbonInterface|null $claimed_at
 * @property CarbonInterface|null $completed_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'print_shop_id',
    'printer_id',
    'order_item_id',
    'dispatched_by',
    'status',
    'job_ticket',
    'error_message',
    'claimed_at',
    'completed_at',
])]
class PrintSpoolJob extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_CLAIMED = 'claimed';

    public const STATUS_PRINTING = 'printing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'print_shop_id' => 'integer',
            'printer_id' => 'integer',
            'order_item_id' => 'integer',
            'dispatched_by' => 'integer',
            'job_ticket' => 'array',
            'claimed_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<PrintShop, $this>
     */
    public function printShop(): BelongsTo
    {
        return $this->belongsTo(PrintShop::class);
    }

    /**
     * @return BelongsTo<Printer, $this>
     */
    public function printer(): BelongsTo
    {
        return $this->belongsTo(Printer::class);
    }

    /**
     * @return BelongsTo<OrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function dispatchedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_CLAIMED => 'Claimed by Bridge',
            self::STATUS_PRINTING => 'Spooling on Hardware',
            self::STATUS_COMPLETED => 'Printed via Bridge',
            self::STATUS_FAILED => 'Spool Failed',
            self::STATUS_CANCELLED => 'Cancelled',
            default => 'Queued for Bridge',
        };
    }
}
