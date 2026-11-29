<?php

namespace App\Policies\GeneralHouse;

use App\Models\GeneralHouse\GhOrder;
use App\Models\User;
use App\Support\GeneralHouse\GhCatalogAccess;

class GhOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return GhCatalogAccess::mayOperate($user);
    }

    public function view(User $user, GhOrder $order): bool
    {
        return GhCatalogAccess::mayOperate($user);
    }

    public function create(User $user): bool
    {
        return GhCatalogAccess::mayOperate($user);
    }

    public function update(User $user, GhOrder $order): bool
    {
        return GhCatalogAccess::mayOperate($user);
    }

    /** Role gate only; status/pickup/financial eligibility lives in GhOrderDeletionService. */
    public function delete(User $user, GhOrder $order): bool
    {
        return GhCatalogAccess::mayManage($user);
    }
}
