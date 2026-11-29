<?php

namespace App\Http\Requests\GeneralHouse;

use App\Support\GeneralHouse\GhCatalogAccess;
use Illuminate\Foundation\Http\FormRequest;

class ResolveGhMapsLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return GhCatalogAccess::mayOperate($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'maps_url' => ['required', 'string', 'max:2000'],
        ];
    }
}
