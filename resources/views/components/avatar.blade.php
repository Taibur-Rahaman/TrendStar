@props(['initials' => '?', 'seed' => 0, 'size' => ''])
@php
    // Palette seeds: every entry must keep white initials readable (WCAG
    // contrast >= 4.5:1). The old lime #65A30D (~3.1:1) and amber #CA8A04
    // (~2.9:1) were darkened to their -800/-700 shades (#3F6212, #A16207);
    // WS-5C §5.10 darkened the six remaining sub-4.5:1 seeds the same way
    // (#E8743B ~3.0, #3B82F6 ~3.7, #8B5CF6 ~4.2, #0EA5A4 ~3.0, #6366F1
    // ~4.5, #EA580C ~3.6) to Tailwind -700 shades, except seed 9 which
    // takes orange-800 so the two oranges stay distinguishable. Only
    // #DB2777 (~4.6:1) was already above the bar and is unchanged.
    // Verified contrasts vs white: 5.18, 6.70, 7.10, 5.47, 4.60, 7.08,
    // 17.85, 4.92, 7.90, 7.31 — see AvatarPaletteContrastTest.
    $palette = ['#C2410C','#1D4ED8','#6D28D9','#0F766E','#DB2777','#3F6212','#0F172A','#A16207','#4338CA','#9A3412'];
    $color = $palette[abs((int) $seed) % count($palette)];
    // One combined style string: the caller's style (if any) plus the seed
    // background. A second literal style attribute after merge() is dropped
    // by the parser, which used to strip the background whenever a caller
    // passed its own style (profile / logo avatars showed invisible initials).
    $callerStyle = rtrim(trim((string) $attributes->get('style', '')), ';');
    $style = $callerStyle !== '' ? $callerStyle.';background:'.$color : 'background:'.$color;
@endphp
<span {{ $attributes->except('style')->merge(['class' => trim('av '.$size)]) }} style="{{ $style }}">{{ $initials }}</span>
