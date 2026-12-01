<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_gateway_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('subscription_payment_id')->nullable()->constrained('subscription_payments')->nullOnDelete();
            $table->string('gateway', 20);
            $table->string('reference_id', 100);
            $table->string('gateway_transaction_id', 100)->nullable();
            $table->string('gateway_checkout_id', 100)->nullable();
            $table->string('type', 30);
            $table->string('status', 30);
            $table->unsignedBigInteger('amount')->nullable();
            $table->string('currency', 3)->nullable();
            $table->string('channel', 50)->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();

            $table->unique(['gateway', 'reference_id', 'type'], 'payment_gateway_transactions_identity_unique');
            $table->index(['gateway', 'status'], 'payment_gateway_transactions_gateway_status_index');
            $table->index('gateway_transaction_id', 'payment_gateway_transactions_gateway_transaction_index');
        });

        Schema::create('payment_webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('gateway', 20);
            $table->string('event_key', 64)->unique();
            $table->string('event_type', 80)->nullable();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->foreignId('subscription_payment_id')->nullable()->constrained('subscription_payments')->nullOnDelete();
            $table->string('resource_id', 100)->nullable();
            $table->string('status', 20);
            $table->string('gateway_status', 40)->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->string('currency', 3)->nullable();
            $table->unsignedSmallInteger('response_code')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['gateway', 'status'], 'payment_webhook_events_gateway_status_index');
            $table->index(['subscription_payment_id', 'created_at'], 'payment_webhook_events_payment_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payment_gateway_transactions');
    }
};
