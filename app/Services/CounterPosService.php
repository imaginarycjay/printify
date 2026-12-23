<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\CatalogProduct;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PrintShop;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CounterPosService
{
    public function __construct(
        private OrderCheckoutService $checkoutService,
        private InventoryDeductionService $inventoryDeductionService,
        private PaymentService $paymentService,
        private StorageTelemetryService $storageTelemetryService,
        private AuditLogger $auditLogger,
    ) {}

    /**
     * Create a walk-in counter order (document printing, thesis binding, and/or retail add-ons),
     * atomically reserve/deduct inventory, and record the verified upfront/full counter payment.
     *
     * @param  array<int, array<string, mixed>>  $cartItems
     * @return array{order: Order, payment: Payment, change_due: float}
     *
     * @throws InsufficientStockException
     * @throws ValidationException
     */
    public function createWalkInOrder(
        PrintShop $shop,
        User $actor,
        array $cartItems,
        ?User $customer = null,
        ?string $walkInName = null,
        ?string $walkInContact = null,
        bool $isRush = false,
        float $discountAmount = 0.0,
        string $paymentOption = Order::PAYMENT_OPTION_FULL_100,
        string $paymentMethod = 'cash_counter',
        float $amountTendered = 0.0,
        ?string $referenceNo = null,
        ?string $notes = null,
    ): array {
        $actorShop = $actor->operationalShop();
        abort_unless($actorShop !== null && $actorShop->id === $shop->id, 403, 'Unauthorized counter POS access.');

        if ($cartItems === []) {
            throw ValidationException::withMessages([
                'cart' => 'Add at least one service or retail item to complete a counter order.',
            ]);
        }

        if (! in_array($paymentOption, [Order::PAYMENT_OPTION_FULL_100, Order::PAYMENT_OPTION_DOWNPAYMENT_50], true)) {
            $paymentOption = Order::PAYMENT_OPTION_FULL_100;
        }

        if (! in_array($paymentMethod, ['cash_counter', 'gcash', 'maya', 'bank_transfer'], true)) {
            $paymentMethod = 'cash_counter';
        }

        $preparedPrintItems = [];
        $preparedRetailItems = [];
        $subtotalAmount = 0.0;
        $applicableRushFee = 0.0;

        foreach ($cartItems as $index => $rawItem) {
            $serviceKey = (string) ($rawItem['service_key'] ?? 'document_printing');

            if ($serviceKey === 'retail_addon') {
                $inventoryId = (int) ($rawItem['inventory_item_id'] ?? 0);
                $qty = max(1, (int) ($rawItem['copies_count'] ?? 1));

                /** @var InventoryItem|null $inventoryItem */
                $inventoryItem = $shop->inventoryItems()
                    ->where('item_type', InventoryItem::TYPE_READY_TO_SELL)
                    ->find($inventoryId);

                if (! $inventoryItem) {
                    throw ValidationException::withMessages([
                        "cart.{$index}" => 'Selected retail item was not found in your shop inventory.',
                    ]);
                }

                $unitPrice = round((float) ($inventoryItem->selling_price ?? 0.0), 2);
                $lineTotal = round($unitPrice * $qty, 2);

                $preparedRetailItems[] = [
                    'inventory_item_id' => $inventoryItem->id,
                    'name' => $inventoryItem->name,
                    'unit_price' => $unitPrice,
                    'qty' => $qty,
                    'total_price' => $lineTotal,
                ];
                $subtotalAmount += $lineTotal;

                continue;
            }

            /** @var UploadedFile|null $uploadedFile */
            $uploadedFile = ($rawItem['document_file'] ?? null) instanceof UploadedFile ? $rawItem['document_file'] : null;
            $existingPath = is_string($rawItem['existing_file_path'] ?? null) ? $rawItem['existing_file_path'] : null;

            if ($serviceKey === 'custom_product' || isset($rawItem['catalog_product_id'])) {
                $productId = (int) ($rawItem['catalog_product_id'] ?? 0);
                /** @var CatalogProduct|null $product */
                $product = CatalogProduct::where('print_shop_id', $shop->id)->readyForSale()->find($productId);
                if (! $product instanceof CatalogProduct) {
                    throw ValidationException::withMessages([
                        "cart.{$index}" => 'Selected custom product is unavailable or requires setup.',
                    ]);
                }

                $pricing = app(CatalogProductPricingService::class)->calculate($shop, $product, $rawItem);
                $variant = $pricing['variant'];
                $paperLabel = $pricing['width'] !== null && $pricing['height'] !== null
                    ? "{$pricing['width']} x {$pricing['height']} {$product->unit_label}"
                    : ($variant->unit_label ?: $product->unit_label);

                $preparedPrintItems[] = [
                    'service_key' => $product->template_key ?: 'custom_product',
                    'catalog_product_id' => $product->id,
                    'catalog_product_variant_id' => $variant->id,
                    'binding_type' => 'none',
                    'fulfillment_type' => OrderItem::FULFILLMENT_FULL_PACKAGE,
                    'is_paper_received' => true,
                    'estimated_spine_thickness_mm' => 0.0,
                    'bw_pages_count' => 0,
                    'color_pages_count' => 0,
                    'total_pages_count' => 0,
                    'specifications' => $pricing['specifications'],
                    'cover_color' => null,
                    'foil_color' => null,
                    'paper_size' => $paperLabel,
                    'copies_count' => $pricing['quantity'],
                    'custom_fields_data' => $pricing['form_answers'],
                    'selected_addons' => $pricing['selected_addons'],
                    'uploaded_file' => $uploadedFile,
                    'existing_file_path' => $existingPath,
                    'document_original_name' => $rawItem['document_original_name'] ?? null,
                    'preflight_metadata' => is_array($rawItem['preflight_metadata'] ?? null) ? $rawItem['preflight_metadata'] : null,
                    'unit_price' => $pricing['unit_price'],
                    'total_price' => $pricing['total_price'],
                ];

                $subtotalAmount += $pricing['total_price'];
                $applicableRushFee = max($applicableRushFee, 100.00);
            } elseif ($serviceKey === 'tarpaulin') {
                $pricing = app(TarpaulinPricingService::class)->calculate($shop, $rawItem);

                $preparedPrintItems[] = [
                    'service_key' => 'tarpaulin',
                    'catalog_product_id' => null,
                    'catalog_product_variant_id' => null,
                    'binding_type' => 'none',
                    'fulfillment_type' => OrderItem::FULFILLMENT_FULL_PACKAGE,
                    'is_paper_received' => true,
                    'estimated_spine_thickness_mm' => 0.0,
                    'bw_pages_count' => 0,
                    'color_pages_count' => 0,
                    'total_pages_count' => 0,
                    'specifications' => $pricing['specifications'],
                    'cover_color' => null,
                    'foil_color' => null,
                    'paper_size' => "{$pricing['width_ft']}ft x {$pricing['height_ft']}ft",
                    'copies_count' => $pricing['copies_count'],
                    'custom_fields_data' => [
                        'service_key' => 'tarpaulin',
                        'material' => $pricing['material_name'],
                        'dimensions' => "{$pricing['width_ft']}ft x {$pricing['height_ft']}ft ({$pricing['billable_sqft']} sq.ft.)",
                        'eyelets' => "{$pricing['eyelet_count_total']} pcs ({$pricing['eyelet_mode']})",
                        'seaming' => $pricing['include_seaming'] ? 'Yes' : 'No',
                        'dowels' => $pricing['dowel_type'] === 'none' ? 'None' : ucfirst($pricing['dowel_type']),
                    ],
                    'selected_addons' => null,
                    'uploaded_file' => $uploadedFile,
                    'existing_file_path' => $existingPath,
                    'document_original_name' => $rawItem['document_original_name'] ?? null,
                    'preflight_metadata' => is_array($rawItem['preflight_metadata'] ?? null) ? $rawItem['preflight_metadata'] : null,
                    'unit_price' => $pricing['unit_price'],
                    'total_price' => $pricing['total_price'],
                ];

                $subtotalAmount += $pricing['total_price'];
                $applicableRushFee = max($applicableRushFee, $pricing['rush_fee']);
            } elseif ($serviceKey === 'rush_id_photo') {
                $pricing = app(RushIdPhotoPricingService::class)->calculate($shop, $rawItem);

                $preparedPrintItems[] = [
                    'service_key' => 'rush_id_photo',
                    'catalog_product_id' => null,
                    'catalog_product_variant_id' => null,
                    'binding_type' => 'none',
                    'fulfillment_type' => OrderItem::FULFILLMENT_FULL_PACKAGE,
                    'is_paper_received' => true,
                    'estimated_spine_thickness_mm' => 0.0,
                    'bw_pages_count' => 0,
                    'color_pages_count' => 0,
                    'total_pages_count' => $pricing['sheets_required'],
                    'specifications' => $pricing['specifications'],
                    'cover_color' => null,
                    'foil_color' => null,
                    'paper_size' => "{$pricing['sheet_size']} ({$pricing['sheets_required']} ".($pricing['sheets_required'] === 1 ? 'sheet' : 'sheets').')',
                    'copies_count' => $pricing['copies_count'],
                    'custom_fields_data' => $pricing['custom_fields_data'],
                    'selected_addons' => null,
                    'uploaded_file' => $uploadedFile,
                    'existing_file_path' => $existingPath,
                    'document_original_name' => $rawItem['document_original_name'] ?? null,
                    'preflight_metadata' => is_array($rawItem['preflight_metadata'] ?? null)
                        ? $rawItem['preflight_metadata']
                        : ($pricing['effective_dpi'] !== null ? [
                            'effective_dpi' => $pricing['effective_dpi'],
                            'dpi_status' => $pricing['dpi_status'],
                            'dpi_warning' => $pricing['dpi_warning'],
                            'min_recommended_dpi' => $pricing['min_recommended_dpi'],
                        ] : null),
                    'unit_price' => $pricing['unit_price'],
                    'total_price' => $pricing['total_price'],
                ];

                $subtotalAmount += $pricing['total_price'];
                $applicableRushFee = max($applicableRushFee, $pricing['rush_fee']);
            } elseif ($serviceKey === 'thesis_binding') {
                $this->checkoutService->validateBindingLimits($shop, $rawItem);
                $this->checkoutService->validateUploadFile($uploadedFile, false, "cart.{$index}.document_file");
                $pricing = $this->checkoutService->calculateThesisItemPricing($shop, $rawItem);

                $fulfillmentType = (string) ($rawItem['fulfillment_type'] ?? OrderItem::FULFILLMENT_FULL_PACKAGE);
                $isCoverOnly = $fulfillmentType === OrderItem::FULFILLMENT_COVER_ONLY;
                $bindingType = $isCoverOnly ? 'hardbound' : (string) ($rawItem['binding_type'] ?? 'hardbound');
                $printSides = (string) ($rawItem['print_sides'] ?? 'simplex');

                $preparedPrintItems[] = [
                    'service_key' => 'thesis_binding',
                    'binding_type' => $bindingType,
                    'fulfillment_type' => $fulfillmentType,
                    'is_paper_received' => $isCoverOnly,
                    'estimated_spine_thickness_mm' => $pricing['estimated_spine_mm'],
                    'bw_pages_count' => $pricing['bw_pages_count'],
                    'color_pages_count' => $pricing['color_pages_count'],
                    'total_pages_count' => $pricing['total_pages'],
                    'cover_color' => $bindingType === 'hardbound' ? (string) ($rawItem['cover_color'] ?? 'Maroon') : 'Clear PVC / Standard Cardstock',
                    'foil_color' => $bindingType === 'hardbound' ? (string) ($rawItem['foil_color'] ?? 'Gold') : null,
                    'paper_size' => (string) ($rawItem['paper_size'] ?? 'A4'),
                    'copies_count' => max(1, (int) ($rawItem['copies_count'] ?? 1)),
                    'custom_fields_data' => [
                        'service_key' => 'thesis_binding',
                        'print_sides' => $printSides,
                        'Thesis Title' => (string) ($rawItem['title'] ?? 'Walk-In Thesis Order'),
                    ],
                    'selected_addons' => $pricing['selected_addons_details'],
                    'uploaded_file' => $uploadedFile,
                    'existing_file_path' => $existingPath,
                    'document_original_name' => $rawItem['document_original_name'] ?? null,
                    'preflight_metadata' => is_array($rawItem['preflight_metadata'] ?? null) ? $rawItem['preflight_metadata'] : null,
                    'unit_price' => $pricing['unit_price'],
                    'total_price' => $pricing['total_price'],
                ];

                $subtotalAmount += $pricing['total_price'];
                $applicableRushFee = max($applicableRushFee, $pricing['rush_fee']);
            } else {
                $this->checkoutService->validateUploadFile($uploadedFile, false, "cart.{$index}.document_file");
                $pricing = $this->checkoutService->calculateDocumentItemPricing($shop, $rawItem);
                $finishingType = (string) ($rawItem['finishing_type'] ?? 'loose');
                $printSides = (string) ($rawItem['print_sides'] ?? 'simplex');

                $preparedPrintItems[] = [
                    'service_key' => 'document_printing',
                    'binding_type' => $finishingType === 'ring_bind' ? 'ring_bind' : 'none',
                    'fulfillment_type' => OrderItem::FULFILLMENT_FULL_PACKAGE,
                    'is_paper_received' => true,
                    'estimated_spine_thickness_mm' => round($pricing['physical_sheets_per_copy'] * 0.1, 1),
                    'bw_pages_count' => $pricing['bw_pages_count'],
                    'color_pages_count' => $pricing['color_pages_count'],
                    'total_pages_count' => $pricing['total_pages'],
                    'cover_color' => (string) ($rawItem['ring_back_cover_color'] ?? 'Blue'),
                    'foil_color' => null,
                    'paper_size' => (string) ($rawItem['paper_size'] ?? 'A4'),
                    'copies_count' => max(1, (int) ($rawItem['copies_count'] ?? 1)),
                    'custom_fields_data' => [
                        'service_key' => 'document_printing',
                        'color_mode' => (string) ($rawItem['color_mode'] ?? 'bw'),
                        'custom_color_pages' => (string) ($rawItem['custom_color_pages'] ?? ''),
                        'paper_stock' => (string) ($rawItem['paper_stock'] ?? '70gsm'),
                        'print_sides' => $printSides,
                        'finishing_type' => $finishingType,
                        'ring_back_cover_color' => (string) ($rawItem['ring_back_cover_color'] ?? 'Blue'),
                        'physical_sheets_per_copy' => $pricing['physical_sheets_per_copy'],
                        'total_physical_sheets' => $pricing['total_physical_sheets'],
                    ],
                    'selected_addons' => null,
                    'uploaded_file' => $uploadedFile,
                    'existing_file_path' => $existingPath,
                    'document_original_name' => $rawItem['document_original_name'] ?? null,
                    'preflight_metadata' => is_array($rawItem['preflight_metadata'] ?? null) ? $rawItem['preflight_metadata'] : null,
                    'unit_price' => $pricing['per_copy_total'],
                    'total_price' => $pricing['total_price'],
                ];

                $subtotalAmount += $pricing['total_price'];
                $applicableRushFee = max($applicableRushFee, $pricing['rush_fee']);
            }
        }

        $rushTotal = ($isRush && $preparedPrintItems !== []) ? round($applicableRushFee, 2) : 0.0;
        $subtotalAmount = round($subtotalAmount, 2);
        $grossBeforeDiscount = round($subtotalAmount + $rushTotal, 2);
        $appliedDiscount = round(max(0.0, min($discountAmount, $grossBeforeDiscount)), 2);
        $grandTotal = max(0.01, round($grossBeforeDiscount - $appliedDiscount, 2));

        $minRequired = $paymentOption === Order::PAYMENT_OPTION_DOWNPAYMENT_50
            ? round($grandTotal * 0.50, 2)
            : $grandTotal;

        $tendered = round($amountTendered, 2);
        if ($tendered + 0.001 < $minRequired) {
            $minFmt = number_format($minRequired, 2);
            throw ValidationException::withMessages([
                'amount_tendered' => "Amount tendered must be at least ₱{$minFmt} for the selected payment option.",
            ]);
        }

        $appliedPaymentAmount = min($tendered, $grandTotal);
        $changeDue = max(0.0, round($tendered - $appliedPaymentAmount, 2));

        $incomingBytes = 0;
        foreach ($preparedPrintItems as $itemData) {
            $incomingBytes += $this->storageTelemetryService->resolveFileSizeBytes(
                $itemData['existing_file_path'],
                $itemData['uploaded_file'] instanceof UploadedFile ? $itemData['uploaded_file'] : null,
            );
        }
        $this->storageTelemetryService->assertShopHasStorageCapacity($shop, $incomingBytes, 'cart');

        $newlyStoredFiles = [];
        $distinctServices = collect($preparedPrintItems)->pluck('service_key')->unique()->values();
        $resolvedCustomerName = $customer
            ? $customer->name
            : (trim((string) $walkInName) !== '' ? trim((string) $walkInName) : 'Walk-In Customer');
        $resolvedContact = $customer
            ? $customer->email
            : (trim((string) $walkInContact) !== '' ? trim((string) $walkInContact) : null);

        try {
            return DB::transaction(function () use (
                $shop,
                $actor,
                $customer,
                $resolvedCustomerName,
                $resolvedContact,
                $distinctServices,
                $preparedPrintItems,
                $preparedRetailItems,
                $subtotalAmount,
                $rushTotal,
                $appliedDiscount,
                $grandTotal,
                $isRush,
                $paymentOption,
                $paymentMethod,
                $appliedPaymentAmount,
                $changeDue,
                $referenceNo,
                $notes,
                &$newlyStoredFiles,
            ): array {
                $isRetailOnly = $preparedPrintItems === [];

                $order = Order::create([
                    'order_number' => Order::generateOrderNumber(),
                    'tracking_code' => Order::generateTrackingCode(),
                    'print_shop_id' => $shop->id,
                    'customer_id' => $customer ? $customer->id : $actor->id,
                    'walk_in_customer_name' => $customer ? null : $resolvedCustomerName,
                    'walk_in_customer_contact' => $customer ? null : $resolvedContact,
                    'service_key' => $distinctServices->count() === 1 ? $distinctServices->first() : null,
                    'order_source' => Order::SOURCE_WALK_IN_POS,
                    'order_status' => Order::STATUS_PENDING_PAYMENT,
                    'payment_status' => Order::PAYMENT_UNPAID,
                    'payment_option' => $paymentOption,
                    'subtotal_amount' => $subtotalAmount,
                    'rush_fee_amount' => $rushTotal,
                    'discount_amount' => $appliedDiscount,
                    'total_amount' => $grandTotal,
                    'amount_paid' => 0.0,
                    'balance_due' => $grandTotal,
                    'refund_due' => 0.0,
                    'refund_status' => Order::REFUND_NONE,
                    'is_rush' => $isRush,
                    'target_completion_date' => Carbon::now()->addDays($isRush ? 1 : 2)->toDateString(),
                    'production_stage' => $isRetailOnly ? Order::STAGE_COMPLETED : Order::STAGE_QUEUE,
                    'staff_notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                ]);

                // Create print / binding items
                foreach ($preparedPrintItems as $itemData) {
                    $filePath = $itemData['existing_file_path'];
                    $originalName = $itemData['document_original_name'];

                    if ($itemData['uploaded_file'] instanceof UploadedFile) {
                        $stored = $itemData['uploaded_file']->store('orders/documents', 'local');
                        if (is_string($stored)) {
                            $filePath = $stored;
                            $newlyStoredFiles[] = $stored;
                            $originalName = $itemData['uploaded_file']->getClientOriginalName();
                        }
                    }

                    $fileSizeBytes = $filePath !== null
                        ? $this->storageTelemetryService->resolveFileSizeBytes(
                            $filePath,
                            $itemData['uploaded_file'] instanceof UploadedFile ? $itemData['uploaded_file'] : null,
                        )
                        : null;

                    OrderItem::create([
                        'order_id' => $order->id,
                        'service_key' => $itemData['service_key'],
                        'catalog_product_id' => $itemData['catalog_product_id'] ?? null,
                        'catalog_product_variant_id' => $itemData['catalog_product_variant_id'] ?? null,
                        'binding_type' => $itemData['binding_type'],
                        'fulfillment_type' => $itemData['fulfillment_type'],
                        'is_paper_received' => $itemData['is_paper_received'],
                        'estimated_spine_thickness_mm' => $itemData['estimated_spine_thickness_mm'],
                        'bw_pages_count' => $itemData['bw_pages_count'],
                        'color_pages_count' => $itemData['color_pages_count'],
                        'total_pages_count' => $itemData['total_pages_count'],
                        'specifications' => $itemData['specifications'] ?? null,
                        'cover_color' => $itemData['cover_color'],
                        'foil_color' => $itemData['foil_color'],
                        'paper_size' => $itemData['paper_size'],
                        'copies_count' => $itemData['copies_count'],
                        'custom_fields_data' => $itemData['custom_fields_data'],
                        'selected_addons' => $itemData['selected_addons'],
                        'document_file_path' => $filePath,
                        'document_original_name' => $originalName,
                        'document_file_size_bytes' => $fileSizeBytes,
                        'preflight_metadata' => $itemData['preflight_metadata'],
                        'production_stage' => OrderItem::STAGE_QUEUE,
                        'prepress_status' => OrderItem::PREPRESS_PENDING,
                        'is_spec_locked' => false,
                        'unit_price' => $itemData['unit_price'],
                        'total_price' => $itemData['total_price'],
                    ]);
                }

                // Deduct retail ready-to-sell items atomically under lockForUpdate
                if ($preparedRetailItems !== []) {
                    $retailIds = collect($preparedRetailItems)->pluck('inventory_item_id')->unique()->sort()->values()->all();
                    $lockedInventory = InventoryItem::where('print_shop_id', $shop->id)
                        ->whereIn('id', $retailIds)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get()
                        ->keyBy('id');

                    foreach ($preparedRetailItems as $retail) {
                        /** @var InventoryItem|null $inv */
                        $inv = $lockedInventory->get($retail['inventory_item_id']);
                        $available = $inv ? max(0.0, (float) $inv->stock_qty - (float) ($inv->reserved_qty ?? 0)) : 0.0;

                        if (! $inv || $available < (float) $retail['qty']) {
                            throw new InsufficientStockException(
                                inventoryItemId: $retail['inventory_item_id'],
                                itemName: $retail['name'],
                                requestedQty: (float) $retail['qty'],
                                availableQty: $available,
                                unit: $inv !== null ? $inv->unit : 'pcs',
                            );
                        }

                        $prevStock = (float) $inv->stock_qty;
                        $newStock = max(0.0, $prevStock - (float) $retail['qty']);
                        $inv->update(['stock_qty' => $newStock]);

                        $retailOrderItem = OrderItem::create([
                            'order_id' => $order->id,
                            'service_key' => 'retail_addon',
                            'binding_type' => 'none',
                            'fulfillment_type' => OrderItem::FULFILLMENT_FULL_PACKAGE,
                            'is_paper_received' => true,
                            'bw_pages_count' => 0,
                            'color_pages_count' => 0,
                            'total_pages_count' => 0,
                            'paper_size' => 'N/A',
                            'copies_count' => $retail['qty'],
                            'custom_fields_data' => [
                                'service_key' => 'retail_addon',
                                'item_name' => $retail['name'],
                                'inventory_item_id' => $retail['inventory_item_id'],
                            ],
                            'production_stage' => OrderItem::STAGE_CLAIMED,
                            'prepress_status' => OrderItem::PREPRESS_APPROVED,
                            'is_spec_locked' => true,
                            'claimed_at' => now(),
                            'unit_price' => $retail['unit_price'],
                            'total_price' => $retail['total_price'],
                        ]);

                        StockMovement::create([
                            'inventory_item_id' => $inv->id,
                            'order_item_id' => $retailOrderItem->id,
                            'movement_type' => StockMovement::TYPE_PRODUCTION_DEDUCTION,
                            'quantity' => -1 * (float) $retail['qty'],
                            'previous_stock' => $prevStock,
                            'resulting_stock' => $newStock,
                            'reference_note' => "Walk-In POS retail sale ({$order->order_number})",
                            'logged_by' => $actor->id,
                        ]);
                    }
                }

                // Atomically reserve BOM inventory for print / binding items
                if ($preparedPrintItems !== []) {
                    $order->load('items');
                    $this->inventoryDeductionService->reserveForOrderItems($order, $actor);
                }

                // Record verified counter payment
                $payment = $this->paymentService->recordOfflineCounterPayment(
                    order: $order,
                    actor: $actor,
                    amount: $appliedPaymentAmount,
                    paymentMethod: $paymentMethod,
                    referenceNo: $referenceNo,
                );

                $order->refresh();

                // Complete immediately if retail-only and fully settled
                if ($isRetailOnly && (float) $order->balance_due <= 0.0) {
                    $order->update([
                        'order_status' => Order::STATUS_COMPLETED,
                        'production_stage' => Order::STAGE_COMPLETED,
                        'completed_at' => now(),
                    ]);
                }

                $this->auditLogger->log(
                    action: 'order.walk_in_pos_created',
                    auditable: $order,
                    printShopId: $shop->id,
                    actor: $actor,
                    metadata: [
                        'order_number' => $order->order_number,
                        'tracking_code' => $order->tracking_code,
                        'total_amount' => $grandTotal,
                        'discount_amount' => $appliedDiscount,
                        'amount_paid' => $appliedPaymentAmount,
                        'change_due' => $changeDue,
                    ],
                );

                return [
                    'order' => $order->fresh(['items', 'payments']) ?? $order,
                    'payment' => $payment,
                    'change_due' => $changeDue,
                ];
            });
        } catch (\Throwable $e) {
            foreach ($newlyStoredFiles as $storedPath) {
                Storage::disk('local')->delete($storedPath);
            }

            throw $e;
        }
    }
}
