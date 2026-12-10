@props(['title' => null])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ !empty($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="preload" href="/fonts/Geist-Variable.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/trendstar.css') }}?v=2">
    @stack('head')
</head>
<body>
    <div class="aura" aria-hidden="true">
        <b style="left:-120px;top:-160px;width:620px;height:520px;background:#FFD8BF"></b>
        <b style="right:-80px;top:40px;width:620px;height:480px;background:#E3E6FF"></b>
        <b style="left:30%;top:70%;width:700px;height:500px;background:#FFE9DA"></b>
    </div>
    <div class="page">
        {{ $slot }}
    </div>
</body>
</html>
