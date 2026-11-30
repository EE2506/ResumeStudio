<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Support\RegistrationPolicies;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get(route('register'))->assertOk();
    }

    public function test_new_users_get_normal_membership_and_record_both_policy_versions(): void
    {
        $payload = $this->registrationPayload();
        $this->post(route('register.store'), $payload + ['role' => 'developer', 'plan' => 'plus'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
        $user = User::query()->where('email', $payload['email'])->sole();
        $this->assertSame('member', $user->role);
        $this->assertDatabaseHas('user_memberships', ['user_id' => $user->id, 'plan' => 'normal']);
        $this->assertDatabaseHas('policy_acceptances', [
            'user_id' => $user->id,
            'legal_version_id' => $payload['terms_version'],
            'type' => 'acceptance',
            'channel' => 'email',
        ]);
        $this->assertDatabaseHas('policy_acceptances', [
            'user_id' => $user->id,
            'legal_version_id' => $payload['privacy_version'],
            'type' => 'acknowledgement',
            'channel' => 'email',
        ]);
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
    }

    public function test_stale_policy_versions_are_rejected_without_creating_records(): void
    {
        $payload = $this->registrationPayload();
        $body = 'Updated fictional local terms.';
        DB::table('legal_versions')->insert([
            'document_slug' => 'terms',
            'version' => 'local-2',
            'body' => $body,
            'body_hash' => hash('sha256', $body),
            'effective_at' => now(),
        ]);

        $this->from(route('register'))->post(route('register.store'), $payload)
            ->assertRedirect(route('register'))->assertSessionHasErrors('policies');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('user_memberships', 0);
        $this->assertDatabaseCount('policy_acceptances', 0);

        $this->post(route('register.store'), $this->registrationPayload())->assertSessionHasNoErrors();
        $this->assertAuthenticated();
    }

    public function test_both_policy_choices_are_required_separately(): void
    {
        $payload = $this->registrationPayload();
        unset($payload['acknowledgement']);

        $this->post(route('register.store'), $payload)->assertSessionHasErrors('acknowledgement');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    /** @return array<string, int|string> */
    private function registrationPayload(): array
    {
        $versions = app(RegistrationPolicies::class)->current();

        return [
            'name' => 'Alon Dela Peña',
            'email' => 'alon@example.invalid',
            'password' => 'fictional workspace test phrase',
            'password_confirmation' => 'fictional workspace test phrase',
            'terms_version' => $versions['terms']->id,
            'privacy_version' => $versions['privacy']->id,
            'acceptance' => '1',
            'acknowledgement' => '1',
        ];
    }
}
