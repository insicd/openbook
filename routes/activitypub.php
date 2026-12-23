<?php

use App\Http\Controllers\Federation\EventsCollectionController;
use App\Http\Controllers\Federation\FeedActorFederationController;
use App\Http\Controllers\Federation\FollowersController;
use App\Http\Controllers\Federation\FollowingController;
use App\Http\Controllers\Federation\GroupNotifyNoteController;
use App\Http\Controllers\Federation\InboxController;
use App\Http\Controllers\Federation\InstanceInfoController;
use App\Http\Controllers\Federation\NodeInfoController;
use App\Http\Controllers\Federation\OutboxController;
use App\Http\Controllers\Federation\PostRepliesController;
use App\Http\Controllers\Federation\ProfileCollectionsController;
use App\Http\Controllers\Federation\QuoteAuthorizationController;
use App\Http\Controllers\Federation\RelayActorController;
use App\Http\Controllers\Federation\WebFingerController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rotte di federazione ActivityPub
|--------------------------------------------------------------------------
|
| Registrate senza il gruppo middleware "web": sono endpoint stateless (mai
| sessione, mai CSRF) consumati da altri server e non da browser, come
| previsto dal design (sezione 17). L'identificatore canonico degli Actor,
| dei post e dei commenti resta invece nelle rotte HTML di "routes/web.php",
| che negoziano il contenuto in base all'header Accept.
*/

Route::get('/.well-known/webfinger', [WebFingerController::class, 'show'])
    ->middleware('throttle:120,1')
    ->name('webfinger');

Route::get('/.well-known/nodeinfo', [NodeInfoController::class, 'discovery'])
    ->middleware('throttle:120,1')
    ->name('nodeinfo.discovery');
Route::get('/nodeinfo/2.1', [NodeInfoController::class, 'show'])
    ->middleware('throttle:120,1')
    ->name('nodeinfo.show');

Route::get('/api/v1/instance', [InstanceInfoController::class, 'show'])
    ->middleware('throttle:120,1')
    ->name('instance.api_v1');
Route::get('/api/v1/instance/peers', [InstanceInfoController::class, 'peers'])
    ->middleware('throttle:120,1')
    ->name('instance.peers');
Route::get('/api/v2/instance', [InstanceInfoController::class, 'showV2'])
    ->middleware('throttle:120,1')
    ->name('instance.api_v2');

Route::get('/relay', [RelayActorController::class, 'show'])
    ->middleware('throttle:120,1')
    ->name('relay.actor');
Route::get('/relay/outbox', [RelayActorController::class, 'outbox'])
    ->middleware('throttle:120,1')
    ->name('relay.outbox');
Route::get('/relay/followers', [RelayActorController::class, 'followers'])
    ->middleware('throttle:120,1')
    ->name('relay.followers');
Route::get('/relay/following', [RelayActorController::class, 'following'])
    ->middleware('throttle:120,1')
    ->name('relay.following');

Route::post('/users/{username}/inbox', [InboxController::class, 'forUser'])
    ->where('username', '[A-Za-z0-9_]+')
    ->middleware('throttle:60,1')
    ->name('inbox.user');
Route::post('/inbox', [InboxController::class, 'shared'])
    ->middleware('throttle:60,1')
    ->name('inbox.shared');

Route::get('/users/{username}/outbox', [OutboxController::class, 'show'])
    ->where('username', '[A-Za-z0-9_]+')
    ->name('outbox.show');

Route::get('/users/{username}/events', [EventsCollectionController::class, 'show'])
    ->where('username', '[A-Za-z0-9_]+')
    ->name('events.collection');

Route::get('/posts/{post}/replies', PostRepliesController::class)
    ->whereUuid('post')
    ->name('posts.replies');

Route::get('/users/{username}/collections', [ProfileCollectionsController::class, 'index'])
    ->where('username', '[A-Za-z0-9_]+')
    ->name('profile-collections.index');

Route::get('/quote-authorizations/{authorization}', QuoteAuthorizationController::class)
    ->whereUuid('authorization')
    ->name('quote-authorizations.show');

Route::get('/feature-authorizations/{feature}', [ProfileCollectionsController::class, 'authorization'])
    ->whereUuid('feature')
    ->name('feature-authorizations.show');

Route::get('/users/{username}/followers', [FollowersController::class, 'show'])
    ->where('username', '[A-Za-z0-9_]+')
    ->name('followers.show');

Route::get('/users/{username}/avvisi/{post}', [GroupNotifyNoteController::class, 'show'])
    ->where('username', '[A-Za-z0-9_]+')
    ->where('post', '[0-9a-fA-F-]{36}')
    ->name('group.notify_note');

Route::get('/users/{username}/following', [FollowingController::class, 'show'])
    ->where('username', '[A-Za-z0-9_]+')
    ->name('following.show');

Route::get('/feeds/{actor}', [FeedActorFederationController::class, 'show'])
    ->where('actor', '[0-9a-fA-F-]{36}')
    ->name('feeds.actor');
Route::get('/feeds/{actor}/outbox', [FeedActorFederationController::class, 'outbox'])
    ->where('actor', '[0-9a-fA-F-]{36}')
    ->name('feeds.outbox');
Route::get('/feeds/{actor}/followers', [FeedActorFederationController::class, 'followers'])
    ->where('actor', '[0-9a-fA-F-]{36}')
    ->name('feeds.followers');
Route::get('/feeds/{actor}/following', [FeedActorFederationController::class, 'following'])
    ->where('actor', '[0-9a-fA-F-]{36}')
    ->name('feeds.following');
