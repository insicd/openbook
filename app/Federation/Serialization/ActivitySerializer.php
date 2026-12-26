<?php

namespace App\Federation\Serialization;

use App\Domain\Comments\Comment;
use App\Domain\Events\Event;
use App\Domain\Events\EventComment;
use App\Domain\Events\EventParticipation;
use App\Domain\Posts\Post;
use App\Domain\Reactions\Announce;
use App\Domain\Reactions\Like;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Federation\Actors\LocalActorUrls;
use App\Federation\Delivery\CommentAudience;
use Illuminate\Support\Str;

/**
 * Costruisce le attivita' ActivityStreams che Openbook invia verso altri
 * server (Fase 4): Follow/Accept/Reject/Undo per il grafo sociale,
 * Create/Update/Delete per post e commenti, Like/Announce/Undo per le reazioni.
 *
 * Gli identificatori delle attivita' referenziate da Accept/Reject/Undo
 * derivano dalla riga di dominio che le origina (id della riga in "follows"/"likes"/"announces",
 * oppure identificatore del post/commento), cosi' da non dover introdurre
 * una tabella "activities" separata solo per assegnare un id univoco:
 * qualunque server ricevente puo' comunque referenziarle in un successivo
 * Accept/Reject/Undo.
 */
final class ActivitySerializer
{
    private const CONTEXT = 'https://www.w3.org/ns/activitystreams';

    /** @return array<string, mixed> */
    public static function deleteActor(Actor $actor): array
    {
        $uri = $actor->activityPubId();

        return [
            '@context' => self::CONTEXT,
            'id' => $uri.'/deletes/'.Str::uuid(),
            'type' => 'Delete',
            'actor' => $uri,
            'object' => $uri,
            'to' => [self::CONTEXT.'#Public'],
        ];
    }

