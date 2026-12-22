<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Temporary File Uploads
    |--------------------------------------------------------------------------
    |
    | Only the upload throttle middleware is overridden, to give it its own
    | rate-limit bucket prefix like every other throttled route in the app
    | (without a prefix Laravel keys the bucket by user/IP alone, so it
    | would share a counter with any other unprefixed throttle). The limit
    | itself is Livewire's default, unchanged: 60 requests per minute.
    | Every other Livewire setting keeps the package default.
    |
    */

    'temporary_file_upload' => [
        'middleware' => 'throttle:60,1,livewire-upload',
    ],

];
