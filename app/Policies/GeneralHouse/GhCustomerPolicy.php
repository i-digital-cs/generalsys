<?php

namespace App\Policies\GeneralHouse;

use App\Models\GeneralHouse\GhCustomer;
use App\Models\User;
use App\Support\GeneralHouse\GhCatalogAccess;

class GhCustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return GhCatalogAccess::mayOperate($user);
    }

    public function view(User $user, GhCustomer $customer): bool
    {
        return GhCatalogAccess::mayOperate($user);
    }

    public function create(User $user): bool
    {
        return GhCatalogAccess::mayOperate($user);
    }

    public function update(User $user, GhCustomer $customer): bool
    {
        return GhCatalogAccess::mayOperate($user);
    }

    /** Destructive customer delete remains Manager-only. */
    public function delete(User $user, GhCustomer $customer): bool
    {
        return GhCatalogAccess::mayManage($user);
    }
}
