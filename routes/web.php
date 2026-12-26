<?php

use App\Http\Controllers\AccountAliasController;
use App\Http\Controllers\AccountDeletionController;
use App\Http\Controllers\AccountMigrationController;
use App\Http\Controllers\ActorBlockController;
use App\Http\Controllers\ActorProfileController;
use App\Http\Controllers\Admin\AppearanceController as AdminAppearanceController;
use App\Http\Controllers\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DatabaseMaintenanceController as AdminDatabaseMaintenanceController;
use App\Http\Controllers\Admin\DomainBlockController as AdminDomainBlockController;
use App\Http\Controllers\Admin\ImageSettingsController;
use App\Http\Controllers\Admin\ModerationSettingsController;
use App\Http\Controllers\Admin\ObjectStorageController;
use App\Http\Controllers\Admin\PostGeneratorController;
use App\Http\Controllers\Admin\QueueController as AdminQueueController;
use App\Http\Controllers\Admin\RelayController as AdminRelayController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\UpdateController as AdminUpdateController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\VideoSettingsController;
use App\Http\Controllers\AnnounceController;
use App\Http\Controllers\AssetFileController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\CollectionController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\CommunityController;
use App\Http\Controllers\ConnectedApplicationController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\EventCommentController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EventInteractionController;
use App\Http\Controllers\ExternalLinkPreviewController;
use App\Http\Controllers\FeedController;
use App\Http\Controllers\FollowController;
use App\Http\Controllers\FollowingCsvController;
use App\Http\Controllers\HashtagController;
use App\Http\Controllers\HashtagFollowController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstanceRulesController;
use App\Http\Controllers\LikeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\MediaFileController;
use App\Http\Controllers\MentionSuggestController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PollComposerController;
use App\Http\Controllers\PollVoteController;
use App\Http\Controllers\PollVotersController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\PostReactionController;
use App\Http\Controllers\PrivacyPolicyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SearchSuggestController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SiteManifestController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\WorldController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::post('/lingua', [LocaleController::class, 'update'])->name('locale.update');
Route::get('/regole', [InstanceRulesController::class, 'show'])->name('instance.rules');
Route::view('/crediti', 'instance.credits')->name('instance.credits');
Route::get('/privacy', [PrivacyPolicyController::class, 'show'])->name('instance.privacy');
Route::get('/manifest.webmanifest', [SiteManifestController::class, 'show'])->name('site.manifest');

Route::get('/media-files/{media}/{variant?}', [MediaFileController::class, 'show'])
    ->whereUuid('media')->whereIn('variant', ['thumbnail', 'hdr'])->name('media.files.show');

Route::get('/asset-files/{kind}/{id}/{slot}/{version}', [AssetFileController::class, 'show'])
    ->where('kind', 'profile|community|actor|instance')->where('version', '[a-f0-9]{40}')->name('assets.files.show');

