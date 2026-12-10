<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

/** Password login. Same JSON as Fortify's own response; only the redirect differs. */
class LoginResponse implements LoginResponseContract
{
    use RedirectsByRole;

    public function toResponse($request)
    {
        return $request->wantsJson()
            ? new JsonResponse(['two_factor' => false])
            : redirect()->to($this->targetUrl($request));
    }
}
