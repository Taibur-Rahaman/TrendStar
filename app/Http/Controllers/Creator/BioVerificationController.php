<?php

namespace App\Http\Controllers\Creator;

use App\Http\Controllers\Controller;
use App\Models\BioVerification;
use App\Models\CreatorProfile;
use App\Services\BioCode\BioVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BioVerificationController extends Controller
{
    public function index(Request $request): View
    {
        $profile = $this->creatorProfile($request);

        return view('creator.bio.index', [
            'profile' => $profile,
            'verifications' => $profile
                ? BioVerification::where('creator_profile_id', $profile->id)->latest()->paginate(20)
                : collect(),
            'accounts' => $profile
                ? $profile->connectedSocialAccounts()->latest()->get()
                : collect(),
            'platforms' => BioVerification::PLATFORMS,
        ]);
    }

    public function store(Request $request, BioVerificationService $service): RedirectResponse
    {
        $profile = $this->creatorProfile($request);
        if (! $profile) {
            return redirect()->route('creator.profile.edit')->with('status', 'Create a creator profile first.');
        }

        $data = $request->validate([
            'platform' => ['required', 'in:'.implode(',', BioVerification::PLATFORMS)],
            'handle' => ['required', 'string', 'max:100'],
            'method' => ['required', 'in:'.implode(',', BioVerification::METHODS)],
        ]);

        ['record' => $record, 'code' => $code] = $service->issueCode(
            $profile, $data['platform'], $data['handle'], $data['method']
        );

        // The plain code is shown ONCE, in the flash session only. It is
        // never stored anywhere — only its hash lives in the database.
        return redirect()->route('creator.bio.show', $record)
            ->with('status', 'Code issued. Put it in your bio now — it is valid for 15 minutes.')
            ->with('bio_code', $code);
    }

    public function show(BioVerification $bioVerification): View
    {
        $this->authorize('view', $bioVerification);

        return view('creator.bio.index', [
            'profile' => $bioVerification->creatorProfile,
            'verifications' => BioVerification::where('creator_profile_id', $bioVerification->creator_profile_id)->latest()->paginate(20),
            'accounts' => $bioVerification->creatorProfile->connectedSocialAccounts()->latest()->get(),
            'platforms' => BioVerification::PLATFORMS,
            'selected' => $bioVerification,
        ]);
    }

    public function check(BioVerification $bioVerification, BioVerificationService $service): RedirectResponse
    {
        $this->authorize('view', $bioVerification);

        $result = $service->check($bioVerification);

        return redirect()->route('creator.bio.show', $bioVerification)
            ->with('status', $result['detail']);
    }

    public function submitProof(Request $request, BioVerification $bioVerification, BioVerificationService $service): RedirectResponse
    {
        $this->authorize('view', $bioVerification);

        $data = $request->validate([
            'method' => ['required', 'in:'.implode(',', BioVerification::METHODS)],
            'screenshot_path' => ['nullable', 'string', 'max:255'],
        ]);

        $service->submitProof($bioVerification, $data['method'], $data['screenshot_path'] ?? null);

        return redirect()->route('creator.bio.show', $bioVerification)
            ->with('status', 'Proof submitted. An admin will review it.');
    }

    private function creatorProfile(Request $request): ?CreatorProfile
    {
        return CreatorProfile::where('user_id', $request->user()->id)->first();
    }
}
