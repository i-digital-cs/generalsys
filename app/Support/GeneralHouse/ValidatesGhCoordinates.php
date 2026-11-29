<?php

namespace App\Support\GeneralHouse;

trait ValidatesGhCoordinates
{
    /**
     * Both coordinates together or neither. Empty strings normalized to null in prepare.
     *
     * @return array<string, list<string>>
     */
    protected function coordinateRules(string $latKey = 'latitude', string $lngKey = 'longitude'): array
    {
        return [
            $latKey => ['nullable', 'numeric', 'between:-90,90', 'required_with:'.$lngKey],
            $lngKey => ['nullable', 'numeric', 'between:-180,180', 'required_with:'.$latKey],
        ];
    }

    /**
     * @param  list<string>  $keys
     */
    protected function nullifyBlankCoordinateInputs(array $keys = ['latitude', 'longitude']): void
    {
        $merge = [];
        foreach ($keys as $key) {
            if (! $this->exists($key)) {
                continue;
            }
            $raw = $this->input($key);
            if ($raw === '' || $raw === null) {
                $merge[$key] = null;
            }
        }
        if ($merge !== []) {
            $this->merge($merge);
        }
    }
}