Route::middleware('guest')->group(function () {
    Route::get('/registrati', [RegisterController::class, 'create'])->name('register');
    Route::post('/registrati', [RegisterController::class, 'store']);

    Route::get('/accedi', [SessionController::class, 'create'])->name('login');
    Route::post('/accedi', [SessionController::class, 'store'])
        ->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::get('/stats', [StatsController::class, 'index'])->name('stats.index');
    Route::get('/stats/ritmo', [StatsController::class, 'rhythm'])->middleware('throttle:30,1,stats:')->name('stats.rhythm');
    Route::get('/stats/lingue', [StatsController::class, 'languages'])->middleware('throttle:30,1,stats:')->name('stats.languages');
    Route::get('/stats/domini', [StatsController::class, 'domains'])->middleware('throttle:30,1,stats:')->name('stats.domains');
    Route::get('/stats/settimane', [StatsController::class, 'weekly'])->middleware('throttle:30,1,stats:')->name('stats.weekly');
    Route::get('/stats/hashtag', [StatsController::class, 'hashtags'])->middleware('throttle:30,1,stats:')->name('stats.hashtags');
    Route::get('/stats/geografia', [StatsController::class, 'geography'])->middleware('throttle:30,1,stats:')->name('stats.geography');
    Route::get('/stats/eventi', [StatsController::class, 'eventCalendar'])->middleware('throttle:30,1,stats:')->name('stats.eventCalendar');
    Route::get('/stats/community', [StatsController::class, 'communityActivity'])->middleware('throttle:30,1,stats:')->name('stats.communityActivity');
    Route::get('/stats/allegati', [StatsController::class, 'media'])->middleware('throttle:30,1,stats:')->name('stats.media');
    Route::get('/stats/sondaggi', [StatsController::class, 'polls'])->middleware('throttle:30,1,stats:')->name('stats.polls');
    Route::get('/stats/provenienza', [StatsController::class, 'acquisition'])->middleware('throttle:30,1,stats:')->name('stats.acquisition');

    Route::post('/esci', [SessionController::class, 'destroy'])->name('logout');

    Route::get('/posts/{post}/collezioni', [CollectionController::class, 'picker'])->name('collections.picker');
    Route::post('/collezioni', [CollectionController::class, 'store'])->name('collections.store');
    Route::patch('/collezioni/{collection}', [CollectionController::class, 'update'])->name('collections.update');
    Route::post('/collezioni/{collection}/posts/{post}', [CollectionController::class, 'save'])->name('collections.save');
    Route::delete('/collezioni/{collection}/posts/{post}', [CollectionController::class, 'remove'])->name('collections.remove');

    Route::get('/attori/{actor}/collezioni/salva', [CollectionController::class, 'actorPicker'])->name('collections.actors.picker');
    Route::post('/collezioni/{collection}/attori/{actor}', [CollectionController::class, 'saveActor'])->name('collections.actors.save');
    Route::delete('/collezioni/{collection}/attori/{actor}', [CollectionController::class, 'removeActor'])->name('collections.actors.remove');

    Route::get('/impostazioni/blocchi', [ActorBlockController::class, 'index'])->name('blocks.index');
    Route::match(['PUT', 'DELETE'], '/attori/{actor}/blocco', [ActorBlockController::class, 'update'])->name('actors.block');
    Route::get('/home', [FeedController::class, 'index'])->name('feed.index');
    Route::get('/tendenze/sidebar', [HashtagController::class, 'sidebar'])->name('hashtags.sidebar');
    Route::get('/mondo', [WorldController::class, 'index'])->name('world.index');
    Route::get('/mondo/suggeriti', [WorldController::class, 'suggestions'])->name('world.suggestions');
    Route::get('/mondo/scopri', [WorldController::class, 'discover'])->name('world.discover');

    Route::get('/eventi/crea', [EventController::class, 'create'])->name('events.create');
    Route::post('/eventi', [EventController::class, 'store'])->name('events.store');
    Route::get('/eventi/{event}/modifica', [EventController::class, 'edit'])->name('events.edit');
    Route::put('/eventi/{event}', [EventController::class, 'update'])->name('events.update');
    Route::patch('/eventi/{event}/annulla', [EventController::class, 'cancel'])->name('events.cancel');
    Route::delete('/eventi/{event}', [EventController::class, 'destroy'])->name('events.destroy');
    Route::post('/eventi/{event}/interesse', [EventInteractionController::class, 'interest'])->name('events.interest');
    Route::delete('/eventi/{event}/interesse', [EventInteractionController::class, 'removeInterest'])->name('events.uninterest');
    Route::post('/eventi/{event}/partecipa', [EventInteractionController::class, 'join'])->name('events.join');
    Route::delete('/eventi/{event}/partecipa', [EventInteractionController::class, 'leave'])->name('events.leave');
    Route::post('/eventi/{event}/partecipazioni/{participation}/accetta', [EventInteractionController::class, 'accept'])->name('events.participations.accept');
    Route::post('/eventi/{event}/partecipazioni/{participation}/rifiuta', [EventInteractionController::class, 'reject'])->name('events.participations.reject');
    Route::get('/eventi/{event}/condividi-a-utente', [EventController::class, 'shareToUser'])->name('events.share_to_user');
    Route::post('/eventi/{event}/commenti', [EventCommentController::class, 'store'])->name('event-comments.store');
    Route::delete('/commenti-evento/{comment}', [EventCommentController::class, 'destroy'])->name('event-comments.destroy');
    Route::post('/commenti-evento/{comment}/mi-piace', [LikeController::class, 'likeEventComment'])->name('event-comments.like');
    Route::delete('/commenti-evento/{comment}/mi-piace', [LikeController::class, 'unlikeEventComment'])->name('event-comments.unlike');

    Route::post('/tag/{name}/segui', [HashtagFollowController::class, 'store'])->name('hashtags.follow');
    Route::delete('/tag/{name}/segui', [HashtagFollowController::class, 'destroy'])->name('hashtags.unfollow');

    Route::get('/email/verifica', [EmailVerificationController::class, 'notice'])
        ->name('verification.notice');

    Route::get('/email/verifica/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware('signed')
        ->name('verification.verify');

    Route::post('/email/verifica/invia', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::post('/sondaggi/opzioni', PollComposerController::class)->middleware('throttle:30,1')->name('posts.poll.options');
    Route::post('/pubblica', [PostController::class, 'store'])->name('posts.store');
    Route::delete('/pubblicazioni-in-attesa/{publication}', [PostController::class, 'destroyPending'])
        ->name('posts.pending.destroy');
    Route::get('/posts/{post}/modifica', [PostController::class, 'edit'])->name('posts.edit');
    Route::get('/posts/{post}/link-preview', ExternalLinkPreviewController::class)
        ->middleware('throttle:120,1,link-preview:')
        ->name('posts.link_preview');
    Route::put('/posts/{post}', [PostController::class, 'update'])->name('posts.update');
    Route::delete('/posts/{post}', [PostController::class, 'destroy'])->name('posts.destroy');
    Route::post('/posts/{post}/aggiorna', [PostController::class, 'fetchUpdates'])
        ->middleware('throttle:10,1')
        ->name('posts.fetch_updates');

    Route::post('/posts/{post}/commenti', [CommentController::class, 'store'])->name('comments.store');
    Route::delete('/commenti/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
    Route::get('/commenti/{comment}/modifica', [CommentController::class, 'edit'])->name('comments.edit');
    Route::put('/commenti/{comment}', [CommentController::class, 'update'])->name('comments.update');

    Route::get('/posts/{post}/sondaggio/votanti/{option?}', PollVotersController::class)
        ->whereUuid('option')->name('posts.poll.voters');

    Route::post('/posts/{post}/vota', PollVoteController::class)
        ->middleware('throttle:30,1')->name('posts.poll.vote');

    Route::post('/posts/{post}/mi-piace', [LikeController::class, 'likePost'])->name('posts.like');
    Route::delete('/posts/{post}/mi-piace', [LikeController::class, 'unlikePost'])->name('posts.unlike');
    Route::post('/commenti/{comment}/mi-piace', [LikeController::class, 'likeComment'])->name('comments.like');
    Route::delete('/commenti/{comment}/mi-piace', [LikeController::class, 'unlikeComment'])->name('comments.unlike');

    Route::post('/posts/{post}/condividi', [AnnounceController::class, 'store'])->name('posts.announce');
    Route::delete('/posts/{post}/condividi', [AnnounceController::class, 'destroy'])->name('posts.unannounce');
    Route::get('/posts/{post}/cita', [PostController::class, 'quote'])->name('posts.quote');
    Route::get('/posts/{post}/condividi-a-utente', [PostController::class, 'shareToUser'])
        ->name('posts.share_to_user');
    Route::get('/posts/{post}/segnala', [ReportController::class, 'create'])->name('posts.report.create');
    Route::post('/posts/{post}/segnala', [ReportController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('posts.report.store');
    Route::get('/commenti/{comment}/segnala', [ReportController::class, 'createForComment'])->name('comments.report.create');
    Route::post('/commenti/{comment}/segnala', [ReportController::class, 'storeForComment'])
        ->middleware('throttle:10,1')
        ->name('comments.report.store');

    Route::post('/@{user:username}/segui', [FollowController::class, 'store'])->name('follow.store');
    Route::delete('/@{user:username}/segui', [FollowController::class, 'destroy'])->name('follow.destroy');
    Route::get('/@{user:username}/condividi-a-utente', [ProfileController::class, 'shareToUser'])
        ->name('profiles.share_to_user');
    Route::post('/richieste-di-follow/{follow}/accetta', [FollowController::class, 'accept'])->name('follow.accept');
    Route::post('/richieste-di-follow/{follow}/rifiuta', [FollowController::class, 'reject'])->name('follow.reject');

    Route::post('/attori/{actor}/segui', [FollowController::class, 'storeForActor'])->name('actors.follow');
    Route::delete('/attori/{actor}/segui', [FollowController::class, 'destroyForActor'])->name('actors.unfollow');
    Route::post('/attori/{actor}/condivisione-automatica', [FollowController::class, 'enableAutoAnnounce'])
        ->name('actors.auto_announce');
    Route::delete('/attori/{actor}/condivisione-automatica', [FollowController::class, 'disableAutoAnnounce'])
        ->name('actors.auto_announce.destroy');
    Route::post('/attori/{actor}/notifiche', [FollowController::class, 'enableNotify'])
        ->name('actors.notify');
    Route::delete('/attori/{actor}/notifiche', [FollowController::class, 'disableNotify'])
        ->name('actors.notify.destroy');
    Route::get('/attori/{actor}/condividi-a-utente', [ActorProfileController::class, 'shareToUser'])
        ->name('actors.share_to_user');

    Route::get('/cerca', [SearchController::class, 'create'])
        ->middleware('throttle:30,1')
        ->name('search.create');
    Route::get('/cerca/suggerimenti', SearchSuggestController::class)
        ->middleware('throttle:60,1')
        ->name('search.suggest');

    Route::get('/menzioni/suggerimenti', MentionSuggestController::class)
        ->middleware('throttle:60,1')
        ->name('mentions.suggest');

    Route::get('/localita/suggerimenti', [LocationController::class, 'suggestions'])
        ->middleware('throttle:60,1')
        ->name('locations.suggest');
    Route::post('/localita/vicina', [LocationController::class, 'nearest'])
        ->middleware('throttle:30,1')
        ->name('locations.nearest');

    Route::get('/notifiche', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifiche/feed', [NotificationController::class, 'feed'])
        ->middleware('throttle:60,1')
        ->name('notifications.feed');
    Route::post('/notifiche/segna-lette', [NotificationController::class, 'markAllRead'])->name('notifications.read');

    Route::get('/messaggi', [ConversationController::class, 'index'])->name('messages.index');
    Route::get('/messaggi/suggerimenti', [ConversationController::class, 'suggestRecipients'])
        ->middleware('throttle:60,1')
        ->name('messages.suggest_recipients');
    Route::post('/messaggi/nuovo', [ConversationController::class, 'start'])->name('messages.start');
    Route::get('/messaggi/nuovo/{username}', [ConversationController::class, 'openLocal'])
        ->where('username', '[a-zA-Z0-9_]+')
        ->name('messages.open');
    Route::get('/messaggi/con/{actor}', [ConversationController::class, 'openActor'])->name('messages.open_actor');
    Route::get('/messaggi/{conversation}/feed', [ConversationController::class, 'feed'])
        ->middleware('throttle:120,1')
        ->name('messages.feed');
    Route::post('/messaggi/{conversation}/lettura', [ConversationController::class, 'read'])->name('messages.read');
    Route::get('/messaggi/{conversation}', [ConversationController::class, 'show'])->name('messages.show');
    Route::post('/messaggi/{conversation}', [ConversationController::class, 'store'])->name('messages.store');

    Route::get('/impostazioni', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::delete('/impostazioni/applicazioni/{access}', [ConnectedApplicationController::class, 'destroy'])
        ->middleware('throttle:20,1,connected-applications:')->name('settings.applications.destroy');
    Route::get('/impostazioni/dati/seguiti.csv', [FollowingCsvController::class, 'export'])
        ->middleware('throttle:10,1')->name('settings.following.export');
    Route::post('/impostazioni/dati/seguiti/importa', [FollowingCsvController::class, 'import'])
        ->middleware('throttle:10,1')->name('settings.following.import');
    Route::post('/impostazioni/account/trasferimento/verifica', [AccountMigrationController::class, 'preview'])
        ->middleware('throttle:10,1')->name('settings.migration.preview');
    Route::post('/impostazioni/account/trasferimento', [AccountMigrationController::class, 'store'])
        ->middleware('throttle:10,1')->name('settings.migration.store');
    Route::delete('/impostazioni/account/trasferimento', [AccountMigrationController::class, 'destroy'])
        ->middleware('throttle:10,1')->name('settings.migration.destroy');
    Route::post('/impostazioni/account/alias', [AccountAliasController::class, 'store'])
        ->middleware('throttle:10,1')->name('settings.aliases.store');
    Route::delete('/impostazioni/account/alias', [AccountAliasController::class, 'destroy'])
        ->middleware('throttle:10,1')->name('settings.aliases.destroy');
    Route::put('/impostazioni/profilo', [SettingsController::class, 'updateProfile'])->name('settings.profile.update');
    Route::get('/impostazioni/account/elimina', [AccountDeletionController::class, 'confirm'])->name('settings.account.delete');
    Route::delete('/impostazioni/account', [AccountDeletionController::class, 'destroy'])
        ->middleware('throttle:5,1,delete-account:')->name('settings.account.destroy');
    Route::put('/impostazioni/account', [SettingsController::class, 'updateAccount'])->name('settings.account.update');
    Route::post('/impostazioni/notifiche-push', [PushSubscriptionController::class, 'store'])
        ->name('settings.push_subscriptions.store');
    Route::delete('/impostazioni/notifiche-push', [PushSubscriptionController::class, 'destroy'])
        ->name('settings.push_subscriptions.destroy');

    Route::get('/community/nuova', [CommunityController::class, 'create'])->name('communities.create');
    Route::post('/community', [CommunityController::class, 'store'])->name('communities.store');
    Route::get('/c/{community:slug}/impostazioni', [CommunityController::class, 'edit'])
        ->where('community', '[A-Za-z0-9_]+')
        ->name('communities.edit');
    Route::put('/c/{community:slug}', [CommunityController::class, 'update'])
        ->where('community', '[A-Za-z0-9_]+')
        ->name('communities.update');
    Route::post('/c/{community:slug}/iscriviti', [CommunityController::class, 'join'])->name('communities.join');
    Route::delete('/c/{community:slug}/iscriviti', [CommunityController::class, 'leave'])->name('communities.leave');
    Route::post('/c/{community:slug}/richieste/{follow}/accetta', [CommunityController::class, 'accept'])->name('communities.accept');
    Route::post('/c/{community:slug}/richieste/{follow}/rifiuta', [CommunityController::class, 'reject'])->name('communities.reject');
    Route::post('/c/{community:slug}/moderatori', [CommunityController::class, 'storeModerator'])->name('communities.moderators.store');
    Route::delete('/c/{community:slug}/moderatori/{user}', [CommunityController::class, 'destroyModerator'])->name('communities.moderators.destroy');

    Route::middleware('staff')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

        Route::get('/segnalazioni', [AdminReportController::class, 'index'])->name('reports.index');
        Route::get('/segnalazioni/{report}', [AdminReportController::class, 'show'])->name('reports.show');
        Route::post('/segnalazioni/{report}/revisionata', [AdminReportController::class, 'review'])->name('reports.review');
        Route::post('/segnalazioni/{report}/archiviata', [AdminReportController::class, 'dismiss'])->name('reports.dismiss');
        Route::post('/segnalazioni/{report}/azione', [AdminReportController::class, 'action'])->name('reports.action');

        Route::get('/utenti', [AdminUserController::class, 'index'])->name('users.index');
        Route::post('/utenti/{user}/sospendi', [AdminUserController::class, 'suspend'])->name('users.suspend');
        Route::post('/utenti/{user}/riattiva', [AdminUserController::class, 'unsuspend'])->name('users.unsuspend');
        Route::post('/utenti/{user}/disabilita', [AdminUserController::class, 'disable'])->name('users.disable');

        Route::middleware('admin')->group(function () {
            Route::get('/applicazioni', PostGeneratorController::class)->name('generators.index');

            Route::get('/utenti/{user}/elimina', [AccountDeletionController::class, 'confirm'])->name('users.delete');
            Route::delete('/utenti/{user}', [AccountDeletionController::class, 'destroy'])
                ->middleware('throttle:5,1,delete-account:')->name('users.destroy');
            Route::post('/utenti/{user}/promuovi-moderatore', [AdminUserController::class, 'promoteModerator'])->name('users.promote_moderator');
            Route::post('/utenti/{user}/rimuovi-moderatore', [AdminUserController::class, 'demoteModerator'])->name('users.demote_moderator');
            Route::post('/utenti/{user}/promuovi-admin', [AdminUserController::class, 'promoteAdmin'])->name('users.promote_admin');
            Route::post('/utenti/{user}/rimuovi-admin', [AdminUserController::class, 'demoteAdmin'])->name('users.demote_admin');

            Route::get('/object-storage', [ObjectStorageController::class, 'edit'])->name('object_storage.edit');
            Route::put('/object-storage', [ObjectStorageController::class, 'update'])->name('object_storage.update');
            Route::post('/object-storage/verifica', [ObjectStorageController::class, 'verify'])->middleware('throttle:6,1')->name('object_storage.verify');

            Route::get('/immagini', [ImageSettingsController::class, 'edit'])->name('images.edit');
            Route::put('/immagini', [ImageSettingsController::class, 'update'])->name('images.update');
            Route::get('/video', [VideoSettingsController::class, 'edit'])->name('video.edit');
            Route::put('/video', [VideoSettingsController::class, 'update'])->name('video.update');
            Route::get('/moderazione', [ModerationSettingsController::class, 'edit'])->name('moderation.edit');
            Route::put('/moderazione', [ModerationSettingsController::class, 'update'])->name('moderation.update');

            Route::get('/impostazioni', [AdminSettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/impostazioni', [AdminSettingsController::class, 'update'])->name('settings.update');

            Route::get('/aspetto', [AdminAppearanceController::class, 'edit'])->name('appearance.edit');
            Route::put('/aspetto', [AdminAppearanceController::class, 'update'])->name('appearance.update');
            Route::get('/aspetto/anteprima', [AdminAppearanceController::class, 'preview'])->name('appearance.preview');

            Route::get('/aggiornamenti', [AdminUpdateController::class, 'show'])->name('updates.show');
            Route::post('/aggiornamenti', [AdminUpdateController::class, 'apply'])->name('updates.apply');

            Route::get('/domini', [AdminDomainBlockController::class, 'index'])->name('domain_blocks.index');
            Route::post('/domini', [AdminDomainBlockController::class, 'store'])->name('domain_blocks.store');
            Route::delete('/domini/{domainBlock}', [AdminDomainBlockController::class, 'destroy'])->name('domain_blocks.destroy');

            Route::get('/relay', [AdminRelayController::class, 'index'])->name('relays.index');
            Route::post('/relay', [AdminRelayController::class, 'store'])->name('relays.store');
            Route::patch('/relay/{relay}', [AdminRelayController::class, 'update'])->name('relays.update');
            Route::post('/relay/{relay}/sottoscrivi', [AdminRelayController::class, 'subscribe'])->name('relays.subscribe');
            Route::delete('/relay/{relay}/sottoscrivi', [AdminRelayController::class, 'unsubscribe'])->name('relays.unsubscribe');
            Route::delete('/relay/{relay}', [AdminRelayController::class, 'destroy'])->name('relays.destroy');

            Route::get('/coda', [AdminQueueController::class, 'index'])->name('queue.index');
            Route::post('/coda/falliti/{uuid}/riprova', [AdminQueueController::class, 'retryFailed'])->name('queue.retry');
            Route::post('/coda/falliti/{uuid}/elimina', [AdminQueueController::class, 'forgetFailed'])->name('queue.forget');
            Route::post('/coda/falliti/riprova-tutti', [AdminQueueController::class, 'retryAllFailed'])->name('queue.retry_all');

            Route::get('/audit', [AdminAuditLogController::class, 'index'])->name('audit.index');

            Route::get('/database', [AdminDatabaseMaintenanceController::class, 'index'])->name('database.index');
            Route::put('/database/retention', [AdminDatabaseMaintenanceController::class, 'updateRetention'])->name('database.retention.update');
            Route::post('/database/statistiche/cache', [AdminDatabaseMaintenanceController::class, 'clearStatsCache'])->name('database.stats-cache.clear');
            Route::post('/database/pulisci', [AdminDatabaseMaintenanceController::class, 'purge'])->name('database.purge');
            Route::post('/database/sanity', [AdminDatabaseMaintenanceController::class, 'runSanity'])->name('database.sanity.run');
        });
    });
});

Route::get('/collezioni/{collection}', [ProfileController::class, 'collection'])->name('collections.show');
// Identificatore canonico di un post: HTML oppure, tramite content
// negotiation, l'oggetto ActivityStreams "Note"/"Tombstone".
Route::get('/posts/{post}', [PostController::class, 'show'])->name('posts.show');

Route::get('/eventi', [EventController::class, 'index'])->name('events.index');
Route::get('/eventi/passati', [EventController::class, 'archive'])->name('events.archive');
Route::get('/eventi/{event}', [EventController::class, 'show'])->name('events.show');
Route::get('/event-comments/{comment}', [EventCommentController::class, 'show'])->name('event-comments.show');

// Elenchi di chi ha reagito (stessa visibilita' del post). JSON per il
// dropdown sulla card, HTML senza JavaScript.
Route::get('/posts/{post}/piace-a', [PostReactionController::class, 'likes'])
    ->middleware('throttle:60,1')
    ->name('posts.likes');
Route::get('/posts/{post}/condiviso-da', [PostReactionController::class, 'announces'])
    ->middleware('throttle:60,1')
    ->name('posts.announces');

// Identificatore canonico di un commento (redirect al permalink sul post per
// i browser, oggetto "Note" con "inReplyTo" per i client ActivityPub).
Route::get('/comments/{comment}', [CommentController::class, 'show'])->name('comments.show');

Route::get('/tendenze', [HashtagController::class, 'index'])->name('hashtags.index');
Route::get('/tag/{name}', [HashtagController::class, 'show'])->name('hashtags.show');

Route::get('/community', [CommunityController::class, 'index'])->name('communities.index');
Route::get('/c/{community:slug}', [CommunityController::class, 'show'])
    ->where('community', '[A-Za-z0-9_]+')
    ->name('communities.show');
Route::get('/c/{community:slug}/membri', [CommunityController::class, 'members'])
    ->where('community', '[A-Za-z0-9_]+')
    ->name('communities.members');

// Identificatore canonico dell'Actor locale (Person HTML / Group redirect o AP).
Route::get('/@{username}', [ProfileController::class, 'show'])
    ->where('username', '[A-Za-z0-9_]+')
    ->name('profile.show');

// Elenchi follower/seguiti e rullino fotografico di un profilo locale Person.
Route::get('/@{user:username}/follower', [ProfileController::class, 'followers'])->name('profile.followers');
Route::get('/@{user:username}/seguiti', [ProfileController::class, 'following'])->name('profile.following');
Route::get('/@{username}/collezioni', [ProfileController::class, 'collections'])
    ->where('username', '[A-Za-z0-9_]+')->name('profile.collections');
Route::get('/@{username}/foto', [ProfileController::class, 'photos'])
    ->where('username', '[A-Za-z0-9_]+')
    ->name('profile.photos');
Route::get('/@{username}/eventi', [ProfileController::class, 'events'])
    ->where('username', '[A-Za-z0-9_]+')
    ->name('profile.events');
Route::middleware('auth')->get('/@{username}/attivita', [ProfileController::class, 'activity'])
    ->where('username', '[A-Za-z0-9_]+')
    ->name('profile.activity');

// Pagina profilo di comodo per un Actor remoto in cache locale (mai un
// identificatore ActivityPub: reindirizza al profilo locale se l'id
// corrisponde in realta' a un attore di questa istanza).
Route::middleware('auth')->group(function () {
    Route::get('/attori/{actor}', [ActorProfileController::class, 'show'])->name('actors.show');
    Route::get('/attori/{actor}/follower', [ActorProfileController::class, 'followers'])->name('actors.followers');
    Route::get('/attori/{actor}/seguiti', [ActorProfileController::class, 'following'])->name('actors.following');
    Route::get('/attori/{actor}/fissati', [ActorProfileController::class, 'featured'])->name('actors.featured');
    Route::get('/attori/{actor}/collezioni', [ActorProfileController::class, 'collections'])->name('actors.collections');
    Route::get('/attori/{actor}/collezioni/{collection}', [ActorProfileController::class, 'collection'])->name('actors.collection');
    Route::get('/attori/{actor}/foto', [ActorProfileController::class, 'photos'])->name('actors.photos');
    Route::get('/attori/{actor}/eventi', [ActorProfileController::class, 'events'])->name('actors.events');
    Route::get('/attori/{actor}/attivita', [ActorProfileController::class, 'activity'])->name('actors.activity');
});

// URL alternativo, non canonico: redirect permanente verso "/@{username}".
Route::get('/users/{username}', [ProfileController::class, 'redirectLegacy'])
    ->where('username', '[A-Za-z0-9_]+')
    ->name('profile.redirect');
