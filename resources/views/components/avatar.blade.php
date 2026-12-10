@props(['initials' => '?', 'seed' => 0, 'size' => ''])
@php
    $palette = ['#E8743B','#3B82F6','#8B5CF6','#0EA5A4','#DB2777','#65A30D','#0F172A','#CA8A04','#6366F1','#EA580C'];
    $color = $palette[abs((int) $seed) % count($palette)];
    // One combined style string: the caller's style (if any) plus the seed
    // background. A second literal style attribute after merge() is dropped
    // by the parser, which used to strip the background whenever a caller
    // passed its own style (profile / logo avatars showed invisible initials).
    $callerStyle = rtrim(trim((string) $attributes->get('style', '')), ';');
    $style = $callerStyle !== '' ? $callerStyle.';background:'.$color : 'background:'.$color;
@endphp
<span {{ $attributes->except('style')->merge(['class' => trim('av '.$size)]) }} style="{{ $style }}">{{ $initials }}</span>
