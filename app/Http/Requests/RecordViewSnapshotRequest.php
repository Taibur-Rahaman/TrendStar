<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RecordViewSnapshotRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'views_total' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'source' => ['nullable', 'string', 'in:api,manual'],
            'read_at' => ['nullable', 'date'],
        ];
    }
}
