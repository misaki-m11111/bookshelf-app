<?php

namespace App\Http\Responses;

use Laravel\Fortify\Http\Responses\LoginResponse as FortifyLoginResponse;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse extends FortifyLoginResponse
{
    public function toResponse($request): Response
    {
        if (! $request->wantsJson()) {
            $request->session()->flash('success', 'ログインしました。');
        }

        return parent::toResponse($request);
    }
}
