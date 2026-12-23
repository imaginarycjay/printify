<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $print_shop_id
 * @property int $customer_id
 * @property int|null $order_id
 * @property int $sender_id
 * @property string $body
 * @property CarbonInterface|null $read_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'print_shop_id',
    'customer_id',
    'order_id',
    'sender_id',
    'body',
    'read_at',
])]
class ShopMessage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'print_shop_id' => 'integer',
            'customer_id' => 'integer',
            'order_id' => 'integer',
            'sender_id' => 'integer',
            'read_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Scope messages strictly to a single shop-customer conversation thread.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeForConversation(Builder $query, int $printShopId, int $customerId): Builder
    {
        return $query
            ->where('print_shop_id', $printShopId)
            ->where('customer_id', $customerId);
    }

    /**
     * Count unread incoming messages for the given authenticated user.
     */
    public static function unreadCountForUser(?User $user): int
    {
        if (! $user) {
            return 0;
        }

        if ($user->isCustomer()) {
            return static::query()
                ->where('customer_id', $user->id)
                ->where('sender_id', '!=', $user->id)
                ->whereNull('read_at')
                ->count();
        }

        if ($user->isOwner() || $user->isStaff()) {
            $shop = $user->operationalShop();
            if (! $shop) {
                return 0;
            }

            return static::query()
                ->where('print_shop_id', $shop->id)
                ->whereColumn('sender_id', 'customer_id')
                ->whereNull('read_at')
                ->count();
        }

        return 0;
    }
}
