<?php

namespace App\Federation\Serialization;

use App\Federation\Actors\Actor;
use App\Federation\Quotes\QuoteAuthorization;

final class QuoteSerializer
{
    public const RESPONSE_PATH = '/activities/quote-responses/';

    private const GTS = 'https://gotosocial.org/ns#';

    private const FEP = 'https://w3id.org/fep/044f#';

    public const POLICY_CONTEXT = [
        'interactionPolicy' => self::GTS.'interactionPolicy',
        'canQuote' => self::GTS.'canQuote',
        'automaticApproval' => ['@id' => self::GTS.'automaticApproval', '@type' => '@id'],
    ];

    public static function authorization(QuoteAuthorization $grant): array
    {
        return [
            '@context' => ['https://www.w3.org/ns/activitystreams', [
                'QuoteAuthorization' => self::FEP.'QuoteAuthorization',
                'interactingObject' => ['@id' => self::GTS.'interactingObject', '@type' => '@id'],
                'interactionTarget' => ['@id' => self::GTS.'interactionTarget', '@type' => '@id'],
            ]],
            'type' => 'QuoteAuthorization',
            'id' => $grant->uri(),
            'attributedTo' => $grant->post->actor->activityPubId(),
            'interactionTarget' => NoteSerializer::postUri($grant->post),
            'interactingObject' => $grant->quote_uri,
        ];
    }

    public static function response(Actor $author, Actor $requester, string $requestUri, ?QuoteAuthorization $grant): array
    {
        $response = [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => url(self::RESPONSE_PATH.hash('sha256', $requestUri)),
            'type' => $grant ? 'Accept' : 'Reject',
            'actor' => $author->activityPubId(),
            'object' => $requestUri,
            'to' => [$requester->uri],
        ];
        if ($grant !== null) {
            $response['result'] = $grant->uri();
        }

        return $response;
    }

    public static function revoke(QuoteAuthorization $grant): array
    {
        return [
            '@context' => 'https://www.w3.org/ns/activitystreams',
            'id' => $grant->uri().'#delete',
            'type' => 'Delete',
            'actor' => $grant->post->actor->activityPubId(),
            'object' => $grant->uri(),
            'to' => [$grant->requester->uri],
        ];
    }
}
