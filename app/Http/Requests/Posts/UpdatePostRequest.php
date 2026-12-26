<?php

namespace App\Http\Requests\Posts;

use App\Domain\Posts\Post;
use App\Domain\Posts\PostLanguage;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

class UpdatePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        $post = $this->route('post');

        return $post instanceof Post && $this->user()?->can('update', $post) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $maxAttachments = (int) config('openbook.media.max_attachments_per_post');
        $maxKb = (int) config('openbook.media.max_size_kb');
        $allowedMimes = implode(',', (array) config('openbook.media.allowed_mime_types'));

        $post = $this->route('post');
        $existing = $post instanceof Post ? $post->media()->count() : 0;
        $maxNew = max(0, $maxAttachments - $existing);

        return [
            'poll' => ['prohibited'],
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
            'images' => ['nullable', 'array', 'max:'.$maxNew],
            'images.*' => ['file', 'mimetypes:'.$allowedMimes, 'max:'.$maxKb],
            'alt_texts' => ['nullable', 'array'],
            'alt_texts.*' => ['nullable', 'string', 'max:1000'],
            'location_id' => ['nullable', 'required_with:location_label', 'integer', 'exists:geo_cities,geoname_id'],
            'location_label' => ['nullable', 'string', 'max:600'],
        ];
    }

    /**
     * Dopo un invio dal modal, gli errori devono atterrare sulla pagina
     * di modifica (stesso composer), non sul composer "nuovo post" della
     * pagina di partenza.
     */
    protected function failedValidation(Validator $validator): void
    {
        $post = $this->route('post');

        if ($post instanceof Post) {
            throw (new ValidationException($validator))
                ->errorBag($this->errorBag)
                ->redirectTo(route('posts.edit', $post));
        }

        parent::failedValidation($validator);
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
            'location_id' => 'posizione',
        ];
    }
}
