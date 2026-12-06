<?php

namespace App\View\Components;

use Illuminate\Support\Facades\File;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * Inline line icon: <x-icon name="search" size="16" />
 * Icons are Lucide (ISC licence) SVGs stored in resources/icons, inlined at
 * render time so there are no extra requests and no icon font or emoji.
 */
class Icon extends Component
{
    private static array $cache = [];

    public function __construct(public string $name, public int $size = 18) {}

    public function inner(): string
    {
        if (! preg_match('/^[a-z0-9\-]+$/', $this->name)) {
            throw new InvalidArgumentException("Invalid icon name [{$this->name}].");
        }

        return self::$cache[$this->name] ??= (function () {
            $path = resource_path("icons/{$this->name}.svg");
            if (! File::exists($path)) {
                throw new InvalidArgumentException("Icon [{$this->name}] not found in resources/icons.");
            }
            preg_match('/<svg[^>]*>(.*)<\/svg>/s', File::get($path), $m);

            return trim($m[1] ?? '');
        })();
    }

    public function render(): string
    {
        return <<<'BLADE'
<svg {{ $attributes->merge(['class' => 'i']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $inner() !!}</svg>
BLADE;
    }
}
