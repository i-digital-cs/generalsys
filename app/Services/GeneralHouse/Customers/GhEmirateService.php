<?php

namespace App\Services\GeneralHouse\Customers;

use App\Models\GeneralHouse\GhEmirate;
use App\Support\GeneralHouse\GhCatalogStatus;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class GhEmirateService
{
    /** @return Collection<int, GhEmirate> */
    public function allOrdered(): Collection
    {
        return GhEmirate::query()
            ->withCount('zones')
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->get();
    }

    /** @return Collection<int, GhEmirate> */
    public function activeOrdered(): Collection
    {
        return GhEmirate::query()
            ->where('status', GhCatalogStatus::ACTIVE)
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->get();
    }

    /**
     * @param  array{name_ar: string, name_en: string, status?: string, sort_order?: int}  $data
     */
    public function create(array $data): GhEmirate
    {
        $this->assertUniqueNames((string) $data['name_ar'], (string) $data['name_en']);

        return GhEmirate::query()->create([
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'status' => $data['status'] ?? GhCatalogStatus::ACTIVE,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);
    }

    /**
     * @param  array{name_ar: string, name_en: string, status?: string, sort_order?: int}  $data
     */
    public function update(GhEmirate $emirate, array $data): GhEmirate
    {
        $this->assertUniqueNames((string) $data['name_ar'], (string) $data['name_en'], $emirate->id);

        $emirate->update([
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'],
            'status' => $data['status'] ?? $emirate->status,
            'sort_order' => (int) ($data['sort_order'] ?? $emirate->sort_order),
        ]);

        return $emirate->refresh();
    }

    public function delete(GhEmirate $emirate): void
    {
        if ($emirate->zones()->exists()) {
            throw ValidationException::withMessages([
                'emirate' => [__('gh.errors.emirate_has_areas')],
            ]);
        }

        $emirate->delete();
    }

    private function assertUniqueNames(string $nameAr, string $nameEn, ?int $ignoreId = null): void
    {
        $enQ = GhEmirate::query()->whereRaw('LOWER(name_en) = ?', [mb_strtolower($nameEn)]);
        $arQ = GhEmirate::query()->where('name_ar', $nameAr);
        if ($ignoreId !== null) {
            $enQ->where('id', '!=', $ignoreId);
            $arQ->where('id', '!=', $ignoreId);
        }
        if ($enQ->exists()) {
            throw ValidationException::withMessages([
                'name_en' => [__('gh.errors.emirate_name_duplicate')],
            ]);
        }
        if ($arQ->exists()) {
            throw ValidationException::withMessages([
                'name_ar' => [__('gh.errors.emirate_name_duplicate')],
            ]);
        }
    }
}
