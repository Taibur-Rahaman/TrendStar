<?php

namespace App\Http\Requests;

use App\Domain\Referral\SourceAttributionService;
use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SourceAttributionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'context' => ['required', 'string', 'in:'.implode(',', SourceAttributionService::CONTEXTS)],
            'source' => ['required', 'string', 'in:'.implode(',', SourceAttributionService::SOURCES)],
            'friend_name' => ['nullable', 'string', 'max:120'],
            'friend_phone' => ['nullable', 'string', 'max:32'],
            'other_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'deal_id' => ['nullable', 'integer', 'exists:deals,id'],
            'notes' => ['nullable', 'string', 'max:500'],
            'next' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        // "A friend" needs something to match on: a name or a phone.
        $validator->after(function (Validator $validator) {
            if ($this->input('source') !== 'friend') {
                return;
            }

            if (trim((string) $this->input('friend_name')) === '' && trim((string) $this->input('friend_phone')) === '') {
                $validator->errors()->add('friend_name', 'Tell us the friend’s name or phone number.');
            }

            $phone = $this->input('friend_phone');

            if (is_string($phone) && trim($phone) !== '' && Phone::normalize($phone) === null) {
                $validator->errors()->add('friend_phone', 'That phone number doesn’t look right.');
            }
        });
    }
}
