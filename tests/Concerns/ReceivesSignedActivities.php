<?php

namespace Tests\Concerns;

use App\Federation\Actors\Actor;
use App\Federation\Inbox\InboxItem;
use App\Infrastructure\Security\HttpSignatureSigner;
use App\Infrastructure\Security\RsaKeyPairGenerator;
use App\Jobs\Federation\ProcessInboxActivityJob;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

trait ReceivesSignedActivities
{
    private function receiveSigned(array $activity, Actor $signer, string $path = '/inbox', bool $includeId = true, bool $process = true): InboxItem
    {
        $key = (new RsaKeyPairGenerator)->generate(2048);
        $signer->key()->update(['public_key' => $key->publicKey]);
        if ($includeId) {
            $activity += ['id' => $signer->uri.'/activities/'.Str::uuid()];
        }
        $body = json_encode($activity, JSON_THROW_ON_ERROR);
        $date = now()->toRfc7231String();
        $digest = HttpSignatureSigner::digest($body);
        $signature = (new HttpSignatureSigner)->sign('POST', $path, [
            'host' => parse_url(url('/'), PHP_URL_HOST), 'date' => $date, 'digest' => $digest,
        ], $signer->uri.'#main-key', $key->privateKey, ['(request-target)', 'host', 'date', 'digest']);

        $this->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/activity+json',
            'HTTP_DATE' => $date, 'HTTP_DIGEST' => $digest, 'HTTP_SIGNATURE' => $signature], $body)->assertAccepted();
        $job = Queue::pushed(ProcessInboxActivityJob::class)->last();
        if ($process) {
            app()->call([$job, 'handle']);
        }

        return InboxItem::query()->findOrFail($job->inboxItemId);
    }
}
