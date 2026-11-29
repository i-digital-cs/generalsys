<?php

namespace App\Policies\GeneralHouse;

use App\Models\GeneralHouse\GhEmirate;
use App\Models\User;
use App\Support\GeneralHouse\GhCatalogAccess;

class GhEmiratePolicy
{
    public function viewAny(User $user): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function view(User $user, GhEmirate $emirate): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function create(User $user): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function update(User $user, GhEmirate $emirate): bool
    {
        return GhCatalogAccess::mayManage($user);
    }

    public function delete(User $user, GhEmirate $emirate): bool
    {
        return GhCatalogAccess::mayManage($user);
    }
}
