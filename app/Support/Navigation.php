<?php

namespace App\Support;

use App\Models\Payment;
use App\Models\PrintShop;
use App\Models\ShopMessage;
use App\Models\User;
use Illuminate\Support\Facades\Route;

class Navigation
{
    /**
     * Resolve the authenticated user's deterministic home workspace link.
     *
     * @return array{url: string, label: string}
     */
    public static function workspaceHome(?User $user): array
    {
        if (! $user) {
            return [
                'url' => route('home'),
                'label' => 'Home',
            ];
        }

        if ($user->hasRole(User::ROLE_ADMIN)) {
            return [
                'url' => route('admin.shops'),
                'label' => 'Platform Admin',
            ];
        }

        if ($user->isOwner()) {
            return [
                'url' => route('owner.dashboard'),
                'label' => 'App Launcher',
            ];
        }

        if ($user->isStaff()) {
            return [
                'url' => route('staff.dashboard'),
                'label' => 'Production Queue',
            ];
        }

        return [
            'url' => route('customer.dashboard'),
            'label' => 'My Orders',
        ];
    }

    /**
     * Resolve a human-readable role badge label for headers and settings.
     */
    public static function roleLabel(?User $user): string
    {
        if (! $user) {
            return 'Guest';
        }

        if ($user->hasRole(User::ROLE_ADMIN)) {
            return 'Super Admin';
        }

        if ($user->isOwner()) {
            return 'Printing Shop Owner';
        }

        if ($user->isStaff()) {
            return 'Production Staff';
        }

        if ($user->isCustomer()) {
            return 'Customer';
        }

        return 'User';
    }

    /**
     * Resolve dynamic primary header navigation items for public, auth, and platform pages.
     *
     * @return list<array{key: string, label: string, href: string, icon: ?string, current: bool, variant: 'link'|'muted'|'primary'}>
     */
    public static function publicNavItems(?User $user = null, ?string $routeName = null, bool $hasBackLink = false): array
    {
        $routeName ??= request()->route()?->getName();
        $isHome = $routeName === 'home';
        $items = [];

        if (! $hasBackLink) {
            $items[] = [
                'key' => 'find_shops',
                'label' => 'Find shops',
                'href' => route('shops.index'),
                'icon' => 'building-storefront',
                'current' => $routeName === 'shops.index',
                'variant' => 'link',
            ];
        }

        if (! $user || $isHome) {
            $items[] = [
                'key' => 'shop_plans',
                'label' => 'Shop plans',
                'href' => $isHome ? '#pricing' : route('home').'#pricing',
                'icon' => null,
                'current' => false,
                'variant' => 'link',
            ];
        }

        if ($user) {
            if (! $hasBackLink) {
                $items[] = [
                    'key' => 'dashboard',
                    'label' => 'My dashboard',
                    'href' => route('dashboard'),
                    'icon' => null,
                    'current' => in_array($routeName, ['dashboard', 'admin.shops', 'owner.dashboard', 'staff.dashboard', 'customer.dashboard'], true),
                    'variant' => 'link',
                ];
            }

            return $items;
        }

        $items[] = [
            'key' => 'register_shop',
            'label' => 'Register a shop',
            'href' => route('owner.register'),
            'icon' => null,
            'current' => $routeName === 'owner.register',
            'variant' => 'muted',
        ];

        $items[] = [
            'key' => 'sign_in',
            'label' => 'Sign in',
            'href' => route('login'),
            'icon' => null,
            'current' => $routeName === 'login',
            'variant' => 'primary',
        ];

        return $items;
    }

    /**
     * Resolve registration account-type switcher items shared by customer and shop owner registration pages.
     *
     * @return list<array{route: string, label: string, href: string, current: bool}>
     */
    public static function registrationAccountTypes(?string $routeName = null): array
    {
        $routeName ??= request()->route()?->getName();

        return [
            [
                'route' => 'register',
                'label' => __('Customer'),
                'href' => route('register'),
                'current' => $routeName === 'register',
            ],
            [
                'route' => 'owner.register',
                'label' => __('Print shop owner'),
                'href' => route('owner.register'),
                'current' => $routeName === 'owner.register',
            ],
        ];
    }

