<?php

namespace App\Http\Requests;

use App\Domain\Clipping\RateFloorResolver;
use App\Models\Campaign;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreClippingCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        // M5: same rule as regular campaigns — only Brand mode may post a
        // campaign. Any signed-in account could previously post a clipping
        // campaign and appear as a brand.
        return $this->user()->can('create', Campaign::class);
    }

    public function rules(): array
    {
        $videoMaxKb = (int) config('trendstar.clipping.max_video_kb', 102400);

        return [
            'title' => ['required', 'string', 'max:120'],
            'brief' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', 'string', 'in:'.implode(',', array_keys(config('trendstar.categories', [])))],
            'rate_per_1000' => ['required', 'integer', 'min:1', 'max:1000000'], // whole BDT per 1,000 views
            'budget' => ['required', 'integer', 'min:100', 'max:100000000'], // whole BDT escrowed budget
            'deadline' => ['nullable', 'date', 'after:today'],
            'video_url' => ['nullable', 'url', 'max:500'],
            'video' => ['nullable', 'file', 'mimes:mp4,mov,webm', 'max:'.$videoMaxKb],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            // Use raw input here: validated() would throw inside an after-hook
            // when another rule already failed.
            if (empty($this->input('video_url')) && ! $this->hasFile('video')) {
                $validator->errors()->add('video', 'Provide a video file or a video link.');
            }

            $category = $this->input('category');
            $rate = $this->input('rate_per_1000');
            if (! empty($category) && ! empty($rate)) {
                $rateMinor = (int) $rate * 100;
                if (! RateFloorResolver::meetsFloor($category, $rateMinor)) {
                    $floor = RateFloorResolver::floorFor($category);
                    $validator->errors()->add(
                        'rate_per_1000',
                        'The rate is below the minimum for '.$category.': BDT '.number_format($floor / 100, 2).' per 1,000 views.'
                    );
                }
            }
        });
    }

    /** Validated input converted to minor units for the service layer. */
    public function clippingData(): array
    {
        $data = $this->validated();

        return [
            'title' => $data['title'],
            'brief' => $data['brief'] ?? null,
            'category' => $data['category'],
            'rate_per_1000_minor' => (int) $data['rate_per_1000'] * 100,
            'budget_minor' => (int) $data['budget'] * 100,
            'deadline' => $data['deadline'] ?? null,
            'video_url' => $data['video_url'] ?? null,
            'video_path' => $this->hasFile('video')
                ? $this->file('video')->store('clipping/videos', 'public')
                : null,
        ];
    }
}
