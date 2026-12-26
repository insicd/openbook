<?php

namespace App\Http\Requests\Rest\V1;

use App\Application\Services\NearestCityFinder;
use App\Domain\Posts\Post;
use App\Domain\Posts\PostGenerator;
use App\Http\Controllers\Concerns\ValidatesRestInput;
use App\Http\Requests\Posts\AttachmentRules;
use App\Infrastructure\Media\PhotoExif;
use Illuminate\Contracts\Validation\Validator as ValidatorContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StorePostRequest extends FormRequest
{
    use ValidatesRestInput;

    public const CONTENT_WARNING_RULES = [
        'postCW' => ['sometimes', 'required', 'boolean:strict'],
        'postCWText' => ['nullable', 'string', 'max:255', 'prohibited_if:postCW,false'],
    ];

    private array $postData = [];

    private \stdClass $payload;

    private bool $multipart = false;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->multipart = strtolower(trim((string) strtok($this->header('Content-Type', ''), ';'))) === 'multipart/form-data';
        abort_unless($this->isJson() || $this->multipart, 415);
        $json = $this->multipart ? $this->input('post') : $this->getContent();
        if (! is_string($json)) {
            $this->invalid(['post' => ['The post part must contain a JSON object.']]);
        }
        try {
            $payload = json_decode($json, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            abort(400);
        }
        if (! $payload instanceof \stdClass) {
            $this->invalid(['body' => ['The post must be a JSON object.']]);
        }
        $this->payload = $payload;
        if (! $this->multipart) {
            $this->postData = $this->json()->all();

            return;
        }

        $this->postData = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        // The multipart JSON part bypasses Laravel's string normalization.
        if (is_string($this->postData['postCWText'] ?? null)) {
            $warning = Str::trim($this->postData['postCWText']);
            $this->postData['postCWText'] = $warning === '' ? null : $warning;
        }
        if (is_array($this->postData['postGenerator'] ?? null)) {
            $this->postData['postGenerator'] = array_map(
                static fn ($value) => is_string($value) ? Str::trim($value) : $value,
                $this->postData['postGenerator']
            );
        }
    }

    public function validationData(): array
    {
        return $this->postData;
    }

    public function rules(): array
    {
        $withAttachments = $this->multipart && is_array($this->payload->postAttachments ?? null)
            && count($this->payload->postAttachments) > 0;
        $rules = [
            ...self::CONTENT_WARNING_RULES,
            'postContent' => [$withAttachments ? 'present' : 'required', 'string',
                'regex:/\S/u',
                'max:'.(int) config('openbook.posts.max_length')],
            'postVisibility' => ['required', 'string', Rule::in([Post::VISIBILITY_PUBLIC, Post::VISIBILITY_UNLISTED, Post::VISIBILITY_FOLLOWERS])],
            'postQuotedPostId' => ['sometimes', 'bail', 'required', 'uuid', function ($attribute, $value, $fail): void {
                if (! Post::find($value)?->isQuotable()) {
                    $fail('The quoted post is unavailable.');
                }
            }],
            'postGenerator' => ['sometimes', 'array'],
            'postGenerator.name' => ['nullable', 'string', 'max:'.PostGenerator::NAME_LIMIT],
            'postGenerator.platform' => ['nullable', 'string', 'max:'.PostGenerator::PLATFORM_LIMIT],
            'postGenerator.version' => ['nullable', 'string', 'max:'.PostGenerator::VERSION_LIMIT],
            'postAttributes' => ['sometimes', 'array'],
            'postAttributes.postLocation' => ['sometimes', 'array', 'required_array_keys:locationLatitude,locationLongitude'],
            'postAttributes.postLocation.locationLatitude' => ['required_with:postAttributes.postLocation', 'numeric:strict', 'between:-90,90'],
            'postAttributes.postLocation.locationLongitude' => ['required_with:postAttributes.postLocation', 'numeric:strict', 'between:-180,180'],
        ];
        if ($this->multipart) {
            $rules += [
                'postAttachments' => ['sometimes', 'array', 'list', 'max:'.(int) config('openbook.media.max_attachments_per_post')],
                'postAttachments.*' => ['required', 'array'],
                'postAttachments.*.filePart' => ['required', 'string', 'regex:/^[A-Za-z][A-Za-z0-9]{0,63}$/D', 'not_in:post', 'distinct:strict'],
                'postAttachments.*.mediaAltText' => ['nullable', 'string', 'max:1000'],
                'postAttachments.*.mediaExif' => ['sometimes', 'array'],
            ];
            foreach (array_keys(PhotoExif::TAGS) as $field) {
                $rules['postAttachments.*.mediaExif.'.$field] = [
                    'bail', 'sometimes', 'required', 'string', 'max:'.PhotoExif::MAX_LENGTH, 'not_regex:'.PhotoExif::UNSAFE_TEXT,
                ];
            }
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $content = $this->postData['postContent'] ?? null;
            if (is_string($content) && $content !== '' && ! preg_match('/\S/u', $content)) {
                $validator->errors()->add('postContent', 'The text must not consist only of whitespace.');
            }
            foreach ([
                'postGenerator' => $this->payload->postGenerator ?? null,
                'postAttributes' => $this->payload->postAttributes ?? null,
                'postAttributes.postLocation' => $this->payload->postAttributes->postLocation ?? null] as $field => $value) {
                if ($value !== null && ! $value instanceof \stdClass) {
                    $validator->errors()->add($field, 'This field must be a JSON object.');
                }
            }
            if (! $this->multipart) {
                return;
            }
            $attachments = $this->payload->postAttachments ?? [];
            if (! is_array($attachments)) {
                $validator->errors()->add('postAttachments', 'Attachments must be a JSON array.');

                return;
            }
            foreach ($attachments as $index => $attachment) {
                $field = 'postAttachments.'.$index;
                if (! $attachment instanceof \stdClass) {
                    $validator->errors()->add($field, 'Each attachment must be a JSON object.');

                    continue;
                }
                if (isset($attachment->mediaExif) && ! $attachment->mediaExif instanceof \stdClass) {
                    $validator->errors()->add($field.'.mediaExif', 'Camera details must be a JSON object.');
                }
                $name = $attachment->filePart ?? null;
                if (! is_string($name) || ! preg_match('/^[A-Za-z][A-Za-z0-9]{0,63}$/D', $name) || $name === 'post') {
                    continue;
                }
                $file = $this->allFiles()[$name] ?? null;
                // Validate under the public field path, without accepting file data in JSON.
                $fileValidator = validator(['file' => $file], ['file' => ['required', ...AttachmentRules::file()]]);
                foreach ($fileValidator->errors()->all() as $error) {
                    $validator->errors()->add($field.'.filePart', $error);
                }
            }
        });
    }

    /** Map only validated public inputs to the existing publication pipeline. */
    public function publicationData(NearestCityFinder $cities): array
    {
        $values = $this->validated();
        $coordinates = $values['postAttributes']['postLocation'] ?? null;
        $city = null;
        if ($coordinates !== null) {
            $city = $cities->find((float) $coordinates['locationLatitude'], (float) $coordinates['locationLongitude']);
        }
        $files = [];
        $altTexts = [];
        $exif = [];
        foreach ($values['postAttachments'] ?? [] as $attachment) {
            $files[] = $this->allFiles()[$attachment['filePart']];
            $exif[] = $attachment['mediaExif'] ?? [];
            $altTexts[] = ($attachment['mediaAltText'] ?? '') === '' ? null : $attachment['mediaAltText'];
        }

        return ['body' => $values['postContent'], 'visibility' => $values['postVisibility'],
            'sensitive' => $values['postCW'] ?? false,
            'content_warning' => $values['postCWText'] ?? null,
            'quoted_post_id' => $values['postQuotedPostId'] ?? null,
            'generator' => $values['postGenerator'] ?? null,
            'images' => $files, 'alt_texts' => $altTexts, 'exif_overrides' => $exif, 'location_id' => $city?->geoname_id];
    }

    protected function failedValidation(ValidatorContract $validator): void
    {
        $this->invalid($validator->errors()->toArray());
    }
}
