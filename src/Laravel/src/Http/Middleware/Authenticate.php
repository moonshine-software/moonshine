<?php

declare(strict_types=1);

namespace MoonShine\Laravel\Http\Middleware;

use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;
use MoonShine\Laravel\MoonShineAuth;

class Authenticate extends Middleware
{
    /**
     * @param array<string|null> $guards
     */
    protected function authenticate($request, array $guards): void
    {
        if (! moonshineConfig()->isAuthEnabled()) {
            return;
        }

        $guard = MoonShineAuth::getGuard();

        if (! $guard->check()) {
            $this->unauthenticated($request, [$guard, ...$guards]);
        }

        $this->auth->shouldUse(MoonShineAuth::getGuardName());

    }

    /** @param Request $request */
    protected function redirectTo($request): string
    {
        return moonshineRouter()->to('login');
    }
}
