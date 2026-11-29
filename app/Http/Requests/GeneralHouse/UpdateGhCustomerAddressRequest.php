<?php

namespace App\Http\Requests\GeneralHouse;

use App\Support\GeneralHouse\GhCatalogAccess;
use App\Support\GeneralHouse\ValidatesGhCoordinates;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGhCustomerAddressRequest extends FormRequest
{
    use ValidatesGhCoordinates;

    public function authorize(): bool
    {
        return GhCatalogAccess::mayOperate($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge([
            'zone_id' => ['required', 'integer', 'exists:gh_zones,id'],
            'label' => ['required', 'string', 'max:80'],
            'full_address' => ['required', 'string', 'max:500'],
            'is_default' => ['nullable', 'boolean'],
        ], $this->coordinateRules());
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('is_default')) {
            $this->merge(['is_default' => $this->boolean('is_default')]);
        }
        $this->nullifyBlankCoordinateInputs();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'full_address.required' => __('gh.errors.customer_full_address_required'),
            'zone_id.required' => __('gh.errors.customer_zone_required'),
        ];
    }
}
