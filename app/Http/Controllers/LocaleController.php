<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use App\Support\GuestSession;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    public function update(Request $request)
    {
        $locale = $request->input('locale');
        abort_unless(SetLocale::allowed($locale), 422);

        $request->session()->put('locale', $locale);
        if (($user = $request->user()) && ! GuestSession::active($request)) {
            $user->forceFill(['locale' => $locale])->save();
        }

        return back();
    }
}
