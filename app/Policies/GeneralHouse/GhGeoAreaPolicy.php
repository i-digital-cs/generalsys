<?php

namespace App\Policies\GeneralHouse;

use App\Models\GeneralHouse\GhGeoArea;
use App\Models\User;
use App\Support\GeneralHouse\GhCatalogAccess;

class GhGeoAreaPolicy
{
    public function viewAny(User $user): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function view(User $user, GhGeoArea $geoArea): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function create(User $user): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function update(User $user, GhGeoArea $geoArea): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function delete(User $user, GhGeoArea $geoArea): bool
    {
        return GhCatalogAccess::mayManage($user);
    }
}