    /**
     * Resolve role-aware sidebar navigation groups for the authenticated PressQueue workspace shell.
     *
     * @return list<array{
     *     heading: string,
     *     items: list<array{label: string, href: string, icon: string, current: bool, badge: int|null}>
     * }>
     */
    public static function sidebarGroups(User $user, ?string $routeName = null): array
    {
        $routeName ??= request()->route()?->getName();
        $activeTab = request()->query('tab');
        $unreadNotifications = $user->unreadNotifications()->count();
        $unreadMessages = ShopMessage::unreadCountForUser($user);
        $trackHref = Route::has('orders.track') ? route('orders.track') : route('shops.index');

        if ($user->hasRole(User::ROLE_ADMIN)) {
            $pendingShopsCount = PrintShop::where('approval_status', PrintShop::STATUS_PENDING)->count();

            return [
                [
                    'heading' => 'Governance',
                    'items' => [
                        [
                            'label' => 'Tenant Governance',
                            'href' => route('admin.shops'),
                            'icon' => 'shield-check',
                            'current' => $routeName === 'admin.shops',
                            'badge' => $pendingShopsCount > 0 ? $pendingShopsCount : null,
                        ],
                        [
                            'label' => 'Storage & Quotas',
                            'href' => route('admin.shops').'#storage-health',
                            'icon' => 'server-stack',
                            'current' => false,
                            'badge' => null,
                        ],
                        [
                            'label' => 'Retention Policy',
                            'href' => route('admin.shops').'#retention-policy',
                            'icon' => 'adjustments-horizontal',
                            'current' => false,
                            'badge' => null,
                        ],
                        [
                            'label' => 'Audit Log',
                            'href' => route('admin.shops').'#audit-log',
                            'icon' => 'clipboard-document-list',
                            'current' => false,
                            'badge' => null,
                        ],
                        [
                            'label' => 'Notifications',
                            'href' => route('notifications.index'),
                            'icon' => 'bell',
                            'current' => $routeName === 'notifications.index',
                            'badge' => $unreadNotifications > 0 ? $unreadNotifications : null,
                        ],
                    ],
                ],
                [
                    'heading' => 'Directory',
                    'items' => [
                        [
                            'label' => 'Public Marketplace',
                            'href' => route('shops.index'),
                            'icon' => 'building-storefront',
                            'current' => in_array($routeName, ['shops.index', 'shops.show'], true),
                            'badge' => null,
                        ],
                    ],
                ],
            ];
        }

        if ($user->isOwner()) {
            $ownerShop = $user->operationalShop();
            $pendingOrderProofs = $ownerShop
                ? Payment::where('print_shop_id', $ownerShop->id)
                    ->where('status', Payment::STATUS_PENDING)
                    ->count()
                : 0;

            return [
                [
                    'heading' => 'Workspace',
                    'items' => [
                        [
                            'label' => 'App Launcher',
                            'href' => route('owner.dashboard'),
                            'icon' => 'squares-2x2',
                            'current' => $routeName === 'owner.dashboard',
                            'badge' => null,
                        ],
                        [
                            'label' => 'Orders',
                            'href' => route('owner.orders'),
                            'icon' => 'shopping-bag',
                            'current' => $routeName === 'owner.orders',
                            'badge' => $pendingOrderProofs > 0 ? $pendingOrderProofs : null,
                        ],
                        [
                            'label' => 'Walk-In POS',
                            'href' => route('owner.pos'),
                            'icon' => 'calculator',
                            'current' => $routeName === 'owner.pos',
                            'badge' => null,
                        ],
                        [
                            'label' => 'Production Queue',
                            'href' => route('owner.production-hub'),
                            'icon' => 'queue-list',
                            'current' => $routeName === 'owner.production-hub',
                            'badge' => null,
                        ],
                        [
                            'label' => 'Notifications',
                            'href' => route('notifications.index'),
                            'icon' => 'bell',
                            'current' => $routeName === 'notifications.index',
                            'badge' => $unreadNotifications > 0 ? $unreadNotifications : null,
                        ],
                        [
                            'label' => 'Messages',
                            'href' => route('messages.index'),
                            'icon' => 'chat-bubble-left-right',
                            'current' => $routeName === 'messages.index',
                            'badge' => $unreadMessages > 0 ? $unreadMessages : null,
                        ],
                    ],
                ],
                [
                    'heading' => 'Shop Operations',
                    'items' => [
                        [
                            'label' => 'Analytics & Reports',
                            'href' => route('owner.analytics-hub'),
                            'icon' => 'chart-bar',
                            'current' => $routeName === 'owner.analytics-hub',
                            'badge' => null,
                        ],
                        [
                            'label' => 'Inventory Hub',
                            'href' => route('owner.inventory-hub'),
                            'icon' => 'cube',
                            'current' => $routeName === 'owner.inventory-hub',
                            'badge' => null,
                        ],
                        [
                            'label' => 'Customers',
                            'href' => route('owner.customers'),
                            'icon' => 'users',
                            'current' => $routeName === 'owner.customers',
                            'badge' => null,
                        ],
                        [
                            'label' => 'Product Catalog',
                            'href' => route('owner.catalog.index'),
                            'icon' => 'squares-plus',
                            'current' => in_array($routeName, ['owner.catalog.index', 'owner.catalog.edit'], true),
                            'badge' => null,
                        ],
                        [
                            'label' => 'Tarpaulin Printing',
                            'href' => route('owner.tarpaulin'),
                            'icon' => 'photo',
                            'current' => $routeName === 'owner.tarpaulin',
                            'badge' => null,
                        ],
                        [
                            'label' => 'Rush ID & Photo',
                            'href' => route('owner.rush-id-photo'),
                            'icon' => 'camera',
                            'current' => in_array($routeName, ['owner.rush-id-photo', 'owner.rush-id-studio'], true),
                            'badge' => null,
                        ],
                        [
                            'label' => 'Document Printing',
                            'href' => route('owner.document-printing'),
                            'icon' => 'document-text',
                            'current' => $routeName === 'owner.document-printing',
                            'badge' => null,
                        ],
                        [
                            'label' => 'Thesis Binding',
                            'href' => route('owner.thesis-binding'),
                            'icon' => 'book-open',
                            'current' => $routeName === 'owner.thesis-binding',
                            'badge' => null,
                        ],
                        [
                            'label' => 'Shop Settings & Printers',
                            'href' => route('owner.platform'),
                            'icon' => 'cog-6-tooth',
                            'current' => $routeName === 'owner.platform',
                            'badge' => null,
                        ],
                    ],
                ],
            ];
        }

        if ($user->isStaff()) {
            return [
                [
                    'heading' => 'Production Floor',
                    'items' => [
                        [
                            'label' => 'Production Queue',
                            'href' => route('staff.dashboard'),
                            'icon' => 'printer',
                            'current' => in_array($routeName, ['staff.dashboard', 'staff.production-hub'], true),
                            'badge' => null,
                        ],
                        [
                            'label' => 'Rush ID Studio',
                            'href' => route('staff.rush-id-studio'),
                            'icon' => 'camera',
                            'current' => $routeName === 'staff.rush-id-studio',
                            'badge' => null,
                        ],
                        [
                            'label' => 'Notifications',
                            'href' => route('notifications.index'),
                            'icon' => 'bell',
                            'current' => $routeName === 'notifications.index',
                            'badge' => $unreadNotifications > 0 ? $unreadNotifications : null,
                        ],
                        [
                            'label' => 'Messages',
                            'href' => route('messages.index'),
                            'icon' => 'chat-bubble-left-right',
                            'current' => $routeName === 'messages.index',
                            'badge' => $unreadMessages > 0 ? $unreadMessages : null,
                        ],
                        [
                            'label' => 'Track / Claim Lookup',
                            'href' => $trackHref,
                            'icon' => 'magnifying-glass',
                            'current' => $routeName === 'orders.track',
                            'badge' => null,
                        ],
                    ],
                ],
            ];
        }

        return [
            [
                'heading' => 'Overview',
                'items' => [
                    [
                        'label' => 'Dashboard',
                        'href' => route('customer.dashboard'),
                        'icon' => 'home',
                        'current' => $routeName === 'customer.dashboard' && $activeTab !== 'orders',
                        'badge' => null,
                    ],
                    [
                        'label' => 'Notifications',
                        'href' => route('notifications.index'),
                        'icon' => 'bell',
                        'current' => $routeName === 'notifications.index',
                        'badge' => $unreadNotifications > 0 ? $unreadNotifications : null,
                    ],
                    [
                        'label' => 'Messages',
                        'href' => route('messages.index'),
                        'icon' => 'chat-bubble-left-right',
                        'current' => $routeName === 'messages.index',
                        'badge' => $unreadMessages > 0 ? $unreadMessages : null,
                    ],
                ],
            ],
            [
                'heading' => 'Printing & Orders',
                'items' => [
                    [
                        'label' => 'My Orders',
                        'href' => route('customer.dashboard', ['tab' => 'orders']),
                        'icon' => 'shopping-bag',
                        'current' => $routeName === 'customer.dashboard' && $activeTab === 'orders',
                        'badge' => null,
                    ],
                    [
                        'label' => 'Find Printing Shops',
                        'href' => route('shops.index'),
                        'icon' => 'building-storefront',
                        'current' => in_array($routeName, ['shops.index', 'shops.show'], true),
                        'badge' => null,
                    ],
                    [
                        'label' => 'Track an Order',
                        'href' => $trackHref,
                        'icon' => 'magnifying-glass',
                        'current' => $routeName === 'orders.track',
                        'badge' => null,
                    ],
                ],
            ],
        ];
    }

