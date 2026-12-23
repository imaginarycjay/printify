<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rush_id_photo_configs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('print_shop_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->json('id_packages')->nullable();
            $table->json('photo_sizes')->nullable();
            $table->json('paper_finishes')->nullable();
            $table->json('bulk_tiers')->nullable();
            $table->decimal('bg_change_fee', 10, 2)->default(15.00);
            $table->decimal('formal_attire_fee', 10, 2)->default(30.00);
            $table->decimal('nametag_fee', 10, 2)->default(10.00);
            $table->decimal('softcopy_fee', 10, 2)->default(20.00);
            $table->decimal('cutting_fee', 10, 2)->default(0.00);
            $table->decimal('rush_fee', 10, 2)->default(30.00);
            $table->unsignedSmallInteger('min_recommended_dpi')->default(240);
            $table->unsignedSmallInteger('min_photo_order_qty')->default(1);
            $table->unsignedSmallInteger('standard_lead_time_days')->default(1);
            $table->boolean('allow_custom_mix')->default(true);
            $table->decimal('custom_mix_base_4r_price', 10, 2)->default(55.00);
            $table->decimal('custom_mix_base_a4_price', 10, 2)->default(95.00);
            $table->boolean('auto_deduct_inventory')->default(true);
            $table->foreignId('bom_ink_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->decimal('bom_ink_ml_per_4r_sheet', 8, 3)->default(0.800);
            $table->decimal('bom_ink_ml_per_a4_sheet', 8, 3)->default(2.500);
            $table->foreignId('bom_pouch_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rush_id_photo_configs');
    }
};
