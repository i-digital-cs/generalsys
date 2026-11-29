<?php

namespace App\Services\GeneralHouse\Import\Importers;

use App\Models\GeneralHouse\GhGeoArea;
use App\Models\GeneralHouse\GhZone;
use App\Services\GeneralHouse\Customers\GhGeoAreaService;
use App\Services\GeneralHouse\Customers\GhZoneService;
use App\Services\GeneralHouse\Import\GhImportRowException;
use App\Support\GeneralHouse\GhMinOrderPolicy;
use Illuminate\Validation\ValidationException;

class ZoneImporter extends AbstractGhImporter
{
    public function __construct(
        private readonly GhZoneService $zones,
        private readonly GhGeoAreaService $geoAreas,
    ) {}

    public function entityKey(): string
    {
        return 'zones';
    }

    public function modelClass(): string
    {
        return GhZone::class;
    }

    public function templateFilename(): string
    {
        return 'general-house-zones-example.xlsx';
    }

    public function headers(): array
    {
        return ['geo_path_en', 'name_ar', 'name_en', 'min_order_amount', 'min_order_policy', 'status', 'sort_order'];
    }

    public function requiredHeaders(): array
    {
        return ['geo_path_en'];
    }

    public function exampleRows(): array
    {
        return [
            ['UAE/Dubai/dubai', '', '', '50', 'VALIDATION_ONLY', 'ACTIVE', '1'],
            ['UAE/Dubai/Barcha', '', '', '30', 'VALIDATION_ONLY', 'ACTIVE', '2'],
            ['UAE/Sharjah/Al Majaz', 'المجاز', 'Al Majaz', '60', 'VALIDATION_ONLY', 'ACTIVE', '3'],
            ['UAE/Abu Dhabi/Khalifa City', 'مدينة خليفة', 'Khalifa City', '40', 'VALIDATION_ONLY', 'ACTIVE', '4'],
            ['UAE/Ajman/Al Nuaimiya', 'النعيمية', 'Al Nuaimiya', '35', 'VALIDATION_ONLY', 'INACTIVE', '5'],
        ];
    }

    public function instructionLines(): array
    {
        return [
            __('gh.import.sheet.zones_intro'),
            __('gh.import.sheet.required', ['columns' => 'geo_path_en']),
            __('gh.import.sheet.duplicates', ['key' => 'geo_path_en']),
            __('gh.import.sheet.zone_geo_path'),
            __('gh.import.sheet.zone_policy', ['default' => GhMinOrderPolicy::DEFAULT]),
            __('gh.import.sheet.status_values'),
            __('gh.import.sheet.max_rows', ['max' => 500]),
            __('gh.import.sheet.zones_legacy_incompatible'),
        ];
    }

    public function referenceRows(): array
    {
        $rows = [['geo_path_en', 'min_order_policy', 'status']];
        $paths = [];
        foreach (GhGeoArea::query()->orderBy('id')->limit(30)->get() as $node) {
            $paths[] = $this->geoAreas->breadcrumb($node, 'en');
        }
        $policies = GhMinOrderPolicy::ALL;
        $statuses = ['ACTIVE', 'INACTIVE'];
        $count = max(count($paths), count($policies), count($statuses));
        for ($i = 0; $i < $count; $i++) {
            $rows[] = [
                isset($paths[$i]) ? str_replace(' › ', '/', $paths[$i]) : '',
                $policies[$i] ?? '',
                $statuses[$i] ?? '',
            ];
        }

        return $rows;
    }

    protected function parseRow(array $data, array $context): array
    {
        $path = $this->text($data, 'geo_path_en', 500, true);
        try {
            $geo = $this->geoAreas->resolveByPathEn($path);
        } catch (ValidationException $e) {
            throw new GhImportRowException(collect($e->errors())->flatten()->first() ?? __('gh.import.errors.geo_path_invalid'));
        }

        return [
            'geo_area_id' => (int) $geo->id,
            'name_ar' => $this->text($data, 'name_ar', 120) ?? $geo->name_ar,
            'name_en' => $this->text($data, 'name_en', 120) ?? $geo->name_en,
            'min_order_amount' => $this->money($data, 'min_order_amount', false) ?? '0.00',
            'min_order_policy' => $this->enum($data, 'min_order_policy', GhMinOrderPolicy::ALL, GhMinOrderPolicy::DEFAULT),
            'status' => $this->status($data),
            'sort_order' => $this->sortOrder($data),
        ];
    }

    protected function duplicateKey(array $payload): string
    {
        return 'geo:'.(int) $payload['geo_area_id'];
    }

    protected function existsInDatabase(array $payload): bool
    {
        return GhZone::query()->where('geo_area_id', (int) $payload['geo_area_id'])->exists();
    }

    protected function persist(array $payload, array $context, int $row, array &$imageErrors): void
    {
        $this->zones->create($payload);
    }
}
