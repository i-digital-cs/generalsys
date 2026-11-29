<?php

namespace App\Http\Requests\GeneralHouse;

use App\Support\GeneralHouse\GhCatalogAccess;
use App\Support\GeneralHouse\GhCatalogStatus;
use App\Support\GeneralHouse\GhCustomerType;
use App\Support\GeneralHouse\ValidatesGhCoordinates;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGhCustomerRequest extends FormRequest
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
            'type' => ['required', Rule::in(GhCustomerType::ALL)],
            'name_ar' => ['required', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'billing_name' => ['nullable', 'string', 'max:190'],
            'billing_address' => ['nullable', 'string', 'max:500'],
            'tax_registration_number' => ['nullable', 'string', 'max:80'],
            'status' => ['required', Rule::in(GhCatalogStatus::ALL)],
            'notes' => ['nullable', 'string', 'max:5000'],
            'allow_duplicate_phone' => ['sometimes', 'boolean'],
            // Primary address on create (existing gh_customer_addresses columns — no migration).
            'zone_id' => ['required', 'integer', 'exists:gh_zones,id'],
            'full_address' => ['required', 'string', 'max:500'],
        ], $this->coordinateRules());
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('allow_duplicate_phone')) {
            $this->merge([
                'allow_duplicate_phone' => $this->boolean('allow_duplicate_phone'),
            ]);
        }
        $this->nullifyBlankCoordinateInputs();
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name_ar.required' => __('gh.errors.customer_name_required'),
            'phone.required' => __('gh.errors.customer_phone_required'),
            'zone_id.required' => __('gh.errors.customer_zone_required'),
            'full_address.required' => __('gh.errors.customer_full_address_required'),
        ];
    }
}
