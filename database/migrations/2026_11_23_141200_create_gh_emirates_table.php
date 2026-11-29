<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * General House — Emirates / Governorates (parent of serviceable areas/zones).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gh_emirates', function (Blueprint $table) {
            $table->id();
            $table->string('name_ar', 120);
            $table->string('name_en', 120);
            $table->enum('status', ['ACTIVE', 'INACTIVE'])->default('ACTIVE');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique('name_en', 'uq_gh_emirate_name_en');
            $table->unique('name_ar', 'uq_gh_emirate_name_ar');
            $table->index(['status', 'sort_order'], 'idx_gh_emirate_status_sort');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gh_emirates');
    }
};
