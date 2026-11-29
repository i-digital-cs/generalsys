<?php

namespace App\Http\Controllers\GeneralHouse;

use App\Http\Controllers\Controller;
use App\Http\Requests\GeneralHouse\StoreGhGeoAreaRequest;
use App\Http\Requests\GeneralHouse\StoreGhZoneRequest;
use App\Http\Requests\GeneralHouse\UpdateGhGeoAreaRequest;
use App\Http\Requests\GeneralHouse\UpdateGhZoneRequest;
use App\Models\GeneralHouse\GhGeoArea;
use App\Models\GeneralHouse\GhZone;
use App\Services\GeneralHouse\Customers\GhGeoAreaService;
use App\Services\GeneralHouse\Customers\GhZoneService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ZoneController extends Controller
{
    public function __construct(
        private readonly GhZoneService $zones,
        private readonly GhGeoAreaService $geoAreas,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', GhZone::class);

        $search = trim((string) $request->query('q', ''));
        $selectedId = (int) $request->query('geo_area_id', 0);
        $focus = $selectedId > 0
            ? GhGeoArea::query()->with(['parent', 'zones'])->withCount('children')->find($selectedId)
            : null;

        $listParentId = $focus?->id;
        $children = $this->geoAreas->childrenOf($listParentId);

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $children = $children->filter(function (GhGeoArea $node) use ($needle) {
                return str_contains(mb_strtolower($node->name_en.' '.$node->name_ar), $needle);
            })->values();
        }

        $searchHits = $search !== ''
            ? $this->geoAreas->searchHits($search, $focus?->id)
            : [];

        $focusDepth = $focus ? $this->geoAreas->depthOf($focus) : -1;
        $listLevelKey = $this->geoAreas->childLevelKey($focus);
        $displayLevelKey = $this->geoAreas->displayLevelKey($focus, $listLevelKey);
        $addChildLevelKey = $displayLevelKey;
        $focusLevelKey = $focus ? $this->geoAreas->levelKeyOf($focus) : null;
        $focusDisplayLevelKey = $focusLevelKey === 'region'
            ? $this->geoAreas->regionLabelKey($focus->parent ?? $focus)
            : $focusLevelKey;

        $crumbs = [];
        if ($focus) {
            foreach ($this->geoAreas->ancestors($focus) as $ancestor) {
                $crumbs[] = [
                    'id' => (int) $ancestor->id,
                    'label' => $ancestor->localizedName(),
                ];
            }
            $crumbs[] = [
                'id' => (int) $focus->id,
                'label' => $focus->localizedName(),
            ];
        }

        $selectedZone = $focus?->zones->first();

        return view('gh.zones.index', [
            'focus' => $focus,
            'children' => $children,
            'crumbs' => $crumbs,
            'searchHits' => $searchHits,
            'listLevelKey' => $listLevelKey,
            'displayLevelKey' => $displayLevelKey,
            'addChildLevelKey' => $addChildLevelKey,
            'focusLevelKey' => $focusLevelKey,
            'focusDisplayLevelKey' => $focusDisplayLevelKey,
            'focusDepth' => $focusDepth,
            'selectedZone' => $selectedZone,
            'breadcrumb' => $focus ? $this->geoAreas->breadcrumb($focus) : null,
            'parentLabel' => $focus?->parent?->localizedName(),
            'backUrl' => $focus
                ? route('gh.zones.index', array_filter([
                    'geo_area_id' => $focus->parent_id,
                    'q' => $search !== '' ? $search : null,
                ]))
                : null,
            'filters' => [
                'q' => $search,
                'geo_area_id' => $focus?->id,
            ],
            'legacyService' => $this->isLegacyLinkedService($focus, $selectedZone),
            'presentation' => $focus === null
                ? 'countries'
                : ($listLevelKey === 'region' ? 'regions' : 'places'),
        ]);
    }

    public function storeGeo(StoreGhGeoAreaRequest $request): RedirectResponse
    {
        $this->authorize('create', GhGeoArea::class);
        $geo = $this->geoAreas->create($request->validated());

        return redirect()
            ->route('gh.zones.index', ['geo_area_id' => $geo->parent_id ?? $geo->id])
            ->with('success', __('gh.flash.geo_created'));
    }

    public function updateGeo(UpdateGhGeoAreaRequest $request, GhGeoArea $geoArea): RedirectResponse
    {
        $this->authorize('update', $geoArea);
        $geo = $this->geoAreas->update($geoArea, $request->validated());

        return redirect()
            ->route('gh.zones.index', ['geo_area_id' => $geo->id])
            ->with('success', __('gh.flash.geo_updated'));
    }

    public function destroyGeo(GhGeoArea $geoArea): RedirectResponse
    {
        $this->authorize('delete', $geoArea);
        $parentId = $geoArea->parent_id;
        $this->geoAreas->delete($geoArea);

        return redirect()
            ->route('gh.zones.index', array_filter(['geo_area_id' => $parentId]))
            ->with('success', __('gh.flash.geo_deleted'));
    }

    public function store(StoreGhZoneRequest $request): RedirectResponse
    {
        $this->authorize('create', GhZone::class);
        $zone = $this->zones->create($request->validated());

        return redirect()
            ->route('gh.zones.index', ['geo_area_id' => $zone->geo_area_id])
            ->with('success', __('gh.flash.zone_created'));
    }

    public function update(UpdateGhZoneRequest $request, GhZone $zone): RedirectResponse
    {
        $this->authorize('update', $zone);
        $zone = $this->zones->update($zone, $request->validated());

        return redirect()
            ->route('gh.zones.index', ['geo_area_id' => $zone->geo_area_id])
            ->with('success', __('gh.flash.zone_updated'));
    }

    public function destroy(GhZone $zone): RedirectResponse
    {
        $this->authorize('delete', $zone);
        $geoId = $zone->geo_area_id;
        $this->zones->delete($zone);

        return redirect()
            ->route('gh.zones.index', array_filter(['geo_area_id' => $geoId]))
            ->with('success', __('gh.flash.zone_deleted'));
    }

    private function isLegacyLinkedService(?GhGeoArea $focus, ?GhZone $zone): bool
    {
        if ($focus === null || $zone === null) {
            return false;
        }

        $geoEn = mb_strtolower(trim((string) $focus->name_en));
        $zoneEn = mb_strtolower(trim((string) $zone->name_en));

        return $geoEn !== '' && $zoneEn !== '' && $geoEn !== $zoneEn;
    }
}