    /** @return array<string, mixed> */
    public static function move(Actor $source, Actor $target): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => $source->activityPubId().'/moves/'.Str::uuid(),
            'type' => 'Move',
            'actor' => $source->activityPubId(),
            'object' => $source->activityPubId(),
            'target' => $target->activityPubId(),
            'to' => [$source->activityPubId().'/followers'],
        ];
    }

    public static function block(Actor $source, Actor $target, string $uri, bool $enabled): array
    {
        $block = ['id' => $uri, 'type' => 'Block', 'actor' => $source->activityPubId(), 'object' => $target->activityPubId()];

        return ['@context' => self::CONTEXT] + ($enabled ? $block : [
            'id' => $uri.'/undo', 'type' => 'Undo', 'actor' => $source->activityPubId(), 'object' => $block,
        ]);
    }

    public static function followActivityUri(Follow $follow): string
    {
        return url("/activities/follows/{$follow->id}");
    }

    /**
     * @return array<string, mixed>
     */
    public static function follow(Follow $follow, ?string $activityId = null): array
    {
        // "to" allineato a Lemmy / FEP-1b12: molti Group lo usano per
        // indirizzare la richiesta; se assente restano comunque validi.
        return self::followPayload($follow, $activityId ?? self::followActivityUri($follow));
    }

    public static function followNotifyUpdateUri(Follow $follow): string
    {
        return self::followActivityUri($follow).'/notifiche/'.now()->getTimestampMs();
    }

    /**
     * @return array<string, mixed>
     */
    public static function accept(Follow $follow): array
    {
        // "to" allineato a Lemmy / FEP-1b12: senza destinatario esplicito
        // molte istanze (soprattutto Lemmy) ignorano l'Accept e la join
        // resta "in attesa" sul lato remoto.
        return [
            '@context' => self::CONTEXT,
            'id' => self::followActivityUri($follow).'/accetta',
            'type' => 'Accept',
            'actor' => $follow->following->activityPubId(),
            'object' => self::embeddedFollow($follow),
            'to' => [$follow->follower->activityPubId()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function reject(Follow $follow): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => self::followActivityUri($follow).'/rifiuta',
            'type' => 'Reject',
            'actor' => $follow->following->activityPubId(),
            'object' => self::embeddedFollow($follow),
            'to' => [$follow->follower->activityPubId()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function undoFollow(Follow $follow): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => self::followActivityUri($follow).'/annulla',
            'type' => 'Undo',
            'actor' => $follow->follower->activityPubId(),
            'object' => self::follow($follow),
        ];
    }

    /**
     * Rappresentazione del Follow originale usata come "object" di Accept e
     * Reject: se la riga e' nata da una richiesta remota in ingresso, usa
     * l'id dell'attivita' cosi' come ricevuta (necessario perche' il
     * richiedente possa far corrispondere la risposta), altrimenti (caso
     * teorico: accettazione manuale di un follow locale-locale mai federato)
     * ricade sull'id derivato.
     *
     * @return array<string, mixed>
     */
    private static function embeddedFollow(Follow $follow): array
    {
        return self::followPayload(
            $follow,
            $follow->remote_activity_uri ?? self::followActivityUri($follow),
            withContext: false,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function followPayload(Follow $follow, string $id, bool $withContext = true): array
    {
        $payload = [
            'id' => $id,
            'type' => 'Follow',
            'actor' => $follow->follower->activityPubId(),
            'object' => $follow->following->activityPubId(),
            'to' => [$follow->following->activityPubId()],
            'notify' => (bool) $follow->notify,
        ];

        if ($withContext) {
            $payload = ['@context' => self::CONTEXT] + $payload;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public static function like(Like $like, Post|Comment|Event|EventComment $target): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => url("/activities/likes/{$like->id}"),
            'type' => 'Like',
            'actor' => $like->actor->activityPubId(),
            'object' => match (true) {
                $target instanceof Event, $target instanceof EventComment => $target->uri,
                default => NoteSerializer::uriFor($target),
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function undoLike(Like $like, Post|Comment|Event|EventComment $target): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => url("/activities/likes/{$like->id}/annulla"),
            'type' => 'Undo',
            'actor' => $like->actor->activityPubId(),
            'object' => self::like($like, $target),
        ];
    }

    public static function eventJoinActivityUri(EventParticipation $participation): string
    {
        return url("/activities/event-joins/{$participation->id}");
    }

    /** @return array<string, mixed> */
    public static function joinEvent(EventParticipation $participation): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => $participation->activity_uri ?: self::eventJoinActivityUri($participation),
            'type' => 'Join',
            'actor' => $participation->actor->activityPubId(),
            'object' => $participation->event->uri,
            'to' => [$participation->event->actor->activityPubId()],
        ];
    }

    /** @return array<string, mixed> */
    public static function undoJoinEvent(EventParticipation $participation): array
    {
        $joinUri = $participation->activity_uri ?: self::eventJoinActivityUri($participation);

        return [
            '@context' => self::CONTEXT,
            'id' => $joinUri.'/annulla',
            'type' => 'Undo',
            'actor' => $participation->actor->activityPubId(),
            'object' => self::joinEvent($participation),
            'to' => [$participation->event->actor->activityPubId()],
        ];
    }

    /** @return array<string, mixed> */
    public static function leaveEvent(EventParticipation $participation): array
    {
        $joinUri = $participation->activity_uri ?: self::eventJoinActivityUri($participation);

        return [
            '@context' => self::CONTEXT,
            'id' => $joinUri.'/lascia',
            'type' => 'Leave',
            'actor' => $participation->actor->activityPubId(),
            'object' => $participation->event->uri,
            'to' => [$participation->event->actor->activityPubId()],
        ];
    }

    /** @return array<string, mixed> */
    public static function acceptEventJoin(EventParticipation $participation): array
    {
        return self::eventJoinResponse($participation, 'Accept', 'accetta');
    }

    /** @return array<string, mixed> */
    public static function rejectEventJoin(EventParticipation $participation): array
    {
        return self::eventJoinResponse($participation, 'Reject', 'rifiuta');
    }

    /** @return array<string, mixed> */
    private static function eventJoinResponse(EventParticipation $participation, string $type, string $suffix): array
    {
        $participation->loadMissing('actor', 'event.actor');
        $join = [
            'id' => $participation->activity_uri,
            'type' => 'Join',
            'actor' => $participation->actor->activityPubId(),
            'object' => $participation->event->uri,
            'to' => [$participation->event->actor->activityPubId()],
        ];

        return [
            '@context' => self::CONTEXT,
            'id' => $participation->event->uri.'/partecipazioni/'.$participation->id.'/'.$suffix,
            'type' => $type,
            'actor' => $participation->event->actor->activityPubId(),
            'object' => $join,
            'to' => [$participation->actor->activityPubId()],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function announce(Announce $announce, Post $post): array
    {
        $sharer = $announce->actor;
        $post->loadMissing('community.actor', 'actor');

        $object = $post->actor?->isFeed()
            ? NoteSerializer::forPost($post)
            : NoteSerializer::uriFor($post);

        if ($post->community?->is_private) {
            $followersUri = $sharer->isLocal()
                ? LocalActorUrls::forUsername($sharer->preferred_username, $sharer->isGroup())['followers']
                : $sharer->endpoints?->followers;

            return [
                '@context' => self::CONTEXT,
                'id' => url("/activities/announces/{$announce->id}"),
                'type' => 'Announce',
                'actor' => $sharer->activityPubId(),
                'published' => $announce->created_at->toAtomString(),
                'to' => array_values(array_filter([$followersUri])),
                'cc' => array_values(array_filter([
                    $post->actor->activityPubId(),
                    $post->community->actor?->activityPubId(),
                ])),
                'object' => $object,
            ];
        }

        return [
            '@context' => self::CONTEXT,
            'id' => url("/activities/announces/{$announce->id}"),
            'type' => 'Announce',
            'actor' => $sharer->activityPubId(),
            'published' => $announce->created_at->toAtomString(),
            'to' => [NoteSerializer::PUBLIC_STREAM],
            'cc' => array_values(array_unique(array_filter([
                $sharer->isLocal()
                    ? LocalActorUrls::forUsername($sharer->preferred_username, $sharer->isGroup())['followers']
                    : $sharer->endpoints?->followers,
                $post->actor->activityPubId(),
            ]))),
            'object' => $object,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function undoAnnounce(Announce $announce, Post $post): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => url("/activities/announces/{$announce->id}/annulla"),
            'type' => 'Undo',
            'actor' => $announce->actor->activityPubId(),
            'object' => self::announce($announce, $post),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function create(Post|Comment|Event|EventComment $object, ?CommentAudience $commentAudience = null): array
    {
        if ($object instanceof Event) {
            $event = EventSerializer::serialize($object);

            return [
                '@context' => self::CONTEXT,
                'id' => $event['id'].'/attivita',
                'type' => 'Create',
                'actor' => $event['attributedTo'],
                'published' => $event['published'],
                'to' => $event['to'] ?? [],
                'cc' => $event['cc'] ?? [],
                'object' => $event,
            ];
        }

        if ($object instanceof EventComment) {
            $note = EventCommentSerializer::serialize($object);

            return self::activityForNote('Create', $note);
        }

        $note = $object instanceof Post ? NoteSerializer::forPost($object) : NoteSerializer::forComment($object, $commentAudience);

        return [
            '@context' => self::CONTEXT,
            'id' => $note['id'].'/attivita',
            'type' => 'Create',
            'actor' => $note['attributedTo'],
            'published' => $note['published'],
            'to' => $note['to'] ?? [],
            'cc' => $note['cc'] ?? [],
            'object' => $note,
        ];
    }

    /**
     * Aggiornamento di un post o commento locale: stesso object Note del
     * Create (stesso id canonico), con "updated" se {@see Post::wasEdited()}.
     * L'id dell'attivita' include un timestamp, come {@see updateActor()},
     * perche' ogni modifica e' un evento distinto e non esiste una riga
     * dedicata da cui derivare un id stabile.
     *
     * @return array<string, mixed>
     */
    public static function update(Post|Comment|Event|EventComment $object, ?CommentAudience $commentAudience = null): array
    {
        if ($object instanceof Event) {
            $event = EventSerializer::serialize($object);

            return [
                '@context' => self::CONTEXT,
                'id' => $event['id'].'/aggiornamenti/'.now()->getTimestampMs(),
                'type' => 'Update',
                'actor' => $event['attributedTo'],
                'published' => $event['updated'] ?? $event['published'],
                'to' => $event['to'] ?? [],
                'cc' => $event['cc'] ?? [],
                'object' => $event,
            ];
        }

        if ($object instanceof EventComment) {
            $note = EventCommentSerializer::serialize($object);

            return self::activityForNote('Update', $note);
        }

        $note = $object instanceof Post ? NoteSerializer::forPost($object) : NoteSerializer::forComment($object, $commentAudience);

        return [
            '@context' => self::CONTEXT,
            'id' => $note['id'].'/aggiornamenti/'.now()->getTimestampMs(),
            'type' => 'Update',
            'actor' => $note['attributedTo'],
            'published' => $note['updated'] ?? $note['published'],
            'to' => $note['to'] ?? [],
            'cc' => $note['cc'] ?? [],
            'object' => $note,
        ];
    }

    /**
     * Notifica un cambio al profilo pubblico di un Actor locale (nome,
     * biografia, link, avatar, copertina, account protetto): l'"object" e'
     * lo stesso documento Person completo restituito dall'endpoint canonico
     * dell'Actor, cosi' chi riceve puo' applicarlo direttamente senza dover
     * rifare una richiesta HTTP aggiuntiva. A differenza di Follow/Like/
     * Announce non esiste una riga di dominio dedicata da cui derivare un id
     * stabile, quindi ne viene generato uno nuovo a ogni chiamata: non serve
     * essere referenziabile da un successivo Accept/Undo come per le altre
     * attivita'.
     *
     * @return array<string, mixed>
     */
    public static function updateActor(Actor $actor): array
    {
        $object = ActorSerializer::serialize($actor);

        return [
            '@context' => self::CONTEXT,
            'id' => $object['id'].'/aggiornamenti/'.now()->getTimestampMs(),
            'type' => 'Update',
            'actor' => $object['id'],
            'to' => [NoteSerializer::PUBLIC_STREAM],
            'object' => $object,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function delete(Post|Comment|Event|EventComment $object, ?CommentAudience $commentAudience = null): array
    {
        $tombstone = match (true) {
            $object instanceof Event => EventSerializer::tombstone($object),
            $object instanceof EventComment => EventCommentSerializer::tombstone($object),
            $object instanceof Post => NoteSerializer::tombstoneForPost($object),
            default => NoteSerializer::tombstoneForComment($object),
        };

        $audience = $object instanceof Comment ? ($commentAudience ?? CommentAudience::forComment($object)) : null;

        return [
            '@context' => self::CONTEXT,
            'id' => $tombstone['id'].'/elimina',
            'type' => 'Delete',
            'actor' => $object->actor->activityPubId(),
            'to' => $audience?->to ?? [NoteSerializer::PUBLIC_STREAM],
            'cc' => $audience?->cc ?? [],
            'object' => $tombstone,
        ];
    }

    /** @param array<string, mixed> $note @return array<string, mixed> */
    private static function activityForNote(string $type, array $note): array
    {
        return [
            '@context' => self::CONTEXT,
            'id' => $note['id'].($type === 'Create' ? '/attivita' : '/aggiornamenti/'.now()->getTimestampMs()),
            'type' => $type,
            'actor' => $note['attributedTo'],
            'published' => $note['updated'] ?? $note['published'],
            'to' => $note['to'] ?? [],
            'cc' => $note['cc'] ?? [],
            'object' => $note,
        ];
    }
}
