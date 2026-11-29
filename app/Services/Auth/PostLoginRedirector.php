<?php

namespace App\Services\Auth;

use App\Models\User;

/**
 * After login: company portal home (T-9.1).
 * HR tab / impersonation: existing role dashboard (MASTER_CONTEXT §3).
 *
 * Attendance-only resume: honor url.intended solely when it is the safe GET
 * clock page (/clock). Never resume POST punch endpoints.
 */
class PostLoginRedirector
{
    public function routeNameFor(User $user): string
    {
        if (! $user->isActive()) {
            return 'account.inactive';
        }

        return 'portal.home';
    }

    public function urlFor(User $user, ?string $intended = null): string
    {
        if ($user->isActive() && $this->isSafeClockResumeUrl($intended)) {
            return route('employee.clock');
        }

        return route($this->routeNameFor($user));
    }

    public function isSafeClockResumeUrl(?string $url): bool
    {
        if ($url === null || $url === '') {
            return false;
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path)) {
            return false;
        }

        // Exact /clock only — never /clock/out, /clock/in, or unrelated paths.
        return trim($path, '/') === 'clock';
    }

    public function hrRouteNameFor(User $user): string
    {
        return match ($user->role) {
            User::ROLE_MANAGER => 'admin.dashboard',
            User::ROLE_ASSISTANT => 'admin.dashboard',
            User::ROLE_TEAM_LEADER => 'team-leader.dashboard',
            User::ROLE_DRIVER => 'employee.clock',
            default => 'employee.dashboard',
        };
    }

    public function hrUrlFor(User $user): string
    {
        return route($this->hrRouteNameFor($user));
    }
}
