<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('order_source', 32)->default('online')->after('service_key');
            $table->string('walk_in_customer_name', 120)->nullable()->after('customer_id');
            $table->string('walk_in_customer_contact', 120)->nullable()->after('walk_in_customer_name');
            $table->decimal('discount_amount', 10, 2)->default(0)->after('rush_fee_amount');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn([
                'order_source',
                'walk_in_customer_name',
                'walk_in_customer_contact',
                'discount_amount',
            ]);
        });
    }
};
