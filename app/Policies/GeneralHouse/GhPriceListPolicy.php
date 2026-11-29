<?php

namespace App\Policies\GeneralHouse;

use App\Models\GeneralHouse\GhPriceList;
use App\Models\User;
use App\Support\GeneralHouse\GhCatalogAccess;

class GhPriceListPolicy
{
    public function viewAny(User $user): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function view(User $user, GhPriceList $priceList): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function create(User $user): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function update(User $user, GhPriceList $priceList): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function delete(User $user, GhPriceList $priceList): bool
    {
        return GhCatalogAccess::mayManage($user);
    }
}
