<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('submitDraft', $this->route('deal'));
    }

    public function rules(): array
    {
        return [
            'draft' => ['required', 'file', 'mimes:mp4,mov,webm,jpg,jpeg,png,webp', 'max:51200'],
            'caption' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
