<?php

namespace App\Http\Requests\GeneralHouse;

use App\Models\User;
use App\Services\GeneralHouse\Orders\GhDriverWorkspaceService;
use App\Support\GeneralHouse\GhOpsTaskType;
use App\Support\GeneralHouse\GhOrderAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApplyGhDriverRouteSequenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return GhOrderAccess::mayReorderDriverLists($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // GH-09 V2 mixed global payload uses groups.*.tasks
        if ($this->has('groups.0.tasks') || $this->exists('filter_driver_user_id')) {
            return [
                'expected_revision' => ['required', 'integer', 'min:0'],
                'filter_driver_user_id' => [
                    'nullable',
                    'integer',
                    'min:1',
                    Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', User::ROLE_DRIVER)),
                ],
                'groups' => ['required', 'array', 'max:200'],
                'groups.*.group_key' => ['required', 'string', 'max:40', 'regex:/^(z\d+|_unassigned)$/'],
                'groups.*.tasks' => ['required', 'array', 'min:1', 'max:500'],
                'groups.*.tasks.*.order_id' => ['required', 'integer', 'min:1'],
                'groups.*.tasks.*.task_type' => ['required', 'string', Rule::in(GhOpsTaskType::ALL)],
                'arranged_pending_keys' => ['nullable', 'array', 'max:500'],
                'arranged_pending_keys.*' => ['required', 'string', 'max:40'],
            ];
        }

        return [
            'driver_user_id' => [
                'required',
                'integer',
                'min:1',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', User::ROLE_DRIVER)),
            ],
            'list_type' => ['required', 'string', Rule::in([
                GhDriverWorkspaceService::LIST_PICKUP,
                GhDriverWorkspaceService::LIST_DELIVERY,
            ])],
            'expected_revision' => ['required', 'integer', 'min:0'],
            'groups' => ['required', 'array', 'min:1', 'max:200'],
            'groups.*.group_key' => ['required', 'string', 'max:40', 'regex:/^(z\d+|_unassigned)$/'],
            'groups.*.order_ids' => ['required', 'array', 'min:1', 'max:500'],
            'groups.*.order_ids.*' => ['required', 'integer', 'distinct', 'min:1'],
        ];
    }
}
