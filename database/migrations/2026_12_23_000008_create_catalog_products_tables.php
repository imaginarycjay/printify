<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('print_shop_id')->constrained()->cascadeOnDelete();
            $table->string('template_key', 64)->nullable()->index();
            $table->string('category', 80)->default('Custom Printing');
            $table->string('name', 160);
            $table->string('slug', 180);
            $table->text('description')->nullable();
            $table->string('thumbnail_path')->nullable();
            $table->string('pricing_mode', 32)->default('fixed');
            $table->decimal('min_area_units', 8, 2)->default(1.00);
            $table->string('unit_label', 40)->default('piece');
            $table->json('bulk_tiers')->nullable();
            $table->string('requires_artwork', 24)->default('optional');
            $table->json('allowed_file_types')->nullable();
            $table->unsignedSmallInteger('lead_time_days')->default(2);
            $table->json('flow_steps')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['print_shop_id', 'slug']);
        });

        Schema::create('catalog_product_variants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('sku', 80)->nullable();
            $table->text('description')->nullable();
            $table->decimal('cost_price', 12, 2)->default(0.00);
            $table->decimal('selling_price', 12, 2)->default(0.00);
            $table->string('unit_label', 40)->default('piece');
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('catalog_product_option_groups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('selection_type', 24)->default('radio');
            $table->string('pricing_type', 24)->default('fixed');
            $table->boolean('is_required')->default(false);
            $table->json('choices')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('catalog_product_addons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->nullable()->constrained('inventory_items')->nullOnDelete();
            $table->string('name', 120);
            $table->decimal('selling_price', 12, 2)->default(0.00);
            $table->decimal('cost_price', 12, 2)->default(0.00);
            $table->boolean('is_required')->default(false);
            $table->boolean('allow_multiple')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('catalog_product_form_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->string('section_name', 120)->default('Order Specifications');
            $table->string('field_key', 80);
            $table->string('label', 120);
            $table->string('field_type', 24)->default('text');
            $table->boolean('is_required')->default(false);
            $table->string('placeholder', 160)->nullable();
            $table->json('options')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('catalog_product_boms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->foreignId('catalog_product_variant_id')->nullable()->constrained('catalog_product_variants')->nullOnDelete();
            $table->foreignId('inventory_item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->string('component_name', 160);
            $table->string('usage_type', 24)->default('per_unit');
            $table->decimal('usage_qty', 10, 4)->default(1.0000);
            $table->string('unit', 32)->default('pcs');
            $table->string('condition_option_label', 120)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_product_boms');
        Schema::dropIfExists('catalog_product_form_fields');
        Schema::dropIfExists('catalog_product_addons');
        Schema::dropIfExists('catalog_product_option_groups');
        Schema::dropIfExists('catalog_product_variants');
        Schema::dropIfExists('catalog_products');
    }
};
