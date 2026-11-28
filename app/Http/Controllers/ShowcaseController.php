<?php

namespace App\Http\Controllers;

use App\Support\Showcase\ShowcaseCards;
use Illuminate\Http\Request;

class ShowcaseController extends Controller
{
    public function index(Request $request)
    {
        return view('showcase', ['cards' => ShowcaseCards::for($request->user())]);
    }
}
