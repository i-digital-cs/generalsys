<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attach areas (gh_zones) to Emirates. Nullable until legacy rows are mapped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gh_zones', function (Blueprint $table) {
            $table->foreignId('emirate_id')
                ->nullable()
                ->after('id')
                ->constrained('gh_emirates')
                ->restrictOnDelete();
            $table->index(['emirate_id', 'status', 'sort_order'], 'idx_gh_zone_emirate_status_sort');
        });
    }

    public function down(): void
    {
        Schema::table('gh_zones', function (Blueprint $table) {
            $table->dropForeign(['emirate_id']);
            $table->dropIndex('idx_gh_zone_emirate_status_sort');
            $table->dropColumn('emirate_id');
        });
    }
};
