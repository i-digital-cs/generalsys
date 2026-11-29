<?php

namespace App\Http\Requests\GeneralHouse;

use App\Support\GeneralHouse\GhCatalogAccess;
use App\Support\GeneralHouse\GhCatalogStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGhCustomerOfferingPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return GhCatalogAccess::mayManage($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'offering_id' => ['required', 'integer', 'exists:gh_product_offerings,id'],
            'unit_price' => ['required', 'numeric', 'min:0', 'decimal:0,2', 'max:999999999.99'],
            'currency' => ['nullable', 'string', 'size:3'],
            'status' => ['nullable', Rule::in(GhCatalogStatus::ALL)],
        ];
    }
}
