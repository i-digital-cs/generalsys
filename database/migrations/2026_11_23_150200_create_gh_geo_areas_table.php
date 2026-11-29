<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Generic geographic hierarchy (unlimited nesting).
 * parent_scope mirrors parent_id (0 = root) so MySQL/SQLite can enforce
 * sibling AND root name uniqueness (NULL parent_id cannot be UNIQUE alone).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gh_geo_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('gh_geo_areas')
                ->restrictOnDelete();
            $table->unsignedBigInteger('parent_scope')->default(0);
            $table->string('name_ar', 120);
            $table->string('name_en', 120);
            $table->string('type', 60);
            $table->enum('status', ['ACTIVE', 'INACTIVE'])->default('ACTIVE');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['parent_scope', 'name_en'], 'uq_gh_geo_sibling_name_en');
            $table->unique(['parent_scope', 'name_ar'], 'uq_gh_geo_sibling_name_ar');
            $table->index(['parent_id', 'status', 'sort_order'], 'idx_gh_geo_parent_status_sort');
            $table->index(['type', 'status'], 'idx_gh_geo_type_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gh_geo_areas');
    }
};
