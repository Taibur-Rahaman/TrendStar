<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Audit "forms-empty" item 8 ("Use alias" toggle) — root cause (2026-12-11).
 *
 * The element does not exist anywhere in the codebase. The contact_email
 * field on the brand profile form is a bare <input type="email">; there is
 * no "alias" string, no bolt/zap icon, and no JavaScript that could inject
 * a button anywhere in the repo (exhaustive search at 8e8f37e2: app/,
 * resources/, routes/, database/, config/, public/ — the only "alias"
 * hit is "antialiased" in the stylesheet). The ⚡ "Use alias" button seen
 * live was observed only in the owner's Chrome, never in a clean browser,
 * so it is injected client-side by something in that Chrome profile (a
 * password-manager / email-alias browser extension, the class of tools
 * that injects an alias-generation button into email fields).
 *
 * These tests pin the server-rendered HTML: if an alias control ever
 * appears in TrendStar's own markup, the suite fails and the fix is a
 * real code change. The live confirmation step is a DOM inspection in
 * the owner's Chrome (or a check in a clean browser profile): the button
 * should be absent there, and disabling the extension removes it.
 */
class BrandProfileAliasTest extends TestCase
{
    use CreatesLaneDFixtures, RefreshDatabase;

    public function test_create_brand_profile_form_has_no_alias_control(): void
    {
        $user = $this->makeBrand()[0];
        $user->brandProfile()->delete();

        $this->actingAs($user)->get(route('brand.profile.edit'))
            ->assertOk()
            ->assertSee('Create your brand profile')
            ->assertDontSee('Use alias')
            ->assertDontSee('zap')
            ->assertSee('<input class="inp" id="contact_email" type="email"', false);
    }

    public function test_edit_brand_profile_form_has_no_alias_control(): void
    {
        [$user] = $this->makeBrand();

        $this->actingAs($user)->get(route('brand.profile.edit'))
            ->assertOk()
            ->assertSee('Edit your brand profile')
            ->assertDontSee('Use alias')
            ->assertDontSee('zap')
            ->assertSee('<input class="inp" id="contact_email" type="email"', false);
    }
}
