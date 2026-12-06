<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FlagClippingDealRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin') !== null;
    }

    public function rules(): array
    {
        return [
            'fake_view_flagged' => ['required', 'boolean'],
            'video_deleted_at' => ['nullable', 'date'],
        ];
    }
}
