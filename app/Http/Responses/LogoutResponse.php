<?php

namespace App\Http\Responses;

use Laravel\Fortify\Http\Responses\LogoutResponse as FortifyLogoutResponse;
use Symfony\Component\HttpFoundation\Response;

class LogoutResponse extends FortifyLogoutResponse
{
    public function toResponse($request): Response
    {
        if (! $request->wantsJson()) {
            $request->session()->flash('success', 'ログアウトしました。');
        }

        return parent::toResponse($request);
    }
}
