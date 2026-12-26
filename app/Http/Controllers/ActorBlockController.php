<?php

namespace App\Http\Controllers;

use App\Application\Services\ActorBlockManager;
use App\Application\Services\ActorBlocks;
use App\Federation\Actors\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ActorBlockController extends Controller
{
    public function index(Request $request, ActorBlocks $blocks): View
    {
        return view('settings.blocks', ['actors' => $blocks->outgoing($request->user()->actor)->simplePaginate(20)]);
    }

    public function update(Request $request, Actor $actor, ActorBlockManager $manager): RedirectResponse
    {
        $manager->set($request->user()->actor, $actor, $request->isMethod('PUT'));

        return back();
    }
}
