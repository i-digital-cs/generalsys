<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotent TEST/forward conversion:
 * UAE (country) → seven Emirates (children) → zone-named leaf areas under each Emirate.
 * Does not hardcode geo IDs. Does not mutate gh_zones rows.
 */
return new class extends Migration
{
    private const UAE_EN = 'UAE';

    private const UAE_AR = 'الإمارات';

    public function up(): void
    {
        if (! Schema::hasTable('gh_geo_areas')) {
            return;
        }

        $now = now();
        $uaeId = $this->upsertRootCountry($now);

        if (! Schema::hasTable('gh_emirates')) {
            return;
        }

        $emirateGeoByName = [];
        foreach (DB::table('gh_emirates')->orderBy('sort_order')->orderBy('id')->get() as $emirate) {
            $geoId = $this->upsertChild(
                parentId: $uaeId,
                nameEn: (string) $emirate->name_en,
                nameAr: (string) $emirate->name_ar,
                type: 'emirate',
                status: (string) $emirate->status,
                sortOrder: (int) $emirate->sort_order,
                now: $now,
            );
            $emirateGeoByName[mb_strtolower((string) $emirate->name_en)] = $geoId;
        }

        if (! Schema::hasTable('gh_zones') || ! Schema::hasColumn('gh_zones', 'emirate_id')) {
            return;
        }

        $emirates = DB::table('gh_emirates')->get()->keyBy('id');
        foreach (DB::table('gh_zones')->orderBy('id')->get() as $zone) {
            $emirate = $emirates->get($zone->emirate_id);
            if ($emirate === null) {
                throw new RuntimeException(sprintf(
                    'Cannot convert zone id=%d: emirate_id=%s missing from gh_emirates.',
                    $zone->id,
                    var_export($zone->emirate_id, true)
                ));
            }
            $parentGeoId = $emirateGeoByName[mb_strtolower((string) $emirate->name_en)] ?? null;
            if ($parentGeoId === null) {
                throw new RuntimeException(sprintf(
                    'Cannot convert zone id=%d: geo node missing for Emirate "%s".',
                    $zone->id,
                    $emirate->name_en
                ));
            }

            $this->upsertChild(
                parentId: $parentGeoId,
                nameEn: (string) $zone->name_en,
                nameAr: (string) $zone->name_ar,
                type: 'area',
                status: (string) $zone->status,
                sortOrder: (int) $zone->sort_order,
                now: $now,
            );
        }
    }

    public function down(): void
    {
        // Non-destructive down: leave converted geo rows in place (safe for TEST).
    }

    private function upsertRootCountry(mixed $now): int
    {
        $existing = DB::table('gh_geo_areas')
            ->whereNull('parent_id')
            ->where('parent_scope', 0)
            ->where('name_en', self::UAE_EN)
            ->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        return (int) DB::table('gh_geo_areas')->insertGetId([
            'parent_id' => null,
            'parent_scope' => 0,
            'name_ar' => self::UAE_AR,
            'name_en' => self::UAE_EN,
            'type' => 'country',
            'status' => 'ACTIVE',
            'sort_order' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function upsertChild(
        int $parentId,
        string $nameEn,
        string $nameAr,
        string $type,
        string $status,
        int $sortOrder,
        mixed $now,
    ): int {
        $existing = DB::table('gh_geo_areas')
            ->where('parent_id', $parentId)
            ->where('parent_scope', $parentId)
            ->whereRaw('LOWER(name_en) = ?', [mb_strtolower($nameEn)])
            ->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        return (int) DB::table('gh_geo_areas')->insertGetId([
            'parent_id' => $parentId,
            'parent_scope' => $parentId,
            'name_ar' => $nameAr,
            'name_en' => $nameEn,
            'type' => $type,
            'status' => $status !== '' ? $status : 'ACTIVE',
            'sort_order' => $sortOrder,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
