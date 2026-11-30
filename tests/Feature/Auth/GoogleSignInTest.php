<?php

namespace Tests\Feature\Auth;

use App\Mail\EmailVerificationCode;
use App\Models\User;
use App\Support\RegistrationPolicies;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Tests\TestCase;

class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.enabled' => true, 'services.google.client_id' => 'test-client', 'services.google.client_secret' => 'test-secret']);
    }

    public function test_google_requires_configuration_and_rejects_invalid_state(): void
    {
        config(['services.google.client_secret' => null]);
        $this->get(route('google.redirect'))->assertNotFound();
        config(['services.google.client_secret' => 'test-secret']);
        $cancel = $this->get(route('google.redirect'))->assertRedirect();
        $this->get(route('google.callback', ['error' => 'access_denied', 'state' => $this->oauthQuery($cancel)['state']]))
            ->assertRedirect(route('login'))->assertSessionHasErrors('google');
        Socialite::forgetDrivers();
        $start = $this->get(route('google.redirect'))->assertRedirect();
        $this->assertArrayHasKey('code_challenge', $this->oauthQuery($start));
        $this->assertSame('S256', $this->oauthQuery($start)['code_challenge_method']);
        Socialite::forgetDrivers();
        $this->get(route('google.callback', ['state' => 'incorrect', 'code' => 'test-code']))
            ->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_google_is_hidden_and_disabled_even_with_credentials_when_the_flag_is_off(): void
    {
        config(['services.google.enabled' => false]);
        $this->seed();
        foreach (['login', 'register'] as $page) {
            $this->get(route($page))->assertInertia(fn (Assert $props) => $props
                ->where('googleAvailable', false)->where('googlePreview', false));
        }
        foreach (['google.redirect', 'google.callback', 'google.onboarding'] as $name) {
            $this->get(route($name))->assertNotFound();
        }
        $this->post(route('google.register'))->assertNotFound();

        $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);
        $this->get(route('profile.edit'))->assertInertia(fn (Assert $props) => $props->where('googleAvailable', false));
        $this->post(route('google.link'))->assertNotFound();
    }

    public function test_first_google_signin_requires_the_current_policies_then_creates_a_normal_account(): void
    {
        $this->seed();
        $this->finishGoogleFlow('fictional-applicant@gmail.com')->assertRedirect(route('google.onboarding'));
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
        $this->get(route('google.onboarding'))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('auth/GoogleOnboarding')
                ->where('email', 'fictional-applicant@gmail.com')->has('policies.terms'));
        $this->post(route('google.register'))->assertSessionHasErrors(['acceptance', 'acknowledgement']);
        $consents = $this->consents();
        $this->post(route('google.register'), array_replace($consents, ['terms_version' => 0]))
            ->assertSessionHasErrors('policies');
        $this->assertDatabaseCount('users', 0);

        $this->post(route('google.register'), $consents)->assertRedirect(route('dashboard'));
        $user = User::query()->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertSame('Normal', $user->membershipPlan());
        $this->assertSame(hash('sha256', 'google:fictional-subject'), $user->google_subject_hash);
        $this->assertDatabaseHas('policy_acceptances', ['user_id' => $user->id, 'type' => 'acceptance', 'legal_version_id' => $consents['terms_version'], 'channel' => 'google']);
        $this->assertDatabaseHas('policy_acceptances', ['user_id' => $user->id, 'type' => 'acknowledgement', 'legal_version_id' => $consents['privacy_version'], 'channel' => 'google']);

        $this->post(route('logout'));
        $this->finishGoogleFlow('fictional-alias@gmail.com')->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame('fictional-applicant@gmail.com', $user->fresh()->email);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_google_cannot_verify_email_ownership_for_third_party_mailboxes(): void
    {
        $this->seed();
        Mail::fake();
        $this->finishGoogleFlow('fictional-applicant@example.invalid')->assertRedirect(route('google.onboarding'));
        $this->post(route('google.register'), $this->consents())->assertRedirect(route('verification.notice'));
        $user = User::query()->sole();
        $this->assertFalse($user->hasVerifiedEmail());
        $this->get(route('dashboard'))->assertRedirect(route('verification.notice'));
        $code = Mail::sent(EmailVerificationCode::class)->sole()->code;
        $this->post(route('verification.code'), ['verification_code' => $code])->assertStatus(303);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_existing_email_must_be_explicitly_linked_after_password_confirmation(): void
    {
        $user = User::factory()->create(['email' => 'fictional-applicant@gmail.com']);
        $this->finishGoogleFlow($user->email)->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
        $this->assertNull($user->fresh()->google_subject_hash);
        $this->actingAs($user)->post(route('google.link'))->assertRedirect(route('password.confirm'));
        $this->withSession(['auth.password_confirmed_at' => time()]);
        $this->finishGoogleFlow('different-applicant@gmail.com', linking: true)
            ->assertRedirect(route('profile.edit'))->assertSessionHasErrors('google');
        $this->assertNull($user->fresh()->google_subject_hash);
        $this->finishGoogleFlow($user->email, linking: true)->assertRedirect(route('profile.edit'));
        $this->assertSame(hash('sha256', 'google:fictional-subject'), $user->fresh()->google_subject_hash);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $user->id, 'event' => 'security.google_linked']);
    }

    public function test_returning_google_users_cannot_skip_two_factor_or_sign_in_as_developer(): void
    {
        $user = User::factory()->create();
        $user->forceFill([
            'google_subject_hash' => hash('sha256', 'google:fictional-subject'),
            'two_factor_secret' => encrypt('test-secret'),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $this->finishGoogleFlow('fictional-applicant@gmail.com')->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
        $user->forceFill(['role' => 'developer'])->save();
        $this->finishGoogleFlow('fictional-applicant@gmail.com')->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->assertGuest();
    }

    public function test_a_google_subject_cannot_be_linked_to_two_accounts(): void
    {
        $existing = User::factory()->create();
        $hash = hash('sha256', 'google:fictional-subject');
        $existing->forceFill(['google_subject_hash' => $hash])->save();
        $user = User::factory()->create(['email' => 'fictional-applicant@gmail.com']);

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
        $this->finishGoogleFlow($user->email, linking: true)->assertRedirect(route('profile.edit'))->assertSessionHasErrors('google');
        $this->assertNull($user->fresh()->google_subject_hash);
        $this->assertSame($hash, $existing->fresh()->google_subject_hash);
    }

    private function finishGoogleFlow(string $email, bool $linking = false): TestResponse
    {
        Socialite::forgetDrivers();
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], '{"access_token":"fictional-token"}'),
            new Response(200, ['Content-Type' => 'application/json'], json_encode([
                'sub' => 'fictional-subject', 'name' => 'Fictional Google Applicant', 'email' => $email, 'email_verified' => true,
            ], JSON_THROW_ON_ERROR)),
        ]))]);
        Socialite::extend('google', static fn ($app) => new GoogleProvider(
            $app['request'], 'test-client', 'test-secret', config('services.google.redirect'),
        )->setHttpClient($client));
        $start = $linking ? $this->post(route('google.link')) : $this->get(route('google.redirect'));
        $state = $this->oauthQuery($start->assertRedirect())['state'];
        Socialite::forgetDrivers();

        return $this->get(route('google.callback', ['state' => $state, 'code' => 'test-code']));
    }

    private function oauthQuery(TestResponse $response): array
    {
        parse_str((string) parse_url($response->headers->get('Location'), PHP_URL_QUERY), $query);

        return $query;
    }

    private function consents(): array
    {
        $versions = app(RegistrationPolicies::class)->registrationProps();

        return [
            'acceptance' => 1, 'acknowledgement' => 1,
            'terms_version' => $versions['terms']['id'], 'privacy_version' => $versions['privacy']['id'],
        ];
    }
}
