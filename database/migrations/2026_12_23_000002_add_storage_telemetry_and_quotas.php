<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('document_file_size_bytes')->nullable()->after('document_original_name');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->unsignedBigInteger('proof_file_size_bytes')->nullable()->after('proof_path');
        });

        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->unsignedInteger('default_shop_storage_quota_mb')->default(500)->after('max_upload_mb');
            $table->unsignedTinyInteger('storage_warning_threshold_percent')->default(80)->after('default_shop_storage_quota_mb');
        });

        Schema::table('print_shops', function (Blueprint $table): void {
            $table->unsignedInteger('storage_quota_mb')->nullable()->after('file_retention_days');
        });
    }

    public function down(): void
    {
        Schema::table('print_shops', function (Blueprint $table): void {
            $table->dropColumn('storage_quota_mb');
        });

        Schema::table('platform_settings', function (Blueprint $table): void {
            $table->dropColumn(['default_shop_storage_quota_mb', 'storage_warning_threshold_percent']);
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropColumn('proof_file_size_bytes');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('document_file_size_bytes');
        });
    }
};
