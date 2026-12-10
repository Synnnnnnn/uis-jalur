<?php

namespace App\Http\Responses;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * After any kind of login (password, two-factor, passkey):
 *  - HR and admins go to the Filament panel (/admin);
 *  - everyone else goes to the e-LNPT dashboard.
 * A page the user tried to open before logging in still wins, unless it is the admin panel
 * and they can't use it (that would only end in a 403).
 */
trait RedirectsByRole
{
    protected function targetUrl(Request $request): string
    {
        /** @var User|null $user */
        $user = $request->user();
        $home = $user?->homeUrl() ?? route('dashboard');
        $intended = $request->session()->pull('url.intended');

        if (! is_string($intended) || $intended === '') {
            return $home;
        }

        $path = '/'.ltrim((string) parse_url($intended, PHP_URL_PATH), '/');
        $isPanel = $path === '/admin' || str_starts_with($path, '/admin/');

        return $isPanel && ! $user?->managesLnpt() ? $home : $intended;
    }
}
