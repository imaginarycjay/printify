<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('printers', function (Blueprint $table): void {
            $table->string('connection_mode', 20)->default('browser')->after('is_wide_format');
            $table->string('bridge_device_name', 160)->nullable()->after('connection_mode');
            $table->string('bridge_token_hash', 64)->nullable()->unique()->after('bridge_device_name');
            $table->timestamp('bridge_last_seen_at')->nullable()->after('bridge_token_hash');
            $table->json('bridge_meta')->nullable()->after('bridge_last_seen_at');
        });

        Schema::create('print_spool_jobs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('print_shop_id')->constrained('print_shops')->cascadeOnDelete();
            $table->foreignId('printer_id')->constrained('printers')->cascadeOnDelete();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 30)->default('queued');
            $table->json('job_ticket');
            $table->text('error_message')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['printer_id', 'status', 'created_at']);
            $table->index(['order_item_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_spool_jobs');

        Schema::table('printers', function (Blueprint $table): void {
            $table->dropUnique(['bridge_token_hash']);
            $table->dropColumn([
                'connection_mode',
                'bridge_device_name',
                'bridge_token_hash',
                'bridge_last_seen_at',
                'bridge_meta',
            ]);
        });
    }
};
