<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GH-14 Option C: reusable B2C price lists + per-customer offering overrides.
 * Precedence: CUSTOMER_OVERRIDE → PRICE_LIST → STANDARD. B2B contracts unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gh_price_lists', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 190);
            $table->string('name_en', 190)->nullable();
            $table->string('status', 20)->default('ACTIVE');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'name_ar'], 'idx_gh_price_lists_status_name');
        });

        Schema::create('gh_price_list_offerings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('price_list_id')->constrained('gh_price_lists')->restrictOnDelete();
            $table->foreignId('offering_id')->constrained('gh_product_offerings')->restrictOnDelete();
            $table->decimal('unit_price', 12, 2);
            $table->string('currency', 3)->default('AED');
            $table->string('status', 20)->default('ACTIVE');
            $table->timestamps();

            $table->unique(['price_list_id', 'offering_id'], 'uq_gh_plo_list_offering');
            $table->index(['price_list_id', 'status'], 'idx_gh_plo_list_status');
        });

        Schema::create('gh_customer_offering_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('gh_customers')->restrictOnDelete();
            $table->foreignId('offering_id')->constrained('gh_product_offerings')->restrictOnDelete();
            $table->decimal('unit_price', 12, 2);
            $table->string('currency', 3)->default('AED');
            $table->string('status', 20)->default('ACTIVE');
            $table->timestamps();

            $table->unique(['customer_id', 'offering_id'], 'uq_gh_cop_customer_offering');
            $table->index(['customer_id', 'status'], 'idx_gh_cop_customer_status');
        });

        Schema::table('gh_customers', function (Blueprint $table) {
            $table->foreignId('price_list_id')
                ->nullable()
                ->after('notes')
                ->constrained('gh_price_lists')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('gh_customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('price_list_id');
        });
        Schema::dropIfExists('gh_customer_offering_prices');
        Schema::dropIfExists('gh_price_list_offerings');
        Schema::dropIfExists('gh_price_lists');
    }
};
