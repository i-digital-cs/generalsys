<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Additive compatibility: allow zones without a legacy Emirate ancestor.
 * Preserves FK, indexes, existing mapped rows. Not A4 (emirates table kept).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gh_zones') || ! Schema::hasColumn('gh_zones', 'emirate_id')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        Schema::table('gh_zones', function (Blueprint $table) {
            $table->dropForeign(['emirate_id']);
        });

        if ($driver === 'sqlite') {
            // SQLite test harness already treats nullable loosely; re-add FK only.
            Schema::table('gh_zones', function (Blueprint $table) {
                $table->foreign('emirate_id')->references('id')->on('gh_emirates')->restrictOnDelete();
            });
        } else {
            DB::statement('ALTER TABLE gh_zones MODIFY emirate_id BIGINT UNSIGNED NULL');
            Schema::table('gh_zones', function (Blueprint $table) {
                $table->foreign('emirate_id')->references('id')->on('gh_emirates')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('gh_zones') || ! Schema::hasColumn('gh_zones', 'emirate_id')) {
            return;
        }

        $nulls = (int) DB::table('gh_zones')->whereNull('emirate_id')->count();
        if ($nulls > 0) {
            throw new RuntimeException(
                "Cannot restore NOT NULL on gh_zones.emirate_id: {$nulls} zone(s) have NULL emirate_id."
            );
        }

        $driver = Schema::getConnection()->getDriverName();

        Schema::table('gh_zones', function (Blueprint $table) {
            $table->dropForeign(['emirate_id']);
        });

        if ($driver !== 'sqlite') {
            DB::statement('ALTER TABLE gh_zones MODIFY emirate_id BIGINT UNSIGNED NOT NULL');
        }

        Schema::table('gh_zones', function (Blueprint $table) {
            $table->foreign('emirate_id')->references('id')->on('gh_emirates')->restrictOnDelete();
        });
    }
};
