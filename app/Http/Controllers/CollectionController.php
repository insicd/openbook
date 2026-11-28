<?php

namespace App\Http\Controllers;

use App\Application\Services\CollectionManager;
use App\Domain\Collections\Collection;
use App\Domain\Posts\Post;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CollectionController extends Controller
{
    public function picker(Request $request, Post $post, CollectionManager $manager): View
    {
        $actor = $request->user()->actor;
        $manager->ensureReadablePost($actor, $post);
        $collections = Collection::query()->orderedForOwner($actor)
            ->withExists(['posts as contains_post' => fn ($query) => $query->where('posts.id', $post->id)])->get();

        return view($request->ajax() ? 'collections._picker' : 'collections.picker', compact('post', 'collections'));
    }

    public function store(Request $request, CollectionManager $manager): RedirectResponse
    {
        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'visibility' => ['required', Rule::in(['public', 'private'])],
            'post_id' => ['nullable', 'uuid'],
        ]);
        $post = isset($attributes['post_id']) ? Post::findOrFail($attributes['post_id']) : null;
        unset($attributes['post_id']);
        $collection = $manager->create($request->user()->actor, $attributes, $post);

        return redirect()->route('collections.show', $collection);
    }

    public function update(Request $request, Collection $collection): RedirectResponse
    {
        abort_unless($collection->isOwnedBy($request->user()->actor), 403);
        $collection->update($request->validate([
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
}
