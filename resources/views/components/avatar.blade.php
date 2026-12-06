@props(['initials' => '?', 'seed' => 0, 'size' => ''])
@php
    $palette = ['#E8743B','#3B82F6','#8B5CF6','#0EA5A4','#DB2777','#65A30D','#0F172A','#CA8A04','#6366F1','#EA580C'];
    $color = $palette[abs((int) $seed) % count($palette)];
@endphp
<span {{ $attributes->merge(['class' => trim('av '.$size)]) }} style="background:{{ $color }}">{{ $initials }}</span>
