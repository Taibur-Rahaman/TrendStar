<?php

namespace App\Http\Controllers;

use App\Domain\LaneI\SeederScoreService;
use Illuminate\View\View;

class SeederShortlistController extends Controller
{
    public function index(): View
    {
        $shortlisted = SeederScoreService::shortlisted()->paginate(20);

        return view('gifts.index', ['shipments' => null, 'shortlisted' => $shortlisted]);
    }
}
