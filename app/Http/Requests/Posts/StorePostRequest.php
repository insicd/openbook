<?php

namespace App\Http\Requests\Posts;

use App\Application\Services\RemoteInteractionGuard;
use App\Domain\Polls\LocalPollDefinition;
use App\Domain\Posts\Post;
use App\Domain\Posts\PostLanguage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StorePostRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $options = $this->input('poll.options');
        if ($this->boolean('poll_composer') && is_array($options)
            && collect($options)->every(fn ($value): bool => $value === null || (is_string($value) && trim($value) === ''))) {
            $this->merge(['poll' => null]);
        }
    }

    public function messages(): array
    {
        return LocalPollDefinition::messages();
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxAttachments = (int) config('openbook.media.max_attachments_per_post');

        return array_merge(LocalPollDefinition::rules(), [
            'title' => ['nullable', 'string', 'max:255'],
            'sensitive' => ['sometimes', 'boolean'],
            'content_warning' => ['nullable', 'string', 'max:255', 'prohibited_if:sensitive,0,false'],
            'body' => ['required', 'string', 'max:'.(int) config('openbook.posts.max_length')],
            'visibility' => ['required', 'in:'.implode(',', [
                Post::VISIBILITY_PUBLIC,
                Post::VISIBILITY_UNLISTED,
                Post::VISIBILITY_FOLLOWERS,
                Post::VISIBILITY_DIRECT,
            ])],
            'language' => ['nullable', 'string', 'max:'.PostLanguage::MAX_LENGTH],
            'images' => ['nullable', 'array', 'max:'.$maxAttachments],
            'images.*' => AttachmentRules::file(),
            'alt_texts' => ['nullable', 'array'],
            'alt_texts.*' => ['nullable', 'string', 'max:1000'],
            'quoted_post_id' => ['nullable', 'uuid'],
            'community_id' => ['nullable', 'uuid', 'exists:communities,id'],
            'addressed_group_actor_id' => ['nullable', 'uuid', 'exists:actors,id'],
            'location_id' => ['nullable', 'required_with:location_label', 'integer', 'exists:geo_cities,geoname_id'],
            'location_label' => ['nullable', 'string', 'max:600'],
        ]);
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $communityId = $this->input('community_id');
            $addressedGroupId = $this->input('addressed_group_actor_id');

            if (filled($communityId) && filled($addressedGroupId)) {
                $validator->errors()->add(
                    'addressed_group_actor_id',
                    __('openbook.communities.errors.addressed_and_local'),
                );
            }

            $quotedId = $this->input('quoted_post_id');

            if (blank($quotedId) || $validator->errors()->has('quoted_post_id')) {
                return;
            }

            $quoted = Post::find($quotedId);
            RemoteInteractionGuard::assertAllowed($this->user()->actor, $quoted?->actor);
            if (! $quoted?->isQuotable()) {
                $validator->errors()->add('quoted_post_id', __('openbook.composer.quote_unavailable'));
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'body' => 'testo del post',
            'title' => 'titolo',
            'sensitive' => __('openbook.composer.cw_label'),
            'content_warning' => __('openbook.composer.cw_reason'),
            'images' => 'allegati',
            'images.*' => 'allegato',
            'quoted_post_id' => 'post citato',
            'location_id' => 'posizione',
        ];
    }
}
