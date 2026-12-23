# PressQueue v2 — PakiPrint Print Shop Owner Audit & Business Owner Dashboard Improvement Plan

> **Branch:** `business-owner-dashboard-improvement` (branched from `customer-dashboard-improvement`, commit `613930b`)
> **Date:** 2026-12-23
> **Status:** Completed & Verified (`OWN-1`–`OWN-5` implemented; 181 passing Pest tests, PHPStan Level 7 `0` errors, Pint pass, Vite production build pass)
> **SDLC Alignment:** Follows PressQueue v2's **5-Phase Modified Waterfall Model** (`OWN-1` through `OWN-5` sequential Work Packages inside *Phase 3 Implementation* and *Phase 4 Verification*). All **17 locked FR titles (`FR-01`–`FR-17`)** remain unchanged word-for-word; enhancements strengthen existing operational requirements (`FR-04`, `FR-05`, `FR-06`, `FR-08`, `FR-09`, `FR-10`, `FR-13`, `FR-14`, `FR-15`, `FR-16`, `FR-17`).
> **New Third-Party Dependencies Required:** **None.** Uses existing Laravel 13, Livewire 4, Flux UI, Tailwind CSS v4, `pdfjs-dist`, `barryvdh/laravel-dompdf`, and `chillerlan/php-qrcode`.

---

## 1. PakiPrint (`pakiprint.com/shop/*`) Print Shop Owner Audit Summary

A strictly read-only, non-destructive inspection of **31 routes** inside PakiPrint's authenticated Print Shop Owner portal (zero credentials stored in the repository) revealed both genuine owner-side UX strengths and major architectural weaknesses where PressQueue v2 already leads.

### 1.1 Route Inventory Audited on PakiPrint
- **Core Workspace:** `/shop/dashboard`, `/shop/notifications`, `/shop/messages`, `/print-folders`
- **Orders & POS (3 overlapping generations):** `/shop/orders` (NEW), `/v2/{shop}/pos` (POS V2), `/v3/{shop}/pos` (POS Express), `/v2/{shop}/quotation/list` (Quotations), plus deprecated legacy `/shop/pos`, `/shop/pos/transactions`, `/shop/printjobs`, `/shop/joborders`
- **Catalog, Inventory & Customers:** `/catalog/products` (NEW), `/shop/products` (Legacy), `/shop/inventory` (NEW), `/shop/customers`
- **Management & Analytics:** `/shop/insights`, `/shop/analytics` (Old), `/shop/expenses/analytics`, `/shop/cashiers`, `/{shop}/manage-shop`, `/shop/rewards`, `/resources`, `/telegram/integration`
- **Standalone Utility Tools:** `/tools/rush-id`, `/tools/photo-layout`

### 1.2 Side-by-Side Competitive Matrix (Owner Perspective)

