<?php

use App\Http\Controllers\Rest\V1\AccountDeletionController;
use App\Http\Controllers\Rest\V1\CollectionController;
use App\Http\Controllers\Rest\V1\ConversationController;
use App\Http\Controllers\Rest\V1\FollowRequestController;
use App\Http\Controllers\Rest\V1\HashtagController;
use App\Http\Controllers\Rest\V1\HashtagFollowController;
use App\Http\Controllers\Rest\V1\HashtagPostController;
use App\Http\Controllers\Rest\V1\InstanceController;
use App\Http\Controllers\Rest\V1\MeController;
use App\Http\Controllers\Rest\V1\MePostController;
use App\Http\Controllers\Rest\V1\MessageController;
use App\Http\Controllers\Rest\V1\NotificationController;
use App\Http\Controllers\Rest\V1\PersonBlockController;
use App\Http\Controllers\Rest\V1\PersonController;
use App\Http\Controllers\Rest\V1\PersonFollowController;
use App\Http\Controllers\Rest\V1\PersonPostController;
use App\Http\Controllers\Rest\V1\PostAnnounceController;
use App\Http\Controllers\Rest\V1\PostCommentController;
use App\Http\Controllers\Rest\V1\PostController;
use App\Http\Controllers\Rest\V1\PostPublicationController;
use App\Http\Controllers\Rest\V1\ReportController;
use App\Http\Controllers\Rest\V1\SearchController;
use Illuminate\Support\Facades\Route;

Route::get('/instance', [InstanceController::class, 'show'])->name('rest.v1.instance.show');
Route::get('/search', SearchController::class)->name('rest.v1.search');
Route::get('/me', [MeController::class, 'show'])->name('rest.v1.me.show');
Route::post('/me/delete/code', [AccountDeletionController::class, 'requestCode'])
    ->middleware('throttle:2,10,delete-code:')->name('rest.v1.me.delete.code');
Route::post('/me/delete', [AccountDeletionController::class, 'destroy'])
    ->middleware('throttle:5,10,delete-account-rest:')->name('rest.v1.me.delete');
