<?php

namespace App\Http\Requests;

use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;

class StoreCampaignRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $videoTypes = $this->input('video_types');
        if (! is_array($videoTypes) && $this->filled('video_types_text')) {
            $videoTypes = array_values(array_filter(array_map('trim', explode(',', (string) $this->input('video_types_text')))));
        }
        $deliverables = $this->input('deliverables');
        if (! is_array($deliverables) && $this->filled('deliverables_text')) {
            $deliverables = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $this->input('deliverables_text')) ?: [])));
        }
        $this->merge(['video_types' => $videoTypes, 'deliverables' => $deliverables]);
    }

    public function authorize(): bool
    {
        return $this->user()->can('create', Campaign::class);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'brief' => ['nullable', 'string', 'max:5000'],
            'category' => ['required', 'string', 'in:'.implode(',', array_keys(config('trendstar.categories', [])))],
            'video_types' => ['nullable', 'array'],
            'video_types.*' => ['string', 'max:40'],
            'budget_min' => ['required', 'integer', 'min:100'],
            'budget_max' => ['required', 'integer', 'min:100', 'gte:budget_min'],
            'deadline' => ['nullable', 'date', 'after:today'],
            'deliverables' => ['nullable', 'array'],
            'deliverables.*' => ['string', 'max:120'],
            'addons' => ['nullable', 'array'],
            'addons.*.code' => ['string', 'max:40'],
            'addons.*.rate' => ['nullable', 'integer', 'in:30,40,50'],
        ];
    }
}
