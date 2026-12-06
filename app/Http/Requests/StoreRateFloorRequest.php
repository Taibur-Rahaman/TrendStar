<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreRateFloorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin') !== null;
    }

    public function rules(): array
    {
        return [
            'category' => ['required', 'string', 'in:'.implode(',', array_keys(config('trendstar.categories', [])))],
            'rate_per_1000' => ['required', 'integer', 'min:0', 'max:1000000'], // whole BDT per 1,000 views
        ];
    }
}
