<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse as PasskeyLoginResponseContract;

/** Login with a passkey. The browser script follows the "redirect" URL in the JSON. */
class PasskeyLoginResponse implements PasskeyLoginResponseContract
{
    use RedirectsByRole;

    public function toResponse($request)
    {
        $url = $this->targetUrl($request);

        return $request->wantsJson()
            ? new JsonResponse(['redirect' => $url], 200)
            : redirect()->to($url);
    }
}
