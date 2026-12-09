<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreUgcListingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $videoMaxKb = (int) config('trendstar.ugc.max_video_kb', 102400);
        $thumbMaxKb = (int) config('trendstar.ugc.max_thumbnail_kb', 5120);

        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'niche' => ['required', 'string', 'in:'.implode(',', array_keys(config('trendstar.categories', [])))],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:3600'],
            'video' => ['required', 'file', 'mimes:mp4,mov,webm', 'max:'.$videoMaxKb],
            'thumbnail' => ['nullable', 'file', 'image', 'max:'.$thumbMaxKb],
            'price' => ['required', 'integer', 'min:100', 'max:100000000'], // whole BDT, non-exclusive
            'exclusive_price' => ['nullable', 'integer', 'min:100', 'max:100000000', 'gte:price'], // whole BDT, >= non-exclusive
        ];
    }

    /** Validated input converted to minor units + stored file paths. */
    public function listingData(): array
    {
        $data = $this->validated();

        return [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'niche' => $data['niche'],
            'duration_seconds' => $data['duration_seconds'] ?? null,
            // L6: videos live on the PRIVATE disk — the full video is only
            // served through the license-gated download() route, never via
            // a public URL. Thumbnails stay public: they are previews.
            'video_path' => $this->file('video')->store('ugc/videos', 'local'),
            'thumbnail_path' => $this->hasFile('thumbnail')
                ? $this->file('thumbnail')->store('ugc/thumbnails', 'public')
                : null,
            'nonexclusive_price_minor' => (int) $data['price'] * 100,
            'exclusive_price_minor' => isset($data['exclusive_price']) ? (int) $data['exclusive_price'] * 100 : null,
        ];
    }
}
