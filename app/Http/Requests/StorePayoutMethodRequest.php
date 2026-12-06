<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePayoutMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $type = $this->input('type');

        return [
            'type' => ['required', 'string', Rule::in(['bkash', 'nagad', 'bank', 'paypal', 'wise'])],
            'label' => ['nullable', 'string', 'max:80'],
            'account_ref' => match ($type) {
                'bkash', 'nagad' => ['required', 'string', 'regex:/^(?:\+?880|0)1[3-9]\d{8}$/'],
                'paypal' => ['required', 'email', 'max:120'],
                'wise' => ['required', 'email', 'max:120'],
                'bank' => ['required', 'string', 'min:8', 'max:40'],
                default => ['required', 'string', 'max:120'],
            },
        ];
    }
}
