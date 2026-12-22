<?php

namespace App\Http\Controllers\Brand;

use App\Http\Controllers\Controller;
use App\Models\BrandProfile;
use App\Support\ProfileOptions;
use App\Support\Phone;
use App\Support\WebpImage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Brief 6: one form that creates the brand profile when none exists and
 * edits it afterwards. Contact and billing details are private to the
 * brand account and TrendStar staff.
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('brand.profile.edit', [
            'profile' => $request->user()->brandProfile()->first(),
            'categories' => ProfileOptions::categories(),
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $request->merge(['contact_phone_normalized' => Phone::normalize($request->input('contact_phone'))]);

        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:190'],
            'category' => ['required', Rule::in(array_keys(ProfileOptions::categories()))],
            'industry' => ['nullable', 'string', 'max:100'],
            'website' => ['nullable', 'url:https,http', 'max:190'],
            'about' => ['nullable', 'string', 'max:2000'],
            'contact_name' => ['required', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email:rfc', 'max:190', 'required_without:contact_phone'],
            'contact_phone' => ['nullable', 'string', 'max:20', 'required_without:contact_email'],
            'billing_name' => ['nullable', 'string', 'max:190'],
            'billing_address' => ['nullable', 'string', 'max:500'],
            'billing_tax_id' => ['nullable', 'string', 'max:60'],
            'logo' => array_merge(['nullable'], WebpImage::RULES, [WebpImage::decodableRule()]),
        ], [
            'contact_email.required_without' => 'Add a contact email or phone number.',
            'contact_phone.required_without' => 'Add a contact email or phone number.',
        ]);

        if ($request->filled('contact_phone') && $request->input('contact_phone_normalized') === null) {
            return back()->withErrors(['contact_phone' => 'Enter a valid mobile number, for example 01712345678 or +8801712345678.'])->withInput();
        }

        $user = $request->user();
        $profile = $user->brandProfile()->first();
        $creating = $profile === null;

        if ($creating) {
            $profile = new BrandProfile;
            $profile->user()->associate($user);
        }

        $profile->fill([
            'company_name' => $data['company_name'],
            'category' => $data['category'],
            'industry' => $data['industry'] ?? null,
            'website' => $data['website'] ?? null,
            'about' => $data['about'] ?? null,
            'contact_name' => $data['contact_name'],
            'contact_email' => isset($data['contact_email']) ? mb_strtolower($data['contact_email']) : null,
            'contact_phone' => $request->input('contact_phone_normalized'),
            'billing_name' => $data['billing_name'] ?? null,
            'billing_address' => $data['billing_address'] ?? null,
            'billing_tax_id' => $data['billing_tax_id'] ?? null,
        ]);

        // Orphan sweep: delete the old logo only after the new path is
        // safely saved. Deleting it first meant a failed save left the
        // row pointing at a deleted file and the new upload orphaned.
        $oldLogo = null;
        $newLogo = null;
        if ($request->hasFile('logo')) {
            $oldLogo = $profile->logo_path;
            $newLogo = WebpImage::store($request->file('logo'), 'brands/'.$user->id, 600);
            $profile->logo_path = $newLogo;
        }

        try {
            $profile->save();
        } catch (\Throwable $e) {
            WebpImage::delete($newLogo);

            throw $e;
        }

        if ($newLogo !== null && $oldLogo !== $newLogo) {
            WebpImage::delete($oldLogo);
        }

        return redirect()->route('brand.profile.edit')->with('status', $creating ? 'Brand profile created.' : 'Brand profile saved.');
    }
}
