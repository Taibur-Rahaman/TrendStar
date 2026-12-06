<?php

namespace App\Http\Requests;

use App\Domain\Chat\MessageFilter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->route('conversation')->deal);
    }

    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $reason = MessageFilter::blockedReason($this->input('body'));
            if ($reason !== null) {
                $v->errors()->add('body', $reason);
            }
        });
    }
}
