<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $google_id
 * @property string $role
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $avatar
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'google_id', 'avatar', 'password', 'role'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    public const ROLE_ADMIN = 'platform_admin';

    public const ROLE_BUSINESS_OWNER = 'business_owner';

    public const ROLE_PRODUCTION_STAFF = 'production_staff';

    public const ROLE_CUSTOMER = 'customer';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Check if the user is a business owner.
     */
    public function isOwner(): bool
    {
        return $this->role === self::ROLE_BUSINESS_OWNER;
    }

    /**
     * Check if the user is production staff.
     */
    public function isStaff(): bool
    {
        return $this->role === self::ROLE_PRODUCTION_STAFF;
    }

    /**
     * Check if the user is a customer.
     */
    public function isCustomer(): bool
    {
        return $this->role === self::ROLE_CUSTOMER;
    }

    /**
     * Check if the user has a specific role.
     */
    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    /**
     * Get the print shop owned by the user.
     *
     * @return HasOne<PrintShop, $this>
     */
    public function printShop(): HasOne
    {
        return $this->hasOne(PrintShop::class);
    }

    public function operationalShop(): ?PrintShop
    {
        if ($this->isOwner()) {
            return $this->printShop;
        }
        if ($this->isStaff()) {
            return PrintShop::whereKey((int) $this->getAttribute('staff_shop_id'))->first();
        }

        return null;
    }

    /**
     * Check whether this owner or staff account belongs to a suspended print shop.
     */
    public function belongsToSuspendedShop(): bool
    {
        return $this->suspendedShop() !== null;
    }

    /**
     * Retrieve the suspended operational print shop for this owner or staff member without caching relations.
     */
    public function suspendedShop(): ?PrintShop
    {
        if ($this->isOwner()) {
            return PrintShop::query()
                ->where('user_id', $this->id)
                ->where('approval_status', PrintShop::STATUS_SUSPENDED)
                ->first();
        }

        if ($this->isStaff()) {
            $staffShopId = $this->getAttribute('staff_shop_id');
            if (is_numeric($staffShopId)) {
                return PrintShop::query()
                    ->whereKey((int) $staffShopId)
                    ->where('approval_status', PrintShop::STATUS_SUSPENDED)
                    ->first();
            }
        }

        return null;
    }

    /**
     * Get the orders placed by the customer.
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_id')->latest();
    }

    /**
     * Get the user's avatar URL or null if none set.
     */
    public function avatarUrl(): ?string
    {
        if (! $this->avatar) {
            return null;
        }

        if (Str::startsWith($this->avatar, ['http://', 'https://'])) {
            return $this->avatar;
        }

        return Storage::url($this->avatar);
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
