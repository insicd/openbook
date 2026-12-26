<?php

namespace App\Http\Requests\Moderation;

use App\Domain\Moderation\Report;
use Illuminate\Foundation\Http\FormRequest;

class StoreReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::reportRules();
    }

    public static function reportRules(): array
    {
        return [
            'reason' => ['required', 'string', 'in:'.implode(',', Report::reasons())],
            'details' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'reason' => 'motivo',
            'details' => 'dettagli',
        ];
    }
}
