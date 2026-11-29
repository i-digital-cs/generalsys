<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seed the seven UAE Emirates (idempotent by name_en) and map verified TEST legacy zones
 * to Dubai. Zone IDs are verified by EN/AR labels before update — never applied blindly.
 */
return new class extends Migration
{
    /** @var list<array{name_en: string, name_ar: string, sort_order: int}> */
    private array $emirates = [
        ['name_en' => 'Abu Dhabi', 'name_ar' => 'أبوظبي', 'sort_order' => 1],
        ['name_en' => 'Dubai', 'name_ar' => 'دبي', 'sort_order' => 2],
        ['name_en' => 'Sharjah', 'name_ar' => 'الشارقة', 'sort_order' => 3],
        ['name_en' => 'Ajman', 'name_ar' => 'عجمان', 'sort_order' => 4],
        ['name_en' => 'Umm Al Quwain', 'name_ar' => 'أم القيوين', 'sort_order' => 5],
        ['name_en' => 'Ras Al Khaimah', 'name_ar' => 'رأس الخيمة', 'sort_order' => 6],
        ['name_en' => 'Fujairah', 'name_ar' => 'الفجيرة', 'sort_order' => 7],
    ];

    /** @var list<array{zone_id: int, name_en: string, name_ar: string}> */
    private array $testZoneMaps = [
        ['zone_id' => 1, 'name_en' => 'dubai', 'name_ar' => 'دبي'],
        ['zone_id' => 2, 'name_en' => 'Barcha', 'name_ar' => 'البرشا'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('gh_emirates') || ! Schema::hasTable('gh_zones')) {
            return;
        }

        $now = now();
        foreach ($this->emirates as $row) {
            $exists = DB::table('gh_emirates')->where('name_en', $row['name_en'])->exists();
            if ($exists) {
                continue;
            }
            DB::table('gh_emirates')->insert([
                'name_ar' => $row['name_ar'],
                'name_en' => $row['name_en'],
                'status' => 'ACTIVE',
                'sort_order' => $row['sort_order'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $dubaiId = DB::table('gh_emirates')->where('name_en', 'Dubai')->value('id');
        if ($dubaiId === null) {
            return;
        }

        foreach ($this->testZoneMaps as $map) {
            $zone = DB::table('gh_zones')->where('id', $map['zone_id'])->first();
            if ($zone === null) {
                continue; // scratch / PHPUnit DB without TEST inventory
            }
            if ((string) $zone->name_en !== $map['name_en'] || (string) $zone->name_ar !== $map['name_ar']) {
                throw new RuntimeException(sprintf(
                    'TEST zone mapping identity mismatch for id=%d: expected [%s / %s], found [%s / %s]',
                    $map['zone_id'],
                    $map['name_en'],
                    $map['name_ar'],
                    (string) $zone->name_en,
                    (string) $zone->name_ar
                ));
            }
            if ($zone->emirate_id !== null && (int) $zone->emirate_id === (int) $dubaiId) {
                continue;
            }
            DB::table('gh_zones')->where('id', $map['zone_id'])->update([
                'emirate_id' => (int) $dubaiId,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('gh_zones') || ! Schema::hasTable('gh_emirates')) {
            return;
        }

        foreach ($this->testZoneMaps as $map) {
            $zone = DB::table('gh_zones')->where('id', $map['zone_id'])->first();
            if ($zone === null) {
                continue;
            }
            if ((string) $zone->name_en === $map['name_en'] && (string) $zone->name_ar === $map['name_ar']) {
                DB::table('gh_zones')->where('id', $map['zone_id'])->update(['emirate_id' => null]);
            }
        }

        // Keep Emirates rows on down — removing them is destructive if areas exist.
    }
};
