<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Katalog paket bersifat platform-wide; subscription, invoice, dan pembayaran
     * mengikuti isolasi tenant yang sama dengan tabel bisnis lainnya.
     */
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('code', 50)->unique();
            $table->text('description')->nullable();
            // Nominal Rupiah per periode tagihan, disimpan sebagai integer.
            $table->unsignedBigInteger('price');
            $table->unsignedTinyInteger('interval_months')->default(1);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('status', 20)->default('trial');
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('grandfathered')->default(false);
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'current_period_end']);
            $table->index(['status', 'trial_ends_at']);
        });

        Schema::create('subscription_invoices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->string('invoice_number', 50)->unique();
            // Snapshot nama dan harga: perubahan paket tidak boleh mengubah tagihan lama.
            $table->string('plan_name', 100);
            $table->unsignedBigInteger('amount');
            $table->dateTime('period_start');
            $table->dateTime('period_end');
            $table->dateTime('due_at');
            $table->string('status', 25)->default('unpaid');
            $table->text('rejection_note')->nullable();
            $table->timestamps();

            // Menjaga satu invoice per periode walaupun scheduler dijalankan dua kali.
            $table->unique(['subscription_id', 'period_start']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('subscription_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('invoice_id')->constrained('subscription_invoices')->restrictOnDelete();
            $table->string('payment_number', 50)->unique();
            $table->unsignedBigInteger('amount');
            $table->string('payment_method', 20)->default('TRANSFER');
            $table->string('proof_path', 2048);
            $table->text('note')->nullable();
            $table->string('status', 20)->default('pending');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['invoice_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
        Schema::dropIfExists('subscription_invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};
