<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession as BaseAuthenticateSession;

/**
 * Laravel's check, with the stored password hash tied to the user it was taken from. The session can change
 * user without passing through this middleware (in-process simulation requests, actingAs in tests); the
 * other user's hash is then forgotten and taken afresh instead of logging the new user out. Session data
 * is server-side, so a client cannot use this to skip the check.
 */
class AuthenticateSession extends BaseAuthenticateSession
{
    public function handle($request, Closure $next)
    {
        if ($request->hasSession() && $request->user()) {
            $driver = $this->auth->getDefaultDriver();
            $owner = $request->session()->get('password_hash_user_'.$driver);
            if ($owner !== null && (string) $owner !== (string) $request->user()->getAuthIdentifier()) {
                $request->session()->forget('password_hash_'.$driver);
            }
        }

        return parent::handle($request, $next);
    }

    /** @param  Request  $request */
    protected function storePasswordHashInSession($request)
    {
        parent::storePasswordHashInSession($request);

        if ($request->user()) {
            $request->session()->put('password_hash_user_'.$this->auth->getDefaultDriver(), $request->user()->getAuthIdentifier());
        }
    }
}
