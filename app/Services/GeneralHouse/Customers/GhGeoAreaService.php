<?php

namespace App\Services\GeneralHouse\Customers;

use App\Models\GeneralHouse\GhEmirate;
use App\Models\GeneralHouse\GhGeoArea;
use App\Support\GeneralHouse\GhCatalogStatus;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class GhGeoAreaService
{
    /**
     * @param  array{parent_id?: int|null, name_ar: string, name_en: string, type: string, status?: string, sort_order?: int}  $data
     */
    public function create(array $data): GhGeoArea
    {
        return DB::transaction(function () use ($data) {
            $parentId = $this->normalizeParentId($data['parent_id'] ?? null);
            $this->assertParentExists($parentId);
            $this->assertUniqueSiblingNames($parentId, (string) $data['name_ar'], (string) $data['name_en']);
            $typeRaw = trim((string) ($data['type'] ?? ''));
            if ($typeRaw === '') {
                $parent = $parentId !== null ? GhGeoArea::query()->find($parentId) : null;
                $typeRaw = $this->defaultTypeForChildOf($parent);
            }
            $type = $this->normalizeType($typeRaw);

            return GhGeoArea::query()->create([
                'parent_id' => $parentId,
                'parent_scope' => $parentId ?? 0,
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'],
                'type' => $type,
                'status' => $data['status'] ?? GhCatalogStatus::ACTIVE,
                'sort_order' => (int) ($data['sort_order'] ?? 0),
            ]);
        });
    }

    /**
     * @param  array{parent_id?: int|null, name_ar: string, name_en: string, type: string, status?: string, sort_order?: int}  $data
     */
    public function update(GhGeoArea $area, array $data): GhGeoArea
    {
        return DB::transaction(function () use ($area, $data) {
            $parentId = array_key_exists('parent_id', $data)
                ? $this->normalizeParentId($data['parent_id'])
                : $area->parent_id;

            if ($parentId !== $area->parent_id) {
                $this->assertSafeReparent($area, $parentId);
            } else {
                $this->assertParentExists($parentId);
            }

            $this->assertUniqueSiblingNames($parentId, (string) $data['name_ar'], (string) $data['name_en'], $area->id);

            $area->update([
                'parent_id' => $parentId,
                'parent_scope' => $parentId ?? 0,
                'name_ar' => $data['name_ar'],
                'name_en' => $data['name_en'],
                'type' => $this->normalizeType((string) ($data['type'] ?? $area->type)),
                'status' => $data['status'] ?? $area->status,
                'sort_order' => (int) ($data['sort_order'] ?? $area->sort_order),
            ]);

            return $area->refresh();
        });
    }

    public function delete(GhGeoArea $area): void
    {
        if ($area->children()->exists()) {
            throw ValidationException::withMessages([
                'geo_area' => [__('gh.errors.geo_has_children')],
            ]);
        }

        if ($area->zones()->exists()) {
            throw ValidationException::withMessages([
                'geo_area' => [__('gh.errors.geo_has_zones')],
            ]);
        }

        $area->delete();
    }

    /** @return Collection<int, GhGeoArea> */
    public function roots(): Collection
    {
        return GhGeoArea::query()
            ->withCount(['children', 'zones'])
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->get();
    }

    /** @return Collection<int, GhGeoArea> */
    public function childrenOf(?int $parentId): Collection
    {
        $q = GhGeoArea::query()
            ->withCount(['children', 'zones'])
            ->with(['zones' => fn ($q) => $q->select('id', 'geo_area_id', 'name_ar', 'name_en', 'min_order_amount', 'status')])
            ->orderBy('sort_order')
            ->orderBy('name_en');
        if ($parentId === null) {
            $q->whereNull('parent_id');
        } else {
            $q->where('parent_id', $parentId);
        }

        return $q->get();
    }

    /**
     * Manager-facing hierarchy level key (never expose raw DB type strings in UI).
     * Depth 0 = country, 1 = region/emirate/governorate, 2 = city, 3 = district/area, 4+ = subdivision.
     */
    public function levelKeyForDepth(int $depth): string
    {
        return match (true) {
            $depth <= 0 => 'country',
            $depth === 1 => 'region',
            $depth === 2 => 'city',
            $depth === 3 => 'district',
            default => 'subdivision',
        };
    }

    public function depthOf(GhGeoArea $area): int
    {
        return count($this->ancestors($area));
    }

    public function levelKeyOf(GhGeoArea $area): string
    {
        return $this->levelKeyForDepth($this->depthOf($area));
    }

    public function childLevelKey(?GhGeoArea $parent): string
    {
        if ($parent === null) {
            return $this->levelKeyForDepth(0);
        }

        return $this->levelKeyForDepth($this->depthOf($parent) + 1);
    }

    /**
     * Country-aware label key for region-level UI (emirate / governorate / region).
     * Does not change storage types — display only.
     */
    public function regionLabelKey(?GhGeoArea $context): string
    {
        $root = $this->rootCountry($context);
        if ($root === null) {
            return 'region';
        }

        $haystack = mb_strtolower(trim($root->name_en.' '.$root->name_ar));
        if (str_contains($haystack, 'uae')
            || str_contains($haystack, 'emirates')
            || str_contains($haystack, 'الإمارات')
            || str_contains($haystack, 'امارات')) {
            return 'emirate';
        }
        if (str_contains($haystack, 'egypt')
            || str_contains($haystack, 'مصر')) {
            return 'governorate';
        }

        return 'region';
    }

    public function rootCountry(?GhGeoArea $area): ?GhGeoArea
    {
        if ($area === null) {
            return null;
        }

        $ancestors = $this->ancestors($area);
        if ($ancestors === []) {
            return $area->parent_id === null ? $area : null;
        }

        return $ancestors[0];
    }

    /**
     * Display key for list/add headings (may be emirate/governorate instead of region).
     */
    public function displayLevelKey(?GhGeoArea $listParent, string $listLevelKey): string
    {
        if ($listLevelKey !== 'region') {
            return $listLevelKey;
        }

        return $this->regionLabelKey($listParent);
    }

    /** Internal storage type for new nodes — not shown to managers. */
    public function defaultTypeForChildOf(?GhGeoArea $parent): string
    {
        return match ($this->childLevelKey($parent)) {
            'country' => 'country',
            'region' => 'region',
            'city' => 'city',
            'district' => 'area',
            default => 'subdivision',
        };
    }

    /**
     * Search hits scoped under an optional focus node (null = whole tree).
     *
     * @return list<array{id: int, name_ar: string, name_en: string, path_ar: string, path_en: string, parent_id: int|null}>
     */
    public function searchHits(string $query, ?int $withinParentId = null, int $limit = 25): array
    {
        $needle = mb_strtolower(trim($query));
        if ($needle === '') {
            return [];
        }

        $allowedIds = null;
        if ($withinParentId !== null) {
            $allowedIds = $this->descendantIds($withinParentId);
            $allowedIds[] = $withinParentId;
        }

        $candidates = GhGeoArea::query()
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->when($allowedIds !== null, fn ($q) => $q->whereIn('id', $allowedIds))
            ->get();

        $hits = [];
        foreach ($candidates as $node) {
            $hay = mb_strtolower($node->name_en.' '.$node->name_ar);
            if (! str_contains($hay, $needle)) {
                continue;
            }
            $hits[] = [
                'id' => (int) $node->id,
                'name_ar' => (string) $node->name_ar,
                'name_en' => (string) $node->name_en,
                'path_ar' => $this->breadcrumb($node, 'ar'),
                'path_en' => $this->breadcrumb($node, 'en'),
                'parent_id' => $node->parent_id !== null ? (int) $node->parent_id : null,
            ];
            if (count($hits) >= $limit) {
                break;
            }
        }

        return $hits;
    }

    /** @return list<int> */
    public function descendantIds(int $rootId): array
    {
        $ids = [];
        $frontier = [$rootId];
        $guard = 0;
        while ($frontier !== [] && $guard < 5000) {
            $children = GhGeoArea::query()->whereIn('parent_id', $frontier)->pluck('id')->all();
            $frontier = [];
            foreach ($children as $id) {
                $id = (int) $id;
                if (! in_array($id, $ids, true)) {
                    $ids[] = $id;
                    $frontier[] = $id;
                }
            }
            $guard++;
        }

        return $ids;
    }

    /**
     * Flat list for tree UI with depth + path labels.
     *
     * @return list<array{id: int, parent_id: int|null, name_ar: string, name_en: string, type: string, status: string, sort_order: int, depth: int, path_en: string, path_ar: string, children_count: int, zones_count: int, serviceable: bool}>
     */
    public function treeRows(?string $search = null): array
    {
        $all = GhGeoArea::query()
            ->withCount(['children', 'zones'])
            ->with(['zones' => fn ($q) => $q->select('id', 'geo_area_id', 'status')])
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->get()
            ->keyBy('id');

        $childrenMap = [];
        foreach ($all as $node) {
            $key = $node->parent_id === null ? 0 : (int) $node->parent_id;
            $childrenMap[$key][] = $node;
        }

        $rows = [];
        $walk = function (int $parentKey, int $depth, string $pathEn, string $pathAr) use (&$walk, &$rows, $childrenMap, $search): void {
            foreach ($childrenMap[$parentKey] ?? [] as $node) {
                $labelEn = $pathEn === '' ? $node->name_en : $pathEn.' › '.$node->name_en;
                $labelAr = $pathAr === '' ? $node->name_ar : $pathAr.' › '.$node->name_ar;
                $hay = mb_strtolower($node->name_en.' '.$node->name_ar.' '.$labelEn.' '.$labelAr);
                $match = $search === null || $search === '' || str_contains($hay, mb_strtolower($search));

                $childKey = (int) $node->id;
                $hasMatchingDescendant = false;
                if ($search !== null && $search !== '' && ! $match) {
                    $hasMatchingDescendant = $this->subtreeMatches($childKey, $childrenMap, mb_strtolower($search));
                }

                if ($match || $hasMatchingDescendant) {
                    $rows[] = [
                        'id' => (int) $node->id,
                        'parent_id' => $node->parent_id !== null ? (int) $node->parent_id : null,
                        'name_ar' => (string) $node->name_ar,
                        'name_en' => (string) $node->name_en,
                        'type' => (string) $node->type,
                        'status' => (string) $node->status,
                        'sort_order' => (int) $node->sort_order,
                        'depth' => $depth,
                        'path_en' => $labelEn,
                        'path_ar' => $labelAr,
                        'children_count' => (int) $node->children_count,
                        'zones_count' => (int) $node->zones_count,
                        'serviceable' => $node->zones->contains(fn ($z) => $z->status === GhCatalogStatus::ACTIVE),
                    ];
                }

                $walk($childKey, $depth + 1, $labelEn, $labelAr);
            }
        };
        $walk(0, 0, '', '');

        return $rows;
    }

    /** @return list<GhGeoArea> ancestors root→parent */
    public function ancestors(GhGeoArea $area): array
    {
        $chain = [];
        $current = $area->parent;
        $guard = 0;
        while ($current !== null && $guard < 100) {
            array_unshift($chain, $current);
            $current = $current->parent;
            $guard++;
        }

        return $chain;
    }

    public function breadcrumb(GhGeoArea $area, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $parts = [];
        foreach ($this->ancestors($area) as $ancestor) {
            $parts[] = $locale === 'ar' ? $ancestor->name_ar : $ancestor->name_en;
        }
        $parts[] = $locale === 'ar' ? $area->name_ar : $area->name_en;

        return implode(' › ', $parts);
    }

    /**
     * Resolve a leaf geo node from an English path: "UAE/Dubai/Barcha" (slash or ›).
     *
     * @throws ValidationException
     */
    public function resolveByPathEn(string $path): GhGeoArea
    {
        $segments = preg_split('/\s*[\/›>]\s*/u', trim($path)) ?: [];
        $segments = array_values(array_filter(array_map('trim', $segments), fn ($s) => $s !== ''));
        if ($segments === []) {
            throw ValidationException::withMessages([
                'geo_path_en' => [__('gh.errors.geo_path_invalid')],
            ]);
        }

        $parentId = null;
        $node = null;
        foreach ($segments as $segment) {
            $q = GhGeoArea::query()->whereRaw('LOWER(name_en) = ?', [mb_strtolower($segment)]);
            if ($parentId === null) {
                $q->whereNull('parent_id');
            } else {
                $q->where('parent_id', $parentId);
            }
            $matches = $q->get();
            if ($matches->count() !== 1) {
                throw ValidationException::withMessages([
                    'geo_path_en' => [__('gh.errors.geo_path_ambiguous', ['segment' => $segment])],
                ]);
            }
            $node = $matches->first();
            $parentId = (int) $node->id;
        }

        return $node;
    }

    /**
     * Legacy dual-write: map geo ancestry to gh_emirates.id when an Emirate ancestor exists.
     * Returns null when no matching legacy Emirate exists — never fabricates one.
     */
    public function resolveLegacyEmirateId(GhGeoArea $area): ?int
    {
        $chain = array_merge($this->ancestors($area), [$area]);
        for ($i = count($chain) - 1; $i >= 0; $i--) {
            $node = $chain[$i];
            $emirateId = GhEmirate::query()
                ->whereRaw('LOWER(name_en) = ?', [mb_strtolower((string) $node->name_en)])
                ->value('id');
            if ($emirateId !== null) {
                return (int) $emirateId;
            }
        }

        return null;
    }

    public function assertNotAncestorOf(GhGeoArea $node, int $candidateParentId): void
    {
        if ($candidateParentId === $node->id) {
            throw ValidationException::withMessages([
                'parent_id' => [__('gh.errors.geo_cycle')],
            ]);
        }

        $current = GhGeoArea::query()->find($candidateParentId);
        $guard = 0;
        while ($current !== null && $guard < 100) {
            if ((int) $current->id === (int) $node->id) {
                throw ValidationException::withMessages([
                    'parent_id' => [__('gh.errors.geo_cycle')],
                ]);
            }
            $current = $current->parent_id
                ? GhGeoArea::query()->find($current->parent_id)
                : null;
            $guard++;
        }
    }

    /**
     * @param  array<int, list<GhGeoArea>>  $childrenMap
     */
    private function subtreeMatches(int $parentKey, array $childrenMap, string $needle): bool
    {
        foreach ($childrenMap[$parentKey] ?? [] as $node) {
            $hay = mb_strtolower($node->name_en.' '.$node->name_ar);
            if (str_contains($hay, $needle)) {
                return true;
            }
            if ($this->subtreeMatches((int) $node->id, $childrenMap, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function assertSafeReparent(GhGeoArea $area, ?int $newParentId): void
    {
        $this->assertParentExists($newParentId);
        if ($newParentId !== null) {
            $this->assertNotAncestorOf($area, $newParentId);
        }
    }

    private function assertParentExists(?int $parentId): void
    {
        if ($parentId === null) {
            return;
        }
        if (! GhGeoArea::query()->whereKey($parentId)->exists()) {
            throw ValidationException::withMessages([
                'parent_id' => [__('gh.errors.geo_parent_missing')],
            ]);
        }
    }

    private function assertUniqueSiblingNames(?int $parentId, string $nameAr, string $nameEn, ?int $ignoreId = null): void
    {
        $scope = $parentId ?? 0;
        $enQ = GhGeoArea::query()
            ->where('parent_scope', $scope)
            ->whereRaw('LOWER(name_en) = ?', [mb_strtolower($nameEn)]);
        $arQ = GhGeoArea::query()
            ->where('parent_scope', $scope)
            ->where('name_ar', $nameAr);

        if ($ignoreId !== null) {
            $enQ->where('id', '!=', $ignoreId);
            $arQ->where('id', '!=', $ignoreId);
        }

        if ($enQ->exists()) {
            throw ValidationException::withMessages([
                'name_en' => [__('gh.errors.geo_name_duplicate')],
            ]);
        }
        if ($arQ->exists()) {
            throw ValidationException::withMessages([
                'name_ar' => [__('gh.errors.geo_name_duplicate')],
            ]);
        }
    }

    private function normalizeParentId(mixed $raw): ?int
    {
        if ($raw === null || $raw === '' || $raw === 0 || $raw === '0') {
            return null;
        }

        return (int) $raw;
    }

    private function normalizeType(string $type): string
    {
        $type = trim($type);
        if ($type === '' || mb_strlen($type) > 60) {
            throw ValidationException::withMessages([
                'type' => [__('gh.errors.geo_type_invalid')],
            ]);
        }

        return $type;
    }
}
