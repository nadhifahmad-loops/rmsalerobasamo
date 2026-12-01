<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Perubahan status bersifat additive: tabel lama tetap dipakai, nilai lama
     * dipetakan ke kosakata status baru agar histori tidak hilang.
     */
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->timestamp('grace_until')->nullable()->after('current_period_end');
            $table->index(['status', 'grace_until'], 'subscriptions_status_grace_index');
        });

        Schema::table('subscription_invoices', function (Blueprint $table): void {
            $table->timestamp('reminder_sent_at')->nullable()->after('due_at');
        });

        Schema::table('subscription_payments', function (Blueprint $table): void {
            $table->string('gateway_checkout_id', 100)->nullable()->after('gateway_order_id');
            $table->timestamp('gateway_checked_at')->nullable()->after('gateway_status');

            $table->unique('gateway_checkout_id', 'subscription_payments_gateway_checkout_id_unique');
        });

        DB::table('subscriptions')->where('status', 'trial')->update(['status' => 'trialing']);
        DB::table('subscriptions')->where('status', 'cancelled')->update(['status' => 'canceled']);

        DB::table('subscription_invoices')->where('status', 'unpaid')->update(['status' => 'pending']);
        DB::table('subscription_invoices')->where('status', 'pending_verification')->update(['status' => 'awaiting_payment']);
        DB::table('subscription_invoices')->where('status', 'rejected')->update(['status' => 'failed']);

        DB::table('subscription_payments')->where('status', 'rejected')->update(['status' => 'failed']);
    }

    public function down(): void
    {
        DB::table('subscriptions')->where('status', 'trialing')->update(['status' => 'trial']);
        DB::table('subscriptions')->where('status', 'canceled')->update(['status' => 'cancelled']);

        DB::table('subscription_invoices')->where('status', 'pending')->update(['status' => 'unpaid']);
        DB::table('subscription_invoices')->where('status', 'awaiting_payment')->update(['status' => 'pending_verification']);
        DB::table('subscription_invoices')->whereIn('status', ['failed', 'expired', 'canceled', 'refunded'])
            ->update(['status' => 'rejected']);

        DB::table('subscription_payments')->whereIn('status', ['failed', 'expired', 'canceled', 'refunded'])
            ->update(['status' => 'rejected']);

        Schema::table('subscription_payments', function (Blueprint $table): void {
            $table->dropUnique('subscription_payments_gateway_checkout_id_unique');
            $table->dropColumn(['gateway_checkout_id', 'gateway_checked_at']);
        });

        Schema::table('subscription_invoices', function (Blueprint $table): void {
            $table->dropColumn('reminder_sent_at');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropIndex('subscriptions_status_grace_index');
            $table->dropColumn('grace_until');
        });
    }
};
