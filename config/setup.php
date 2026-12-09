<?php

// One-time setup endpoint token. Set SETUP_TOKEN in .env; leave it empty
// (or remove the line) to disable the endpoint entirely. The token value
// itself must never be written into code, tests or comments.
return [
    'token' => env('SETUP_TOKEN'),
];