| Capability Area | PakiPrint Print Shop Portal | PressQueue v2 (Current State) | Strategic Action for PressQueue v2 |
| :--- | :--- | :--- | :--- |
| **Owner Landing Dashboard** | Executive KPI grid (`Revenue`, `Open Orders`, `Collection`, `Expenses`, `Customers`, `Products`, `Low Stock`, `Out Of Stock`, `Net Income`), `Complete Profile` banner, `Open Shop` & `Quick Actions` strip, Inventory health summary. | Minimal 1-line pill (`Today: ₱X • N active jobs`) above 5 **App Launcher** tiles + `+ More Services` modal. | **Upgrade (`OWN-2`):** Turn `owner-dashboard.blade.php` into an **Executive Command Center + Preserved Modular App Launcher** (actionable KPIs, live alerts, printer/bridge health, storage health, quick actions, AND intact App Launcher + App Store modal). |
| **Owner Orders & Queue Access** | Unified `/shop/orders` console with KPI cards, search (`order no., tracking code, customer`), and status pills (`All`, `Open`, `Unpaid`, `Partly paid`, `Paid`, `Processing`, `Completed`, `Cancelled`). | **CRITICAL BUG:** Clicking `Production Hub` from `owner-dashboard.blade.php` routes to `staff.production-hub` (`role:production_staff`), bouncing owners back with `"Access restricted"`. No dedicated `/owner/orders` console. | **Fix & Build (`OWN-1`):** Unlock Production Queue access for `business_owner` (strictly scoped to `operationalShop()`) AND add a unified **Owner Orders Console** (`/owner/orders`). |
| **Workspace Shell & Layout** | Single left sidebar, but severely bloated with **25+ items**, 3 separate POS screens, and yellow `DEPRECATED` notices across 5 legacy pages. | Clean role-aware sidebar (`layouts.app`), **EXCEPT** `inventory-hub.blade.php` (`w-screen` + `w-64` `<aside>`) and `thesis-binding.blade.php` (`w-72` `<aside>`) still render a **double nested sidebar**. | **Fix (`OWN-1`):** Remove duplicate sidebars & `w-screen` overflow in `inventory-hub` and `thesis-binding`, unifying all owner apps on `<x-workspace-header>` + horizontal tabs. |
| **Walk-In Counter POS** | `POS Express` & `POS V2` support walk-in customer selection, cart checkout, discounts, cash/change calculation, and `Pay Later` balances. | Supports online customer checkout + offline counter payment settlement, **but no Walk-In Order creation** for counter customers without an online submission. | **Build (`OWN-3`):** Create a single clean **Walk-In Counter POS** (`/owner/pos`) supporting Document Printing (with optional PDF preflight), Thesis Binding, and Ready-to-Sell add-ons, reusing atomic BOM stock locks & instant Official Receipt + QR Claim Stub. |
| **Customer Directory** | `/shop/customers` lists shop customers, outstanding balances, and search. | No shop-scoped Customer Directory (customer info only visible inside orders/messages). | **Build (`OWN-3`):** Add tenant-isolated **Shop Customers** page (`/owner/customers`) with order count, lifetime spend, unpaid balance, order history drawer, and 1-click `Message` link. |
| **Shop Profile, Storefront QR & Payment Channels** | `/{shop}/manage-shop` features a downloadable **Shop QR Code** card, clean tabbed setup (`Basic Info`, `Location`, `Business Hours`, `Payment Methods`, `Contact Details`), and custom shop link. | Single long scroll page (`owner-platform.blade.php`); no storefront QR standee; no structured GCash/Maya/Bank payment channel config for customers. | **Upgrade (`OWN-4`):** Tabbed Shop Settings, **Printable Storefront QR Standee** via existing `QrCodeService`, and structured **Payment Channels** (GCash/Maya/Bank/Cash) surfaced automatically on customer checkout/payment submission. |
| **Inventory & BOM Automation** | Flat SKU stock table only (`VARIANT / SKU / STOCK / STATUS`). **No BOM recipes, no concurrent stock locks, no paper/duplex sheet math, no spoilage accounting, no Restock PO.** | **PressQueue Leads:** Full BOM recipes, atomic `lockForUpdate()` stock reservation, QA dual Paper+Ink spoilage, Restock PO generator. *(Minor gap: burn-rate uses demo formula `reorder_level / 4`, and `reserved_qty` isn't shown clearly in table.)* | **Refine (`OWN-5`):** Replace demo burn-rate with **real 7-day `stock_movements` velocity** and surface `On Hand / Reserved / Available` stock breakdown. |
| **Expenses & Net Profit** | `/shop/expenses/analytics` tracks operating expenses by category & date range, feeding into `Net Income`. | Tracks Gross Revenue, BOM Material Cost, and QA Spoilage Loss, **but no operating expense ledger** (electricity, machine repair, rent, ink purchases). | **Build (`OWN-5`):** Add lightweight **Operating Expenses** tab inside `analytics-hub.blade.php` integrated into **True Net Income** and the `FR-16` Sales Report. |
| **Printer Fleet, Direct Print Bridge, Storage Telemetry & Reports** | **Missing in Web Portal:** No printer fleet management, no Maintenance failover, no bridge online heartbeat, no storage usage/quota panel, no prepress spec locks, no PDF/CSV export on Insights. | **PressQueue Dominates:** Multi-printer fleet + failover, Local Print Bridge silent spooling, live storage telemetry/quotas, PDF preflight, prepress locks, spec revisions/refunds, and 3 standardized PDF/CSV/Print reports. | **Highlight (`OWN-2`):** Surface live Printer/Bridge Health and Storage Quota Health cards directly on the Owner Command Center so PressQueue's advantages are front-and-center. |

---

## 2. Sequential Work Package Plan (`OWN-1` to `OWN-5`)

```mermaid
flowchart LR
    OWN1["OWN-1: Unlock Queue, Fix Double Sidebars & Owner Orders Console"] --> OWN2["OWN-2: Executive Command Center + Modular App Launcher"]
    OWN2 --> OWN3["OWN-3: Walk-In Counter POS & Shop Customers Directory"]
    OWN3 --> OWN4["OWN-4: Tabbed Shop Settings, Storefront QR Standee & Payment Channels"]
    OWN4 --> OWN5["OWN-5: Real Inventory Burn-Rate, Reserved Stock & Operating Expenses"]
```

---

### Work Package `OWN-1` — Critical Access Fix, Double-Sidebar Cleanup & Unified Owner Orders Console (`FR-04`, `FR-10`, `FR-13`)

**Objectives:**
1. **Fix Business Owner Production Queue Access Bug:**
   - Update `routes/web.php` so `staff.production-hub` (or an owner alias `owner.production-hub` pointing to `pages::staff.staff-dashboard`) permits `role:production_staff,business_owner` while keeping `$user->operationalShop()` strictly tenant-isolated.
   - Verify `staff-dashboard.blade.php` resolves `$shop = auth()->user()->operationalShop()` cleanly for both owners and staff, and update `Navigation::backTarget()` so owners navigating back from Production Queue return cleanly to `owner.dashboard`.
2. **Eliminate Double Sidebars & `w-screen` Overflow:**
   - Refactor `resources/views/pages/owner/inventory-hub.blade.php` to remove the `h-screen w-screen overflow-hidden` wrapper and redundant `w-64` `<aside>`, replacing them with `<x-workspace-header>` and clean horizontal tab buttons (`Overview & Burn Rate`, `Materials & Products`, `Stock Movements`, `Restock PO`) matching `analytics-hub.blade.php` and `document-printing.blade.php`.
   - Refactor `resources/views/pages/owner/thesis-binding.blade.php` to remove its redundant `w-72` `<aside>` and use `<x-workspace-header>` + horizontal configuration tabs (`1. Pricing & Setup`, `2. Variants`, `3. BOM & Inventory`, `4. Production Limits`, `5. Customer Form`) + inline service status switch.
3. **Build Unified Owner Orders Console (`/owner/orders`, `owner.orders`):**
   - New Livewire page `resources/views/pages/owner/orders.blade.php` using `layouts.app`.
   - **4 Top KPI Cards:** `Total Orders`, `Active / In Queue`, `Pending Payment Audit` (with aging highlight), and `Ready for Pickup` (with unclaimed count).
   - **Search & Filter Bar:** Live search by `order_number`, `tracking_code`, or customer name/email; filter pills (`All`, `Pending Payment`, `Accepted`, `In Production`, `Partially Ready`, `Ready`, `Completed`, `Cancelled`); payment status filter (`All`, `Unpaid`, `Partial / 50% DP`, `Fully Paid`, `Manual Refund Pending`).
   - **Actionable Order Rows / Detail Drawer:** Shows order code, tracking code, customer, item count & service tags, production progress pills, payment paid vs. balance due, and 1-click actions:
     - `Verify Payment` (links to `owner.analytics-hub?tab=payments` or triggers inline quick-view)
     - `Open in Production Queue` (deep-links to the order/item in Production Queue)
     - `Settle Balance` (for partial balance orders)
     - `Official Receipt / QR` (`route('orders.receipt', $order)`)
4. **Update Owner Sidebar (`app/Support/Navigation.php`):**
   - Keep the sidebar crisp and uncluttered across 2 clean groups:
     - **Workspace:** `Command Center` (`owner.dashboard`), `Orders` (`owner.orders`, with live badge for pending payment proofs + active queue attention), `Walk-In POS` (`owner.pos`, wired in `OWN-3`), `Production Queue` (`owner.production-hub`), `Notifications`, `Messages`.
     - **Shop Management:** `Analytics & Reports`, `Inventory Hub`, `Customers` (`owner.customers`, wired in `OWN-3`), `Document Printing`, `Thesis Binding`, `Shop Settings & Printers`.

**Verification Gate (`OWN-1`):** Feature tests confirming owners can open Production Queue without redirect, zero cross-shop order leakage on `/owner/orders`, filter/search accuracy, and clean layout rendering on `inventory-hub` and `thesis-binding`.

---

### Work Package `OWN-2` — Executive Owner Command Center + Preserved Modular App Launcher (`FR-04`, `FR-05`, `FR-06`, `FR-16`, `FR-17`)

**Objectives:**
Upgrade `resources/views/pages/owner/owner-dashboard.blade.php` from a bare app grid into an actionable **Print Shop Executive Command Center** while preserving the **App Launcher + More Services App Store Modal** as its centerpiece section:

1. **Top Command Header & Readiness Checklist Banner:**
   - Keep `<x-workspace-header>` with quick buttons: **`View Storefront`** (when approved), **`Share Shop QR`** (opens quick QR modal / links to QR standee), **`+ Walk-In Order`** (once `OWN-3` lands), and **`Shop Settings`**.
   - **Smart Setup Readiness Banner** (auto-hides once complete): checks profile address/contact/hours, at least 1 registered printer, at least 1 configured payment channel, and active service pricing—showing exact completion progress (`e.g., 3/4 ready`) with 1-click jump links.
2. **6 Executive Health KPI Cards (Live Shop-Scoped Queries):**
   - `Today's Revenue` (verified payments / non-rejected today + link to Analytics Hub)
   - `Active Floor Jobs` (`activeWorkloadItemCount()` + live shop workload badge `Normal / Busy / At Capacity`)
   - `Pending Payment Audit` (count of pending proofs + aging alert badge if any > 2h; clicks straight to `owner.analytics-hub?tab=payments`)
   - `Inventory Alerts` (low stock + out of stock count; clicks straight to `owner.inventory-hub`)
   - `Printer & Bridge Health` (`onlinePrinters / totalPrinters Online` + active Local Print Bridge count; clicks straight to `owner.platform#printers`)
   - `Storage Health` (`% of quota used` + color-coded status bar from `StorageTelemetryService`; clicks straight to `owner.platform#storage-health`)
3. **Live Operations Attention Strip (2-Column Compact Panel):**
   - **Left:** *Needs Attention Now* — latest 5 pending payment proofs or ready-for-pickup orders with 1-click links to act.
   - **Right:** *Low Stock & Floor Snapshot* — top critical inventory items needing restock + quick `Stock-In` jump.
4. **Preserved Modular App Launcher Grid & `+ More Services` App Store Modal:**
   - Retains the clean editorial card grid (`Production Queue`, `Analytics Hub`, `Inventory Hub`, `Document Printing`, `Thesis Binding`, `+ More Services`), live app search filter, and the `Install / Remove` App Store modal intact for capstone screenshots and modular extensibility.

**Verification Gate (`OWN-2`):** Feature tests verifying live KPI calculations per shop (strict tenant isolation), readiness banner state transitions, and preserved App Launcher + More Services toggle behavior.

---

### Work Package `OWN-3` — Walk-In Counter POS & Shop Customer Directory (`FR-08`, `FR-10`, `FR-15`)

**Objectives:**
1. **Walk-In Counter POS (`/owner/pos`, `owner.pos`):**
   - Create `resources/views/pages/owner/pos.blade.php` + dedicated service `app/Services/CounterPosService.php` (thin orchestrator reusing `OrderCheckoutService`, `InventoryDeductionService`, and `PaymentService` so BOM stock reservation and financial ledgers stay 100% consistent!).
   - **Split-Pane Counter UI:**
     - **Left Pane (Service & Add-On Builder):**
       - Switch between **Document Printing**, **Thesis Binding**, and **Retail Add-Ons** (`InventoryItem::TYPE_READY_TO_SELL` with live stock counts).
       - Optional PDF upload for walk-in USB/flash-drive files using the existing client-side `window.analyzePressQueuePdf()` preflight engine (instant page count + mixed B&W/Color pricing!).
       - Live unit/subtotal estimator and `Add to Counter Cart` button.
     - **Right Pane (Counter Cart & Instant Settlement):**
       - Customer selector: search existing shop customers OR quick **Walk-In Guest** entry (customer name + optional contact stored cleanly on the order/walk-in record; if creating a walk-in guest order without a registered user account, add nullable `walk_in_customer_name` / `walk_in_customer_contact` on `orders` and link `user_id` to a dedicated shop-scoped Walk-In Customer account or owner-created counter order marker so `Order` relationships & `OrderPolicy` stay rock-solid!).
       - Payment option (`Full 100%` or `50% Downpayment`), payment method (`Cash`, `GCash`, `Maya`, `Bank Transfer`), optional counter discount (₱), `Cash Received` input with live **`Change Due`** calculation, and optional reference number.
       - **`Complete & Issue Receipt`** action: atomically reserves BOM stock via `lockForUpdate()`, creates the `Order` + `OrderItem(s)` (already `Accepted` & queued for production, or immediately `Completed` for pure retail add-ons), records verified `Payment` via `PaymentService`, and redirects/opens the **Official Receipt with scannable Claim QR Stub**!
   - **Migration:** `add_walk_in_and_channel_fields_to_orders_table` (`order_source` enum/string: `'online'` | `'walk_in_pos'`, nullable `walk_in_customer_name`, nullable `walk_in_customer_contact`, `discount_amount` decimal default `0`).
2. **Shop Customer Directory (`/owner/customers`, `owner.customers`):**
   - Create `resources/views/pages/owner/customers.blade.php`.
   - Lists all distinct customers who have placed orders with `$shop` (strictly tenant-scoped — never leaks customers from other shops).
   - Displays customer name, email, total orders, lifetime verified spend, current outstanding `balance_due`, last order date, search bar, filter (`All`, `With Balance Due`, `Repeat Customers`), expandable recent order list, and 1-click **`Message`** button (deep-linking to `messages.index` for that customer).

**Verification Gate (`OWN-3`):** Feature tests verifying walk-in POS order creation, atomic BOM reservation & shortage rollback, cash/change + 50% DP balance math, receipt QR generation, `order_source = 'walk_in_pos'` attribution, and strict tenant isolation on `/owner/customers`.

---

### Work Package `OWN-4` — Tabbed Shop Settings, Storefront QR Standee & Payment Channels (`FR-04`, `FR-09`, `FR-10`)

**Objectives:**
1. **Structured Payment Channels (`print_shops.payment_channels` JSON migration):**
   - Add nullable `payment_channels` (`json`) to `print_shops` storing enabled payment accounts:
     - `gcash` (`enabled`, `account_name`, `account_number`)
     - `maya` (`enabled`, `account_name`, `account_number`)
     - `bank_transfer` (`enabled`, `bank_name`, `account_name`, `account_number`)
     - `cash_counter` (`enabled`, `instructions`)
   - Update `PlatformController::saveShop()` (or dedicated `POST /owner/payment-channels`, `owner.payment-channels.save`) with strict validation.
   - Surface the shop's configured payment channels automatically on:
     - Public shop storefront (`resources/views/pages/shop.blade.php` — "Accepted Payment Methods" badge list)
     - Customer checkout & Step 2 Payment Proof submission (`shop-cart.blade.php`, `document-order-wizard.blade.php`, `thesis-order-wizard.blade.php`, `customer-dashboard.blade.php`) so customers know the exact GCash/Maya/Bank account to pay!
2. **Printable Shop Storefront QR Standee:**
   - Add a **Shop QR Code Card** inside `owner-platform.blade.php` (and accessible from the Owner Dashboard quick action) using existing `App\Services\QrCodeService` pointing to `route('shops.show', $shop->id)`.
   - Add a clean print-ready route `GET /owner/shop-qr` (`owner.shop-qr`) rendering an A5/A4 counter standee poster (*"Scan to Upload & Print at [Shop Name]"*, operating hours, accepted payment badges, and high-contrast QR code) with `Print Standee` and `Download SVG` buttons.
3. **Clean Tabbed Navigation in `owner-platform.blade.php`:**
   - Organize `owner-platform.blade.php` into clean Alpine-powered tabs (`Profile & Hours`, `Payment Channels`, `Printer Fleet & Bridge`, `Service Availability`, `Team Access`, `Storage & Retention`) with URL-hash sync (`#profile`, `#payments`, `#printers`, `#availability`, `#team`, `#storage-health`) so existing anchor links and tests continue working seamlessly with zero page clutter!

**Verification Gate (`OWN-4`):** Feature tests covering payment channel persistence & visibility on customer checkout/storefront, storefront QR standee route authorization (`business_owner` only, tenant-scoped), and existing `owner-platform` tests remaining 100% green.

---

### Work Package `OWN-5` — Real Inventory Burn-Rate, Reserved Stock Visibility & Operating Expenses Ledger (`FR-06`, `FR-15`, `FR-16`)

**Objectives:**
1. **Real 7-Day Burn Rate & Reserved Stock Transparency in `inventory-hub.blade.php`:**
   - Replace the placeholder demo velocity calculation (`reorder_level / 4`) with a real `InventoryTelemetryService` (or method on `InventoryDeductionService`) aggregating actual negative `StockMovement` deductions (`order_deduction`, `rework_spoilage`, `spoilage_waste`) over the last 7 days per item, computing true `daily_burn`, `days_remaining`, and `Fast Moving` vs. `Slow / Idle` badges.
   - Display **`On Hand`**, **`Reserved`** (`reserved_qty`), and **`Available`** (`stock_qty - reserved_qty`) explicitly in Inventory Hub KPIs and material table rows, matching `FR-15` pessimistic locking behavior.
2. **Shop Operating Expenses Ledger (`shop_expenses` table + Analytics Hub Tab):**
   - Migration: `create_shop_expenses_table` (`id`, `print_shop_id`, `category` [`utilities`, `maintenance`, `rent`, `supplies`, `salaries`, `other`], `description`, `amount`, `expense_date`, `reference_no`, `logged_by`, timestamps).
   - Model `App\Models\ShopExpense` + tenant-scoped CRUD inside a new **`Expenses`** tab in `resources/views/pages/owner/analytics-hub.blade.php` (keeping the left sidebar lean!).
   - Extend `SalesAnalyticsService::getMetrics()` and `ReportService::buildSalesReport()` to include `operating_expenses` and **`true_net_income = gross_revenue - raw_material_cost - spoilage_loss - operating_expenses`**, plus category breakdown and inclusion in the printable/PDF/CSV Sales & Revenue Report (`FR-16`)!

**Verification Gate (`OWN-5` + Final Phase 4 Gate):**
- Add feature tests for real 7-day burn-rate calculation, reserved vs. available stock rendering, tenant-isolated expense logging, and reconciled True Net Income in both Analytics Hub and `FR-16` Sales Report PDF/CSV.
- Execute full verification suite inside Sail:
  ```bash
  ./vendor/bin/sail artisan migrate --force
  ./vendor/bin/sail composer test
  ./vendor/bin/sail npm run build
  ```
  Confirming **0 Pint errors**, **0 PHPStan Level 7 errors**, **100% Pest tests passing**, and clean Vite build.

---

## 3. Summary of Planned Schema & Route Additions

| Type | Additions |
| :--- | :--- |
| **Migrations (3)** | 1. `add_walk_in_and_channel_fields_to_orders_table` (`order_source`, `walk_in_customer_name`, `walk_in_customer_contact`, `discount_amount`)<br>2. `add_payment_channels_to_print_shops_table` (`payment_channels` JSON)<br>3. `create_shop_expenses_table` (`shop_expenses`) |
| **New Routes (5)** | `GET /owner/orders` (`owner.orders`), `GET /owner/production` (`owner.production-hub`), `GET /owner/pos` (`owner.pos`), `GET /owner/customers` (`owner.customers`), `GET /owner/shop-qr` (`owner.shop-qr`) |
| **New Services / Models** | `App\Services\CounterPosService`, `App\Models\ShopExpense` |
| **Zero Breaking Changes** | All 17 FR titles, existing customer/staff/admin routes, existing App Launcher + More Services App Store modal, and all 174 existing Pest tests remain fully preserved. |
