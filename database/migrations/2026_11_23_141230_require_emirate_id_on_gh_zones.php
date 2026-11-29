<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * After TEST legacy zones are mapped (or empty zones table), require emirate_id
 * and unique area names within each Emirate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gh_zones') || ! Schema::hasColumn('gh_zones', 'emirate_id')) {
            return;
        }

        $unmapped = (int) DB::table('gh_zones')->whereNull('emirate_id')->count();
        if ($unmapped > 0) {
            throw new RuntimeException(
                "Cannot require gh_zones.emirate_id: {$unmapped} zone(s) still unmapped."
            );
        }

        $driver = Schema::getConnection()->getDriverName();

        Schema::table('gh_zones', function (Blueprint $table) {
            $table->dropForeign(['emirate_id']);
        });

        if ($driver === 'sqlite') {
            // SQLite test harness: recreate column non-null via table rebuild is heavy;
            // application validation requires emirate_id. Re-add FK only.
            Schema::table('gh_zones', function (Blueprint $table) {
                $table->foreign('emirate_id')->references('id')->on('gh_emirates')->restrictOnDelete();
            });
        } else {
            DB::statement('ALTER TABLE gh_zones MODIFY emirate_id BIGINT UNSIGNED NOT NULL');
            Schema::table('gh_zones', function (Blueprint $table) {
                $table->foreign('emirate_id')->references('id')->on('gh_emirates')->restrictOnDelete();
            });
        }

        Schema::table('gh_zones', function (Blueprint $table) {
            $table->unique(['emirate_id', 'name_en'], 'uq_gh_zone_emirate_name_en');
            $table->unique(['emirate_id', 'name_ar'], 'uq_gh_zone_emirate_name_ar');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('gh_zones') || ! Schema::hasColumn('gh_zones', 'emirate_id')) {
            return;
        }

        Schema::table('gh_zones', function (Blueprint $table) {
            $table->dropUnique('uq_gh_zone_emirate_name_en');
            $table->dropUnique('uq_gh_zone_emirate_name_ar');
            $table->dropForeign(['emirate_id']);
        });

        $driver = Schema::getConnection()->getDriverName();
        if ($driver !== 'sqlite') {
            DB::statement('ALTER TABLE gh_zones MODIFY emirate_id BIGINT UNSIGNED NULL');
        }

        Schema::table('gh_zones', function (Blueprint $table) {
            $table->foreign('emirate_id')->references('id')->on('gh_emirates')->restrictOnDelete();
        });
    }
};
