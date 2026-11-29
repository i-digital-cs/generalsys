<?php

namespace App\Http\Requests\GeneralHouse;

use App\Models\User;
use App\Support\GeneralHouse\GhOrderAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReorderGhDriverListRequest extends FormRequest
{
    public function authorize(): bool
    {
        // GH-03: managers define sequence; drivers cannot call reorder endpoints.
        return GhOrderAccess::mayReorderDriverLists($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'driver_user_id' => [
                'required',
                'integer',
                'min:1',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', User::ROLE_DRIVER)),
            ],
            'order_ids' => ['required', 'array', 'min:1', 'max:50'],
            'order_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
            'previous_order_ids' => ['nullable', 'array', 'max:50'],
            'previous_order_ids.*' => ['integer', 'distinct', 'min:1'],
        ];
    }
}
