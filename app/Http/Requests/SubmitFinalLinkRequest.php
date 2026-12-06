<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SubmitFinalLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('submitFinalLink', $this->route('deal'));
    }

    public function rules(): array
    {
        return [
            'final_url' => ['required', 'url', 'max:500'],
        ];
    }
}
