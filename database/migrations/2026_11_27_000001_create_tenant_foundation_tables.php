<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 100)->unique();
            $table->string('business_type', 50)->nullable();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('logo_path', 2048)->nullable();
            $table->string('status', 20)->default('active');
            $table->string('timezone', 50)->default('Asia/Jakarta');
            $table->string('currency', 10)->default('IDR');
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('platform_admins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('role', 30)->default('super_admin');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('business_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->cascadeOnDelete();
            $table->string('business_name', 150);
            $table->text('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('logo_path', 2048)->nullable();
            $table->text('receipt_footer')->nullable();
            $table->boolean('tax_enabled')->default(false);
            // Rate disimpan dalam basis poin agar tetap bulat seperti nominal POS.
            $table->unsignedInteger('tax_rate')->default(0);
            $table->boolean('service_charge_enabled')->default(false);
            $table->unsignedInteger('service_charge_rate')->default(0);
            $table->string('timezone', 50)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('business_settings');
        Schema::dropIfExists('platform_admins');
        Schema::dropIfExists('tenants');
    }
};
