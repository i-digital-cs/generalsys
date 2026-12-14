<?php

namespace App\Support\GeneralHouse;

use App\Models\User;

final class GhAcceptRole
{
    public const MANAGER = 'MANAGER';

    public const CUSTOMER_CARE = 'CUSTOMER_CARE';

    public const DRIVER = 'DRIVER';

    public static function fromUser(User $user): string
    {
        if ($user->isManager()) {
            return self::MANAGER;
        }
        if ($user->isCustomerCare()) {
            return self::CUSTOMER_CARE;
        }

        return self::DRIVER;
    }

    public static function isStaff(string $role): bool
    {
        return in_array($role, [self::MANAGER, self::CUSTOMER_CARE], true);
    }
}
