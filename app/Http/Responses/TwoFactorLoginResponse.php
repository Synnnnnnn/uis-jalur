<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;

/** Login completed with a two-factor code. */
class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    use RedirectsByRole;

    public function toResponse($request)
    {
        return $request->wantsJson()
            ? new JsonResponse('', 204)
            : redirect()->to($this->targetUrl($request));
    }
}
