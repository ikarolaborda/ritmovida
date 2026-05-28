<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCoachMessageRequest extends FormRequest
{
    public const string CONTENT = 'content';

    public const string CONVERSATION_ID = 'conversation_id';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            self::CONTENT => ['required', 'string', 'max:2000'],
            // Scoped to the caller's own conversations: an unknown or foreign id
            // fails validation (422) rather than leaking another user's threads.
            self::CONVERSATION_ID => [
                'nullable',
                'integer',
                Rule::exists('coach_conversations', 'id')->where('user_id', $this->user()->id),
            ],
        ];
    }
}