Route::get('/me/blocks', [PersonBlockController::class, 'index'])->name('rest.v1.me.blocks');
Route::match(['GET', 'PUT', 'DELETE'], '/persons/{personId}/block', [PersonBlockController::class, 'relationship'])->whereUuid('personId')->name('rest.v1.persons.block');
Route::get('/me/posts', [MePostController::class, 'index'])->name('rest.v1.me.posts');
Route::get('/me/conversations', [ConversationController::class, 'index'])->name('rest.v1.me.conversations.index');
Route::get('/me/notifications', [NotificationController::class, 'index'])->name('rest.v1.me.notifications.index');
Route::get('/me/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('rest.v1.me.notifications.unread-count');
Route::patch('/me/notifications', [NotificationController::class, 'read'])->name('rest.v1.me.notifications.read-all');
Route::patch('/me/notifications/{notificationId}', [NotificationController::class, 'read'])->name('rest.v1.me.notifications.read');
Route::get('/me/hashtags', [HashtagController::class, 'mine'])->name('rest.v1.me.hashtags');
Route::get('/hashtags/trending', [HashtagController::class, 'trending'])->name('rest.v1.hashtags.trending');
Route::get('/hashtags/{tag}', [HashtagController::class, 'show'])->name('rest.v1.hashtags.show');
Route::get('/hashtags/{tag}/posts', [HashtagPostController::class, 'index'])->name('rest.v1.hashtags.posts');
Route::get('/hashtags/{tag}/follow', [HashtagFollowController::class, 'show'])->name('rest.v1.hashtags.follow.show');
Route::put('/hashtags/{tag}/follow', [HashtagFollowController::class, 'store'])->name('rest.v1.hashtags.follow.store');
Route::delete('/hashtags/{tag}/follow', [HashtagFollowController::class, 'destroy'])->name('rest.v1.hashtags.follow.destroy');
Route::get('/posts', [PostController::class, 'index'])->name('rest.v1.posts.index');
Route::post('/posts', [PostController::class, 'store'])->name('rest.v1.posts.store');
Route::get('/posts/{postId}', [PostController::class, 'show'])->name('rest.v1.posts.show');
Route::patch('/posts/{postId}', [PostController::class, 'update'])->name('rest.v1.posts.update');
Route::delete('/posts/{postId}', [PostController::class, 'destroy'])->name('rest.v1.posts.destroy');
Route::put('/posts/{postId}/like', [PostController::class, 'like'])->name('rest.v1.posts.like');
Route::delete('/posts/{postId}/like', [PostController::class, 'unlike'])->name('rest.v1.posts.unlike');
Route::post('/persons/{personId}/messages', [MessageController::class, 'toPerson'])->name('rest.v1.persons.messages.store');
Route::get('/conversations/{conversationId}', [ConversationController::class, 'show'])->name('rest.v1.conversations.show');
Route::patch('/conversations/{conversationId}', [ConversationController::class, 'update'])->name('rest.v1.conversations.update');
Route::get('/conversations/{conversationId}/messages', [MessageController::class, 'index'])->name('rest.v1.conversations.messages.index');
Route::post('/conversations/{conversationId}/messages', [MessageController::class, 'toConversation'])->name('rest.v1.conversations.messages.store');

Route::get('/persons/{personId}', [PersonController::class, 'show'])->name('rest.v1.persons.show');
Route::get('/persons/{personId}/follow', [PersonFollowController::class, 'show'])->name('rest.v1.persons.follow.show');
Route::put('/persons/{personId}/follow', [PersonFollowController::class, 'store'])->name('rest.v1.persons.follow.store');
Route::delete('/persons/{personId}/follow', [PersonFollowController::class, 'destroy'])->name('rest.v1.persons.follow.destroy');
Route::get('/persons/{personId}/posts', [PersonPostController::class, 'index'])->name('rest.v1.persons.posts');
Route::get('/persons/{personId}/followers', [PersonController::class, 'followers'])->name('rest.v1.persons.followers');
Route::get('/persons/{personId}/following', [PersonController::class, 'following'])->name('rest.v1.persons.following');

Route::get('/persons/{personId}/collections', [CollectionController::class, 'index'])->name('rest.v1.persons.collections');
Route::get('/me/collections', [CollectionController::class, 'mine'])->name('rest.v1.me.collections');
Route::post('/collections', [CollectionController::class, 'store'])->name('rest.v1.collections.store');
Route::get('/collections/{collectionId}', [CollectionController::class, 'show'])->name('rest.v1.collections.show');
Route::patch('/collections/{collectionId}', [CollectionController::class, 'update'])->name('rest.v1.collections.update');
Route::get('/collections/{collectionId}/posts', [CollectionController::class, 'posts'])->name('rest.v1.collections.posts');
Route::get('/collections/{collectionId}/persons', [CollectionController::class, 'persons'])->name('rest.v1.collections.persons');
Route::put('/collections/{collectionId}/posts/{postId}', [CollectionController::class, 'save'])->name('rest.v1.collections.posts.store');
Route::delete('/collections/{collectionId}/posts/{postId}', [CollectionController::class, 'remove'])->name('rest.v1.collections.posts.destroy');
Route::put('/collections/{collectionId}/persons/{personId}', [CollectionController::class, 'save'])->name('rest.v1.collections.persons.store');
Route::delete('/collections/{collectionId}/persons/{personId}', [CollectionController::class, 'remove'])->name('rest.v1.collections.persons.destroy');

Route::put('/posts/{postId}/announce', [PostAnnounceController::class, 'store'])->name('rest.v1.posts.announce');
Route::delete('/posts/{postId}/announce', [PostAnnounceController::class, 'destroy'])->name('rest.v1.posts.unannounce');

Route::get('/me/follow-requests', [FollowRequestController::class, 'index'])->name('rest.v1.me.follow-requests.index');
Route::patch('/me/follow-requests/{personId}', [FollowRequestController::class, 'update'])->name('rest.v1.me.follow-requests.update');
Route::delete('/me/follow-requests/{personId}', [FollowRequestController::class, 'destroy'])->name('rest.v1.me.follow-requests.destroy');

Route::middleware('throttle:10,1,rest-reports:')->group(function () {
    Route::post('/posts/{postId}/reports', ReportController::class)->name('rest.v1.posts.reports.store');
    Route::post('/posts/{postId}/comments/{commentId}/reports', ReportController::class)->name('rest.v1.comments.reports.store');
});
Route::get('/posts/{postId}/comments', [PostCommentController::class, 'index'])->name('rest.v1.comments.index');
Route::post('/posts/{postId}/comments', [PostCommentController::class, 'store'])->name('rest.v1.comments.store');
Route::get('/posts/{postId}/comments/{commentId}', [PostCommentController::class, 'show'])->name('rest.v1.comments.show');
Route::patch('/posts/{postId}/comments/{commentId}', [PostCommentController::class, 'update'])->name('rest.v1.comments.update');
Route::delete('/posts/{postId}/comments/{commentId}', [PostCommentController::class, 'destroy'])->name('rest.v1.comments.destroy');

Route::get('/postPublication/{postPublicationId}', [PostPublicationController::class, 'show'])->name('rest.v1.postPublication.show');
Route::delete('/postPublication/{postPublicationId}', [PostPublicationController::class, 'destroy'])->name('rest.v1.postPublication.destroy');
