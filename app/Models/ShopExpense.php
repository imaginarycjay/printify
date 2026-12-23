<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $print_shop_id
 * @property string $category
 * @property string $description
 * @property float $amount
 * @property CarbonInterface $expense_date
 * @property string|null $reference_no
 * @property int|null $logged_by
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Fillable([
    'print_shop_id',
    'category',
    'description',
    'amount',
    'expense_date',
    'reference_no',
    'logged_by',
])]
class ShopExpense extends Model
{
    public const CATEGORY_UTILITIES = 'utilities';

    public const CATEGORY_MAINTENANCE = 'maintenance';

    public const CATEGORY_RENT = 'rent';

    public const CATEGORY_SUPPLIES = 'supplies';

    public const CATEGORY_SALARIES = 'salaries';

    public const CATEGORY_OTHER = 'other';

    /**
     * @return array<string, string>
     */
    public static function categories(): array
    {
        return [
            self::CATEGORY_UTILITIES => 'Utilities (Power / Internet)',
            self::CATEGORY_MAINTENANCE => 'Printer Repair & Maintenance',
            self::CATEGORY_RENT => 'Shop Rent & Space',
            self::CATEGORY_SUPPLIES => 'Counter Supplies & Consumables',
            self::CATEGORY_SALARIES => 'Staff Wages & Allowances',
            self::CATEGORY_OTHER => 'Miscellaneous',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'expense_date' => 'date',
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
    public function logger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'logged_by');
    }
}
