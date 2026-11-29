<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table): void {
            $table->string('gateway', 20)->nullable()->after('payment_method');
            $table->string('gateway_order_id', 100)->nullable()->after('gateway');
            $table->string('gateway_reference', 100)->nullable()->after('gateway_order_id');
            $table->string('gateway_status', 30)->nullable()->after('gateway_reference');
            $table->string('gateway_redirect_url', 2048)->nullable()->after('gateway_status');
            $table->timestamp('paid_at')->nullable()->after('verified_at');

            $table->unique('gateway_order_id', 'subscription_payments_gateway_order_id_unique');
            $table->unique('gateway_reference', 'subscription_payments_gateway_reference_unique');
            $table->index(['gateway', 'status'], 'subscription_payments_gateway_status_index');
            $table->index('paid_at', 'subscription_payments_paid_at_index');

            $table->string('proof_path', 2048)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('subscription_payments')
            ->whereNull('proof_path')
            ->update(['proof_path' => '']);

        Schema::table('subscription_payments', function (Blueprint $table): void {
            $table->dropIndex('subscription_payments_gateway_status_index');
            $table->dropIndex('subscription_payments_paid_at_index');
            $table->dropUnique('subscription_payments_gateway_order_id_unique');
            $table->dropUnique('subscription_payments_gateway_reference_unique');
            $table->dropColumn([
                'gateway',
                'gateway_order_id',
                'gateway_reference',
                'gateway_status',
                'gateway_redirect_url',
                'paid_at',
            ]);
            $table->string('proof_path', 2048)->nullable(false)->change();
        });
    }
};
