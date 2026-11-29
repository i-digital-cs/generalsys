<?php

namespace App\Support\GeneralHouse;

use App\Models\User;
use App\Support\AppModule;

/**
 * General House authorization.
 *
 * - mayManage / mayAdminister: Manager-only (settings, pricing, Action, reorder, delete, refunds, …).
 * - mayOperate: Manager or Customer Care with Service module (customers, orders, payments, …).
 */
final class GhCatalogAccess
{
    /** Manager-only administrative / privileged GH access. */
    public static function mayManage(?User $user): bool
    {
        return $user !== null && $user->isManager();
    }

    /** Alias for mayManage (admin privileges). */
    public static function mayAdminister(?User $user): bool
    {
        return self::mayManage($user);
    }

    /**
     * Operational GH access: Manager, or Customer Care assigned to Service.
     */
    public static function mayOperate(?User $user): bool
    {
        if ($user === null || ! $user->isActive()) {
            return false;
        }

        if ($user->isManager()) {
            return true;
        }

        return $user->isCustomerCare()
            && AppModule::mayAccessModule($user, AppModule::SERVICE);
    }
}
