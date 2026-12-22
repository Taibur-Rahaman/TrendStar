<?php

namespace App\Http\Requests;

use App\Support\WebpImage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Storage;
use Throwable;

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
            'thumbnail' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.$thumbMaxKb, WebpImage::decodableRule()],
            'price' => ['required', 'integer', 'min:100', 'max:100000000'], // whole BDT, non-exclusive
            'exclusive_price' => ['nullable', 'integer', 'min:100', 'max:100000000', 'gte:price'], // whole BDT, >= non-exclusive
        ];
    }

    /** Validated input converted to minor units + stored file paths. */
    public function listingData(): array
    {
        $data = $this->validated();

        // L6: videos live on the PRIVATE disk — the full video is only
        // served through the license-gated download() route, never via
        // a public URL. Thumbnails stay public: they are previews.
        $videoPath = $this->file('video')->store('ugc/videos', 'local');

        try {
            // Thumbnails go through WebpImage like every other image
            // upload: the bare 'image' rule also allows SVG (script-bearing)
            // and a raw store() would keep EXIF/GPS metadata on the public
            // disk. Re-encoding to WebP drops both.
            $thumbnailPath = $this->hasFile('thumbnail')
                ? WebpImage::store($this->file('thumbnail'), 'ugc/thumbnails', 900)
                : null;
        } catch (Throwable $e) {
            // Orphan sweep: the video is already stored when the thumbnail
            // step runs — a failure there must not strand it.
            Storage::disk('local')->delete($videoPath);

            throw $e;
        }

        return [
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'niche' => $data['niche'],
            'duration_seconds' => $data['duration_seconds'] ?? null,
            'video_path' => $videoPath,
            'thumbnail_path' => $thumbnailPath,
            'nonexclusive_price_minor' => (int) $data['price'] * 100,
            'exclusive_price_minor' => isset($data['exclusive_price']) ? (int) $data['exclusive_price'] * 100 : null,
        ];
    }
}
