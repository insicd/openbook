<?php

namespace App\Http\Resources\Rest\V1;

use App\Application\Services\InstanceSettings;
use App\Application\Services\InstanceUploadLimits;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InstanceResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        /** @var InstanceSettings $settings */
        $settings = $this->resource;
        $baseUrl = rtrim((string) config('app.url'), '/');
        $data = [
            'instanceName' => $settings->siteName(),
            'instanceSoftware' => 'OpenBook',
            'instanceVersion' => (string) config('openbook.version'),
            'instanceDomain' => (string) config('openbook.domain'),
            'instanceUrl' => $baseUrl,
            'instanceDescription' => $settings->siteDescription(),
            ...app(InstanceUploadLimits::class)->forInstance($settings),
        ];
        $email = $settings->contactEmail();
        if ($email !== '') {
            $data['instanceContactEmail'] = $email;
        }
        $contact = $settings->contactAccount();
        if ($contact?->actor && PersonResource::statusFor($contact->actor) === 'active') {
            $contact->actor->setRelation('user', $contact);
            $data['instanceContactPerson'] = new PersonReferenceResource($contact->actor);
        }
        if (trim($settings->privacyPolicy()) !== '') {
            $data['instancePrivacyPolicyUrl'] = $baseUrl.route('instance.privacy', absolute: false);
        }
        if (trim($settings->instanceRules()) !== '') {
            $data['instanceRulesUrl'] = $baseUrl.route('instance.rules', absolute: false);
        }
        $icon = $settings->androidIconUrl(512);
        if ($icon !== null) {
            $data['instanceIcon'] = (string) UriResolver::resolve(new Uri($baseUrl.'/'), new Uri($icon));
        }

        return $data;
    }
}
