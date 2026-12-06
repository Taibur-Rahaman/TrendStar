<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreLiveSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The brand profile is the gate: only an account with a brand
        // profile can schedule a live session.
        return $this->user()->brandProfile !== null;
    }

    public function rules(): array
    {
        return [
            'creator_user_id' => ['required', 'integer', 'exists:users,id', 'not_in:'.$this->user()->id],
            'title' => ['required', 'string', 'max:255'],
            'scheduled_at' => ['required', 'date', 'after:now'],
            'products' => ['required', 'array', 'min:1'],
            'products.*.name' => ['required', 'string', 'max:255'],
            'products.*.price' => ['nullable', 'integer', 'min:0'],
            'products.*.url' => ['nullable', 'url', 'max:500'],
            'flat_fee' => ['required', 'integer', 'min:0', 'max:100000000'],
            'affiliate_rate_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'promo_code' => ['nullable', 'string', 'max:40'],
            'takeover_instructions' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
