<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrmRoutesAuditTest extends TestCase
{
    use CreatesLaneDFixtures, RefreshDatabase;

    public function test_brand_without_profile_gate_offers_create_profile_button_on_crm_index(): void
    {
        $user = $this->makeBrand()[0];
        $user->brandProfile()->delete();

        $this->actingAs($user)->get('/brand/crm')
            ->assertOk()
            ->assertSee('Support needs a brand profile')
            ->assertSee('Create brand profile')
            ->assertSee(route('brand.profile.edit'))
            ->assertSee('Back to dashboard');
    }

    public function test_brand_without_profile_gate_offers_create_profile_button_on_crm_create(): void
    {
        $user = $this->makeBrand()[0];
        $user->brandProfile()->delete();

        $this->actingAs($user)->get('/brand/crm/create')
            ->assertOk()
            ->assertSee('Support needs a brand profile')
            ->assertSee('Create brand profile')
            ->assertSee(route('brand.profile.edit'))
            ->assertSee('Back to dashboard');
    }

    public function test_brand_with_profile_sees_crm_list_not_the_gate(): void
    {
        [$user] = $this->makeBrand();

        $this->actingAs($user)->get('/brand/crm')
            ->assertOk()
            ->assertSee('Support issues')
            ->assertDontSee('Support needs a brand profile')
            ->assertDontSee('Create brand profile');
    }

    public function test_create_profile_button_lands_on_brand_profile_form(): void
    {
        $user = $this->makeBrand()[0];
        $user->brandProfile()->delete();

        $this->actingAs($user)->get(route('brand.profile.edit'))
            ->assertOk();
    }
}
