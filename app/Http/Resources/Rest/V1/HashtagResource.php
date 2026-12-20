<?php

namespace App\Http\Resources\Rest\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class HashtagResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'hashtagName' => $this->name,
            'followStatus' => $this->viewer_follows ? 'accepted' : 'none',
            'hashtagUsageCount' => $this->whenHas('usage_count', fn () => (int) $this->usage_count),
        ];
    }
}
