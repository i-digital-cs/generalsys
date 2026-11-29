<?php

namespace App\Http\Requests\GeneralHouse;

use App\Support\GeneralHouse\GhCatalogAccess;
use App\Support\GeneralHouse\ValidatesGhCoordinates;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGhCustomerAddressLocationRequest extends FormRequest
{
    use ValidatesGhCoordinates;

    public function authorize(): bool
    {
        return GhCatalogAccess::mayOperate($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->coordinateRules();
    }

    protected function prepareForValidation(): void
    {
        $this->nullifyBlankCoordinateInputs();
    }
}
