<?php

namespace App\Http\Requests\Messages;

use App\Application\Services\MessageComposer;
use Illuminate\Foundation\Http\FormRequest;

class StoreMessageRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:'.MessageComposer::MAX_LENGTH],
            'quoted_post_id' => ['nullable', 'uuid'],
            'quoted_actor_id' => ['nullable', 'uuid'],
            'quoted_event_id' => ['nullable', 'uuid'],
            'quoted_hashtag_id' => ['nullable', 'uuid'],
        ];
    }
}
