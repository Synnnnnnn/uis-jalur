<?php

namespace App\Http\Middleware;

use App\Support\DemoDataset;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Demo mode (local only): the whole request runs on the mock database, so sign-in, lists,
 * forms and LNPTs all use fictional data. Sessions, cache and the queue stay on the real
 * database, which is also where the demo switch itself is kept.
 */
class UseDemoDatabase
{
    public function handle(Request $request, Closure $next): Response
    {
        $main = DB::getDefaultConnection();
        DemoDataset::pinInfrastructureTo($main);

        if (! DemoDataset::active()) {
            return $next($request);
        }

        DB::setDefaultConnection(DemoDataset::CONNECTION);

        try {
            return $next($request);
        } finally {
            DB::setDefaultConnection($main);
        }
    }
}
