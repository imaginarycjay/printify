<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_shops', function (Blueprint $table): void {
            $table->json('payment_channels')->nullable()->after('operating_hours');
        });
    }

    public function down(): void
    {
        Schema::table('print_shops', function (Blueprint $table): void {
            $table->dropColumn('payment_channels');
        });
    }
};
