<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DeveloperAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class DeveloperConsoleTest extends TestCase
{
    use RefreshDatabase;

    private const OWNER = 'fictional.owner@example.test';

    private const PASSWORD = 'fictional owner setup password';

    public function test_owner_provisioning_is_interactive_audited_singleton_and_requires_two_factor_login(): void
    {
        config(['resume-studio.owner_email' => self::OWNER]);
        $this->artisan('resume-studio:setup-owner', ['--no-interaction' => true])->assertFailed();
        $this->provision();
        $owner = User::where('email', self::OWNER)->sole();
        $this->assertTrue(Hash::check(self::PASSWORD, $owner->password));
        $this->assertDatabaseHas('developer_owner', ['id' => 1, 'user_id' => $owner->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'developer.provisioned', 'target_id' => $owner->id]);
        $this->artisan('resume-studio:setup-owner', ['--promote-existing' => true])
            ->expectsConfirmation('Provision the only owner for '.self::OWNER.' on testing?', 'yes')
            ->expectsQuestion('New unique password', self::PASSWORD)
            ->expectsQuestion('Confirm password', self::PASSWORD)->assertFailed();
        $this->assertSame(1, User::where('role', 'developer')->count());

        $this->actingAs($owner)->get(route('developer.show'))->assertNotFound();
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('developerEnrollment', true)->where('documents', null));
        $this->delete(route('profile.destroy'), ['password' => self::PASSWORD])->assertForbidden();
        $engine = new Google2FA;
        $secret = $engine->generateSecretKey();
        $owner->forceFill(['two_factor_secret' => encrypt($secret), 'two_factor_confirmed_at' => now()])->save();
        $this->get(route('developer.show'))->assertNotFound();
        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => self::OWNER, 'password' => self::PASSWORD])->assertRedirect(route('two-factor.login'));
        $this->post(route('two-factor.login.store'), ['code' => $engine->getCurrentOtp($secret)])->assertRedirect();
        $this->get(route('developer.show'))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('developerMode', 'developer')->where('plan', 'Plus')->has('documents'));
        $this->delete(route('two-factor.disable'))->assertForbidden();
    }

    public function test_only_owner_mode_can_manage_members_and_expiration_and_suspension_are_enforced(): void
    {
        config(['resume-studio.owner_email' => self::OWNER]);
        $this->provision();
        $owner = User::where('email', self::OWNER)->sole();
        $owner->forceFill(['two_factor_secret' => encrypt('fictional'), 'two_factor_confirmed_at' => now()])->save();
        $member = User::factory()->create(['name' => 'Fictional Managed Member']);
        $other = User::factory()->create();
        $member->documents()->create(['title' => 'Private fictional title', 'type' => 'cv']);
        $grant = route('developer.membership', $member);
        $status = route('developer.account', $member);
        $this->actingAs($other)->get(route('developer.show'))->assertNotFound();
        $this->patchJson($grant, ['plan' => 'plus'])->assertNotFound();

        $this->actingAs($owner)->withSession([DeveloperAccess::MFA_SESSION => DeveloperAccess::proof($owner)]);
        $this->patchJson($grant, ['plan' => 'plus'])->assertStatus(423);
        $this->patch($grant, ['plan' => 'plus'])->assertRedirect(route('password.confirm'))->assertSessionHas('url.intended', route('developer.show'));
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp]);
        $this->patch(route('developer.membership', $owner), ['plan' => 'normal'])->assertNotFound();
        $this->patch($grant, ['plan' => 'plus', 'expires' => now('Asia/Manila')->addDay()->toDateString()])->assertStatus(303);
        $this->assertSame('Plus', $member->membershipPlan());
        $this->get(route('developer.show', ['search' => 'Managed']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('developer/Console')
                ->where('stats.CVs', 1)->where('stats.Active Plus memberships', 1)->has('users.data', 1)
                ->where('users.data.0.name', 'Fictional Managed Member'))
            ->assertDontSee('Private fictional title');
        $this->travel(2)->days();
        $this->assertSame('Normal', $member->membershipPlan());
        $this->travelBack();

        $this->patch(route('developer.mode'), ['mode' => 'normal'])->assertStatus(303);
        $this->get(route('developer.show'))->assertNotFound();
        $this->get(route('dashboard'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('developerMode', 'normal')->where('plan', 'Normal'));
        $this->withSession(['auth.password_confirmed_at' => 1])->patchJson(route('developer.mode'), ['mode' => 'developer'])->assertStatus(423);
        $this->withSession(['auth.password_confirmed_at' => now()->timestamp])->patch(route('developer.mode'), ['mode' => 'developer'])->assertStatus(303);
        $this->patch($status, ['status' => 'suspended'])->assertStatus(303);
        $this->assertNotNull($member->fresh()->suspended_at);
        $this->actingAs($member->fresh())->get(route('dashboard'))->assertForbidden();
        $this->actingAs($owner)->withSession([
            DeveloperAccess::MFA_SESSION => DeveloperAccess::proof($owner), 'auth.password_confirmed_at' => now()->timestamp,
        ])->patch($status, ['status' => 'active'])->assertStatus(303);
        $this->patch($grant, ['plan' => 'normal'])->assertStatus(303);
        $this->assertNull($member->fresh()->suspended_at);
        $this->assertSame('Normal', $member->membershipPlan());
        $this->assertSame(1, $member->documents()->count());
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $owner->id, 'event' => 'membership.plus_revoked', 'target_id' => $member->id]);
    }

    private function provision(): void
    {
        $this->artisan('resume-studio:setup-owner')
            ->expectsConfirmation('Provision the only owner for '.self::OWNER.' on testing?', 'yes')
            ->expectsQuestion('Owner display name', 'Fictional Owner')
            ->expectsQuestion('New unique password', self::PASSWORD)
            ->expectsQuestion('Confirm password', self::PASSWORD)
            ->assertSuccessful();
    }
}