    /**
     * Resolve account settings navigation items shared by desktop sidebar and mobile tabs.
     *
     * @return list<array{route: string, label: string, mobileLabel: string, icon: string, href: string, current: bool}>
     */
    public static function settingsNavItems(?string $routeName = null): array
    {
        $routeName ??= request()->route()?->getName();

        return [
            [
                'route' => 'profile.edit',
                'label' => 'Profile Information',
                'mobileLabel' => 'Profile',
                'icon' => 'user',
                'href' => route('profile.edit'),
                'current' => $routeName === 'profile.edit',
            ],
            [
                'route' => 'security.edit',
                'label' => 'Password & Security',
                'mobileLabel' => 'Security',
                'icon' => 'lock-closed',
                'href' => route('security.edit'),
                'current' => $routeName === 'security.edit',
            ],
            [
                'route' => 'appearance.edit',
                'label' => 'Appearance',
                'mobileLabel' => 'Appearance',
                'icon' => 'swatch',
                'href' => route('appearance.edit'),
                'current' => $routeName === 'appearance.edit',
            ],
        ];
    }

    /**
     * Resolve deterministic contextual back target and breadcrumbs for non-root pages.
     *
     * @param  array{shop?: PrintShop|null, from?: string|null, is_setup_completed?: bool}  $context
     * @return array{url: string, label: string, breadcrumbs: list<array{label: string, url: ?string}>}|null
     */
    public static function backTarget(?User $user, ?string $routeName = null, array $context = []): ?array
    {
        $routeName ??= request()->route()?->getName();
        if (! is_string($routeName) || $routeName === '') {
            return null;
        }

        if (in_array($routeName, [
            'home',
            'owner.dashboard',
            'staff.dashboard',
            'staff.production-hub',
            'customer.dashboard',
            'admin.shops',
        ], true)) {
            return null;
        }

        $from = array_key_exists('from', $context)
            ? $context['from']
            : (is_string(request()->query('from')) ? request()->query('from') : null);

        $override = self::resolveAllowListedOverride($user, $routeName, is_string($from) ? trim($from) : null);
        if ($override !== null) {
            return $override;
        }

        if ($routeName === 'owner.catalog.edit') {
            return [
                'url' => route('owner.catalog.index'),
                'label' => 'Product Catalog',
                'breadcrumbs' => [
                    ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                    ['label' => 'Product Catalog', 'url' => route('owner.catalog.index')],
                ],
            ];
        }

        if ($routeName === 'owner.rush-id-studio') {
            return [
                'url' => route('owner.rush-id-photo'),
                'label' => 'Rush ID & Photo',
                'breadcrumbs' => [
                    ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                    ['label' => 'Rush ID & Photo', 'url' => route('owner.rush-id-photo')],
                ],
            ];
        }

        if ($routeName === 'staff.rush-id-studio') {
            return [
                'url' => route('staff.dashboard'),
                'label' => 'Production Queue',
                'breadcrumbs' => [
                    ['label' => 'Production Queue', 'url' => route('staff.dashboard')],
                ],
            ];
        }

        if (in_array($routeName, [
            'owner.platform',
            'owner.orders',
            'owner.pos',
            'owner.customers',
            'owner.production-hub',
            'owner.analytics-hub',
            'owner.inventory-hub',
            'owner.catalog.index',
            'owner.tarpaulin',
            'owner.rush-id-photo',
            'owner.thesis-binding',
            'owner.document-printing',
        ], true)) {
            return [
                'url' => route('owner.dashboard'),
                'label' => 'App Launcher',
                'breadcrumbs' => [
                    ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                ],
            ];
        }

        if ($routeName === 'owner.wizard') {
            $shop = $user?->operationalShop();
            $setupCompleted = array_key_exists('is_setup_completed', $context)
                ? (bool) $context['is_setup_completed']
                : ($shop instanceof PrintShop ? (bool) $shop->is_setup_completed : true);
            if (! $setupCompleted) {
                return null;
            }

            return [
                'url' => route('owner.dashboard'),
                'label' => 'App Launcher',
                'breadcrumbs' => [
                    ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                ],
            ];
        }

        if ($routeName === 'owner.reports.show') {
            $reportsUrl = route('owner.analytics-hub', ['tab' => 'reports']);

            return [
                'url' => $reportsUrl,
                'label' => 'Standardized Reports',
                'breadcrumbs' => [
                    ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                    ['label' => 'Standardized Reports', 'url' => $reportsUrl],
                ],
            ];
        }

        if ($routeName === 'shops.index') {
            if (! $user) {
                return null;
            }

            $home = self::workspaceHome($user);

            return [
                'url' => $home['url'],
                'label' => $home['label'],
                'breadcrumbs' => [
                    ['label' => $home['label'], 'url' => $home['url']],
                ],
            ];
        }

        if ($routeName === 'shops.show') {
            return [
                'url' => route('shops.index'),
                'label' => 'Find Shops',
                'breadcrumbs' => [
                    ['label' => 'Find Shops', 'url' => route('shops.index')],
                ],
            ];
        }

        if (in_array($routeName, [
            'customer.shop.checkout',
            'customer.shop.order-document',
            'customer.shop.order-thesis',
            'customer.shop.order-tarpaulin',
            'customer.shop.order-rush-id',
            'customer.shop.order-product',
        ], true)) {
            $shop = $context['shop'] ?? null;
            if ($shop instanceof PrintShop) {
                $shopUrl = route('shops.show', $shop->id);

                return [
                    'url' => $shopUrl,
                    'label' => $shop->name,
                    'breadcrumbs' => [
                        ['label' => 'Find Shops', 'url' => route('shops.index')],
                        ['label' => $shop->name, 'url' => $shopUrl],
                    ],
                ];
            }

            return [
                'url' => route('shops.index'),
                'label' => 'Find Shops',
                'breadcrumbs' => [
                    ['label' => 'Find Shops', 'url' => route('shops.index')],
                ],
            ];
        }

        if ($routeName === 'orders.receipt') {
            if ($user?->isOwner()) {
                $paymentsUrl = route('owner.analytics-hub', ['tab' => 'payments']);

                return [
                    'url' => $paymentsUrl,
                    'label' => 'Payments & Audit',
                    'breadcrumbs' => [
                        ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                        ['label' => 'Payments & Audit', 'url' => $paymentsUrl],
                    ],
                ];
            }

            if ($user?->isStaff()) {
                return [
                    'url' => route('staff.dashboard'),
                    'label' => 'Production Queue',
                    'breadcrumbs' => [
                        ['label' => 'Production Queue', 'url' => route('staff.dashboard')],
                    ],
                ];
            }

            if ($user?->isCustomer()) {
                return [
                    'url' => route('customer.dashboard'),
                    'label' => 'My Orders',
                    'breadcrumbs' => [
                        ['label' => 'My Orders', 'url' => route('customer.dashboard')],
                    ],
                ];
            }

            $home = self::workspaceHome($user);

            return [
                'url' => $home['url'],
                'label' => $home['label'],
                'breadcrumbs' => [
                    ['label' => $home['label'], 'url' => $home['url']],
                ],
            ];
        }

        if (in_array($routeName, [
            'profile.edit',
            'security.edit',
            'appearance.edit',
            'user-password.edit',
            'two-factor.show',
            'notifications.index',
            'messages.index',
            'orders.track',
        ], true)) {
            $home = self::workspaceHome($user);

            return [
                'url' => $home['url'],
                'label' => $home['label'],
                'breadcrumbs' => [
                    ['label' => $home['label'], 'url' => $home['url']],
                ],
            ];
        }

        return null;
    }

