<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/** Discover creators. The grid itself is the Livewire CreatorGrid component. */
class CreatorController extends Controller
{
    public function __invoke(): View
    {
        return view('creators.index');
    }
}
