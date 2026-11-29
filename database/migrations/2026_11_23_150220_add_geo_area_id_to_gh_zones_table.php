<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A3: nullable geo_area_id on zones + backfill from converted geo leaves.
 * Keeps emirate_id and gh_emirates intact. Does NOT make geo_area_id NOT NULL.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gh_zones') || ! Schema::hasTable('gh_geo_areas')) {
            return;
        }

        if (! Schema::hasColumn('gh_zones', 'geo_area_id')) {
            Schema::table('gh_zones', function (Blueprint $table) {
                $table->foreignId('geo_area_id')
                    ->nullable()
                    ->after('emirate_id')
                    ->constrained('gh_geo_areas')
                    ->restrictOnDelete();
                $table->index(['geo_area_id', 'status'], 'idx_gh_zone_geo_status');
            });
        }

        if (! Schema::hasTable('gh_emirates') || ! Schema::hasColumn('gh_zones', 'emirate_id')) {
            return;
        }

        $uaeId = DB::table('gh_geo_areas')
            ->whereNull('parent_id')
            ->where('name_en', 'UAE')
            ->value('id');

        if ($uaeId === null) {
            throw new RuntimeException('Cannot backfill gh_zones.geo_area_id: UAE geo node missing.');
        }

        $emirates = DB::table('gh_emirates')->get()->keyBy('id');
        $unmapped = [];

        foreach (DB::table('gh_zones')->orderBy('id')->get() as $zone) {
            if ($zone->geo_area_id !== null) {
                continue;
            }

            $emirate = $emirates->get($zone->emirate_id);
            if ($emirate === null) {
                $unmapped[] = (int) $zone->id;

                continue;
            }

            $emirateGeoId = DB::table('gh_geo_areas')
                ->where('parent_id', $uaeId)
                ->whereRaw('LOWER(name_en) = ?', [mb_strtolower((string) $emirate->name_en)])
                ->value('id');

            if ($emirateGeoId === null) {
                $unmapped[] = (int) $zone->id;

                continue;
            }

            $leafId = DB::table('gh_geo_areas')
                ->where('parent_id', $emirateGeoId)
                ->where('name_en', (string) $zone->name_en)
                ->where('name_ar', (string) $zone->name_ar)
                ->value('id');

            if ($leafId === null) {
                $unmapped[] = (int) $zone->id;

                continue;
            }

            DB::table('gh_zones')->where('id', $zone->id)->update([
                'geo_area_id' => (int) $leafId,
                'updated_at' => now(),
            ]);
        }

        if ($unmapped !== []) {
            throw new RuntimeException(
                'Cannot complete geo_area_id backfill; unmapped zone id(s): '.implode(', ', $unmapped)
            );
        }

        $stillNull = (int) DB::table('gh_zones')->whereNull('geo_area_id')->count();
        if ($stillNull > 0) {
            throw new RuntimeException("geo_area_id backfill left {$stillNull} zone(s) unmapped.");
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('gh_zones') || ! Schema::hasColumn('gh_zones', 'geo_area_id')) {
            return;
        }

        Schema::table('gh_zones', function (Blueprint $table) {
            $table->dropForeign(['geo_area_id']);
            $table->dropIndex('idx_gh_zone_geo_status');
            $table->dropColumn('geo_area_id');
        });
    }
};
