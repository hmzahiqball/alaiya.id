<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'paid_at')) {
                $table->dateTime('paid_at')->nullable()->after('payment_deadline');
            }
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('proof_path')->nullable()->change();

            if (!Schema::hasColumn('payments', 'midtrans_order_id')) {
                $table->string('midtrans_order_id', 60)->nullable()->unique()->after('order_id');
            }
            if (!Schema::hasColumn('payments', 'snap_token')) {
                $table->string('snap_token', 255)->nullable()->after('midtrans_order_id');
            }
            if (!Schema::hasColumn('payments', 'snap_redirect_url')) {
                $table->string('snap_redirect_url', 500)->nullable()->after('snap_token');
            }
            if (!Schema::hasColumn('payments', 'payment_type')) {
                $table->string('payment_type', 50)->nullable()->after('amount');
            }
            if (!Schema::hasColumn('payments', 'transaction_status')) {
                $table->string('transaction_status', 30)->nullable()->after('status');
            }
            if (!Schema::hasColumn('payments', 'fraud_status')) {
                $table->string('fraud_status', 20)->nullable()->after('transaction_status');
            }
            if (!Schema::hasColumn('payments', 'midtrans_transaction_id')) {
                $table->string('midtrans_transaction_id', 100)->nullable()->after('fraud_status');
            }
            if (!Schema::hasColumn('payments', 'paid_at')) {
                $table->dateTime('paid_at')->nullable()->after('verified_at');
            }
            if (!Schema::hasColumn('payments', 'is_late_settlement')) {
                $table->boolean('is_late_settlement')->default(false)->after('paid_at');
            }
            if (!Schema::hasColumn('payments', 'raw_payload')) {
                $table->json('raw_payload')->nullable()->after('is_late_settlement');
            }

            $table->index(['order_id', 'status']);
            $table->index(['transaction_status', 'paid_at']);
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['order_id', 'status']);
            $table->dropIndex(['transaction_status', 'paid_at']);
            $table->dropColumn([
                'midtrans_order_id',
                'snap_token',
                'snap_redirect_url',
                'payment_type',
                'transaction_status',
                'fraud_status',
                'midtrans_transaction_id',
                'paid_at',
                'is_late_settlement',
                'raw_payload',
            ]);
        });

        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'paid_at')) {
                $table->dropColumn('paid_at');
            }
        });
    }
};
