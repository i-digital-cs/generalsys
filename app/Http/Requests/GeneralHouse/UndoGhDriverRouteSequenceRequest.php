<?php

namespace App\Http\Requests\GeneralHouse;

use App\Support\GeneralHouse\GhOrderAccess;
use Illuminate\Foundation\Http\FormRequest;

class UndoGhDriverRouteSequenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return GhOrderAccess::mayReorderDriverLists($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'expected_revision' => ['required', 'integer', 'min:0'],
            // Optional legacy fields ignored by V2 undo.
            'driver_user_id' => ['sometimes', 'integer', 'min:1'],
            'list_type' => ['sometimes', 'string'],
        ];
    }
}
