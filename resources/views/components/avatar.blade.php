@props(['initials' => '?', 'seed' => 0, 'size' => ''])
@php
    // Palette seeds: every entry must keep white initials readable (WCAG
    // contrast >= 4.5:1). The old lime #65A30D (~3.1:1) and amber #CA8A04
    // (~2.9:1) were too light, so they are darkened to their -800/-700
    // shades; the other entries are unchanged.
    $palette = ['#E8743B','#3B82F6','#8B5CF6','#0EA5A4','#DB2777','#3F6212','#0F172A','#A16207','#6366F1','#EA580C'];
    $color = $palette[abs((int) $seed) % count($palette)];
    // One combined style string: the caller's style (if any) plus the seed
    // background. A second literal style attribute after merge() is dropped
    // by the parser, which used to strip the background whenever a caller
    // passed its own style (profile / logo avatars showed invisible initials).
    $callerStyle = rtrim(trim((string) $attributes->get('style', '')), ';');
    $style = $callerStyle !== '' ? $callerStyle.';background:'.$color : 'background:'.$color;
@endphp
<span {{ $attributes->except('style')->merge(['class' => trim('av '.$size)]) }} style="{{ $style }}">{{ $initials }}</span>
