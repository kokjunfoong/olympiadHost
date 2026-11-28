<?php

namespace App\Http\Controllers;

use App\Support\Showcase\ShowcaseCards;
use Illuminate\Http\Request;

class ShowcaseController extends Controller
{
    public function index(Request $request)
    {
        $all = ShowcaseCards::for($request->user());
        // "mine": only the features this account can open right now (a link or an in-page action).
        $mine = array_values(array_filter($all, fn ($c) => in_array($c['state'], ['link', 'action'], true)));
        $tab = $request->query('tab') === 'mine' ? 'mine' : 'all';

        return view('showcase', [
            'cards' => $tab === 'mine' ? $mine : $all,
            'tab' => $tab,
            'counts' => ['all' => count($all), 'mine' => count($mine)],
        ]);
    }
}
