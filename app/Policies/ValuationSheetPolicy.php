<?php

namespace App\Policies;

use App\Models\User;
use App\Models\ValuationSheet;

class ValuationSheetPolicy
{
    public function viewAny(User $user): bool
    {
        // GH-05: Customer Care is denied daily valuation even with module assignment.
        if ($user->isCustomerCare()) {
            return false;
        }

        return $user->isManager() || $user->valuationAssignments()->exists();
    }

    public function view(User $user, ValuationSheet $sheet): bool
    {
        if ($user->isCustomerCare()) {
            return false;
        }

        return $user->isManager() || $user->is($sheet->user);
    }

    public function create(User $user): bool
    {
        if ($user->isCustomerCare()) {
            return false;
        }

        return $user->valuationAssignments()->exists();
    }

    public function update(User $user, ValuationSheet $sheet): bool
    {
        if ($user->isCustomerCare()) {
            return false;
        }

        return $user->is($sheet->user);
    }

    public function delete(User $user, ValuationSheet $sheet): bool
    {
        return $user->isManager();
    }
}
