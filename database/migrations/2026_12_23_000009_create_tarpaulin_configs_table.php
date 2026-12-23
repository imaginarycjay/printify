<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tarpaulin_configs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('print_shop_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->json('materials')->nullable();
            $table->decimal('min_sqft', 8, 2)->default(6.00);
            $table->decimal('rush_fee', 10, 2)->default(100.00);
            $table->decimal('eyelets_per_corner_price', 10, 2)->default(0.00);
            $table->decimal('eyelets_per_ft_price', 10, 2)->default(10.00);
            $table->decimal('seaming_fee_per_ft', 10, 2)->default(5.00);
            $table->decimal('dowel_wood_price', 10, 2)->default(45.00);
            $table->decimal('dowel_pvc_price', 10, 2)->default(75.00);
            $table->unsignedSmallInteger('min_recommended_dpi')->default(150);
            $table->unsignedSmallInteger('standard_lead_time_days')->default(1);
            $table->boolean('auto_deduct_inventory')->default(true);
            $table->foreignId('bom_ink_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->decimal('bom_ink_ml_per_sqft', 8, 3)->default(1.200);
            $table->foreignId('bom_eyelet_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->foreignId('bom_dowel_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tarpaulin_configs');
    }
};
