<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReviewDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reviewDraft', $this->route('deal'));
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'string', 'in:approve,request_revision'],
            // Extra-revision fee in BDT (whole taka), required from round 3 onward; min BDT 100.
            'extra_revision_fee' => ['nullable', 'integer', 'min:100'],
        ];
    }
}