    /**
     * Resolve role-scoped, allow-listed ?from= overrides to avoid open redirects or spoofing.
     *
     * @return array{url: string, label: string, breadcrumbs: list<array{label: string, url: ?string}>}|null
     */
    private static function resolveAllowListedOverride(?User $user, string $routeName, ?string $from): ?array
    {
        if (! $user || $from === null || $from === '') {
            return null;
        }

        if ($user->isOwner() && (str_starts_with($routeName, 'owner.') || $routeName === 'orders.receipt')) {
            return match ($from) {
                'thesis-binding' => [
                    'url' => route('owner.thesis-binding'),
                    'label' => 'Thesis Binding',
                    'breadcrumbs' => [
                        ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                        ['label' => 'Thesis Binding', 'url' => route('owner.thesis-binding')],
                    ],
                ],
                'document-printing' => [
                    'url' => route('owner.document-printing'),
                    'label' => 'Document Printing',
                    'breadcrumbs' => [
                        ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                        ['label' => 'Document Printing', 'url' => route('owner.document-printing')],
                    ],
                ],
                'analytics-hub' => [
                    'url' => route('owner.analytics-hub'),
                    'label' => 'Analytics Hub',
                    'breadcrumbs' => [
                        ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                        ['label' => 'Analytics Hub', 'url' => route('owner.analytics-hub')],
                    ],
                ],
                'payments' => [
                    'url' => route('owner.analytics-hub', ['tab' => 'payments']),
                    'label' => 'Payments & Audit',
                    'breadcrumbs' => [
                        ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                        ['label' => 'Payments & Audit', 'url' => route('owner.analytics-hub', ['tab' => 'payments'])],
                    ],
                ],
                'reports' => [
                    'url' => route('owner.analytics-hub', ['tab' => 'reports']),
                    'label' => 'Standardized Reports',
                    'breadcrumbs' => [
                        ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                        ['label' => 'Standardized Reports', 'url' => route('owner.analytics-hub', ['tab' => 'reports'])],
                    ],
                ],
                'orders' => [
                    'url' => route('owner.orders'),
                    'label' => 'Orders',
                    'breadcrumbs' => [
                        ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                        ['label' => 'Orders', 'url' => route('owner.orders')],
                    ],
                ],
                'inventory' => [
                    'url' => route('owner.inventory-hub'),
                    'label' => 'Inventory Hub',
                    'breadcrumbs' => [
                        ['label' => 'App Launcher', 'url' => route('owner.dashboard')],
                        ['label' => 'Inventory Hub', 'url' => route('owner.inventory-hub')],
                    ],
                ],
                default => null,
            };
        }

        if ($user->isCustomer() && (str_starts_with($routeName, 'shops.') || str_starts_with($routeName, 'customer.') || $routeName === 'orders.receipt')) {
            return match ($from) {
                'shops' => [
                    'url' => route('shops.index'),
                    'label' => 'Find Shops',
                    'breadcrumbs' => [
                        ['label' => 'Find Shops', 'url' => route('shops.index')],
                    ],
                ],
                'orders' => [
                    'url' => route('customer.dashboard'),
                    'label' => 'My Orders',
                    'breadcrumbs' => [
                        ['label' => 'My Orders', 'url' => route('customer.dashboard')],
                    ],
                ],
                default => null,
            };
        }

        return null;
    }
}
