<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_security_page_is_displayed()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            /* @chisel-password-confirmation */
            ->withSession(['auth.password_confirmed_at' => time()])
            /* @end-chisel-password-confirmation */
            ->get(route('security.edit'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Security')
                /* @chisel-passkeys */
                ->where('canManagePasskeys', false)
                ->where('passkeys', [])
                /* @end-chisel-passkeys */
                ->where('canManageTwoFactor', true)
                ->where('twoFactorEnabled', false),
            );
    }

    /* @chisel-password-confirmation */
    public function test_security_page_requires_password_confirmation_when_enabled()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $user = User::factory()->create();

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $response = $this->actingAs($user)
            ->get(route('security.edit'));

        $response->assertRedirect(route('password.confirm'));
    }
    /* @end-chisel-password-confirmation */

    public function test_security_page_renders_without_two_factor_when_feature_is_disabled()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        config(['fortify.features' => []]);

        $user = User::factory()->create();

        $this->actingAs($user)
            /* @chisel-password-confirmation */
            ->withSession(['auth.password_confirmed_at' => time()])
            /* @end-chisel-password-confirmation */
            ->get(route('security.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/Security')
                /* @chisel-passkeys */
                ->where('canManagePasskeys', false)
                ->where('passkeys', [])
                /* @end-chisel-passkeys */
                ->where('canManageTwoFactor', false)
                ->missing('twoFactorEnabled')
                ->missing('requiresConfirmation'),
            );
    }

    public function test_password_can_be_updated()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('security.edit'));

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_members_only_see_their_active_sessions_and_never_receive_raw_ids(): void
    {
        config(['session.driver' => 'database']);
        $member = User::factory()->create();
        $other = User::factory()->create();
        $current = str_repeat('a', 40);
        $remote = str_repeat('b', 40);
        $expired = str_repeat('c', 40);
        $unrelated = str_repeat('d', 40);
        $this->storeSession($member, $current);
        $this->storeSession($member, $remote);
        $this->storeSession($member, $expired, now()->subHours(4)->timestamp);
        $this->storeSession($other, $unrelated);

        $this->actingAs($member)
            ->withCookie(config('session.cookie'), $current)
            ->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('security.edit'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertDontSee($current)->assertDontSee($remote)->assertDontSee($expired)->assertDontSee($unrelated)
            ->assertInertia(fn (Assert $page) => $page->has('sessions.data', 2)
                ->where('sessions.data.0.current', true)
                ->where('sessions.data.0.handle', null)
                ->where('sessions.data.1.current', false)
                ->where('sessions.data.1.browser', 'Firefox')
                ->where('sessions.data.1.platform', 'Windows'));
    }

    public function test_revoke_requires_confirmation_and_preserves_the_current_and_other_members_sessions(): void
    {
        config(['session.driver' => 'database']);
        $member = User::factory()->create();
        $other = User::factory()->create();
        $current = str_repeat('a', 40);
        $remote = str_repeat('b', 40);
        $second = str_repeat('c', 40);
        $unrelated = str_repeat('d', 40);
        $expired = str_repeat('e', 40);
        $this->storeSession($member, $current);
        $this->storeSession($member, $remote);
        $this->storeSession($member, $second);
        $this->storeSession($other, $unrelated);
        $this->storeSession($member, $expired, now()->subHours(4)->timestamp);
        $oldToken = $member->getRememberToken();
        $url = route('security.sessions.revoke');

        $this->actingAs($member)->withCookie(config('session.cookie'), $current)
            ->delete($url, ['scope' => 'others'])->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()])->withCredentials();

        foreach ([$unrelated, $current] as $protected) {
            $this->deleteJson($url, ['scope' => 'one', 'session' => Crypt::encryptString($protected)])
                ->assertUnprocessable()->assertJsonValidationErrors('session');
        }
        $this->deleteJson($url, ['scope' => 'one', 'session' => $remote])
            ->assertUnprocessable()->assertJsonValidationErrors('session');
        $this->assertSame($oldToken, $member->refresh()->getRememberToken());

        $this->delete($url, ['scope' => 'one', 'session' => Crypt::encryptString($remote)])->assertStatus(303);
        $this->assertDatabaseMissing('sessions', ['id' => $remote]);
        $this->assertDatabaseHas('sessions', ['id' => $second]);
        $this->assertNotSame($oldToken, $member->refresh()->getRememberToken());
        $this->assertDatabaseHas('audit_logs', ['event' => 'security.session_revoked', 'target_id' => $member->id]);

        $this->delete($url, ['scope' => 'others'])->assertStatus(303);
        $this->assertDatabaseMissing('sessions', ['id' => $second]);
        $this->assertDatabaseMissing('sessions', ['id' => $expired]);
        $this->assertDatabaseHas('sessions', ['id' => $current, 'user_id' => $member->id]);
        $this->assertDatabaseHas('sessions', ['id' => $unrelated, 'user_id' => $other->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'security.other_sessions_revoked', 'target_id' => $member->id]);
    }

    private function storeSession(User $user, string $id, ?int $lastActivity = null): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $user->id,
            'ip_address' => '192.0.2.1',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Gecko/20100101 Firefox/140.0',
            'last_activity' => $lastActivity ?? time(),
            'payload' => base64_encode(serialize([])),
        ]);
    }

    public function test_correct_password_must_be_provided_to_update_password()
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->from(route('security.edit'))
            ->put(route('user-password.update'), [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ]);

        $response
            ->assertSessionHasErrors('current_password')
            ->assertRedirect(route('security.edit'));
    }
}
