<?php

namespace App\Http\Controllers;

use App\Application\Services\CollectionManager;
use App\Domain\Collections\Collection;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CollectionController extends Controller
{
    public function picker(Request $request, Post $post, CollectionManager $manager): View
    {
        return $this->renderPicker($request, $manager, $post);
    }

    public function actorPicker(Request $request, Actor $actor, CollectionManager $manager): View
    {
        return $this->renderPicker($request, $manager, $actor);
    }

    private function renderPicker(Request $request, CollectionManager $manager, Post|Actor $item): View
    {
        $collections = $manager->pickerCollections($request->user()->actor, $item);
        $isActor = $item instanceof Actor;

        return view($request->ajax() ? 'collections._picker' : 'collections.picker', compact('item', 'collections', 'isActor'));
    }

    public function store(Request $request, CollectionManager $manager): RedirectResponse
    {
        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'visibility' => ['required', Rule::in(['public', 'private'])],
            'post_id' => ['nullable', 'uuid', 'prohibits:actor_id'],
            'actor_id' => ['nullable', 'uuid'],
        ]);
        $item = match (true) {
            isset($attributes['actor_id']) => Actor::findOrFail($attributes['actor_id']),
            isset($attributes['post_id']) => Post::findOrFail($attributes['post_id']),
            default => null,
        };
        unset($attributes['post_id'], $attributes['actor_id']);
        $collection = $manager->create($request->user()->actor, $attributes, $item);

        return redirect()->route('collections.show', $collection);
    }

    public function update(Request $request, Collection $collection, CollectionManager $manager): RedirectResponse
    {
        abort_unless($collection->isOwnedBy($request->user()->actor), 403);
        $manager->update($request->user()->actor, $collection, $request->validate([
            'visibility' => ['sometimes', 'required', Rule::in(['public', 'private'])],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]));

        return back();
    }

    public function save(Request $request, Collection $collection, Post $post, CollectionManager $manager): RedirectResponse
    {
        $manager->save($request->user()->actor, $collection, $post);

        return back()->with('status', __('openbook.collections.saved'));
    }

    public function remove(Request $request, Collection $collection, Post $post, CollectionManager $manager): RedirectResponse
    {
        $manager->remove($request->user()->actor, $collection, $post);

        return back()->with('status', __('openbook.collections.removed'));
    }

    public function saveActor(Request $request, Collection $collection, Actor $actor, CollectionManager $manager): RedirectResponse
    {
        $manager->save($request->user()->actor, $collection, $actor);

        return back()->with('status', __('openbook.collections.actor_saved'));
    }

    public function removeActor(Request $request, Collection $collection, Actor $actor, CollectionManager $manager): RedirectResponse
    {
        $manager->remove($request->user()->actor, $collection, $actor);

        return back()->with('status', __('openbook.collections.actor_removed'));
    }
}
