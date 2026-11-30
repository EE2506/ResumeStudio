<?php

namespace Tests\Feature\Auth;

use App\Mail\EmailVerificationCode;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Laravel\Fortify\Features;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class VerificationNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::emailVerification());
    }

    public function test_sends_verification_notification(): void
    {
        Mail::fake();

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect(route('home'));

        Mail::assertSent(EmailVerificationCode::class, fn (EmailVerificationCode $mail) => $mail->hasTo($user->email)
            && preg_match('/^[0-9]{6}$/D', $mail->code) === 1);
    }

    public function test_does_not_send_verification_notification_if_email_is_verified(): void
    {
        Mail::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect(route('dashboard', absolute: false));

        Mail::assertNothingSent();
    }

    public function test_codes_verify_only_the_intended_account_once(): void
    {
        Mail::fake();
        Event::fake([Verified::class]);
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $this->actingAs($user)->post(route('verification.send'));
        $code = Mail::sent(EmailVerificationCode::class)->sole()->code;
        $stored = DB::table('email_verification_codes')->where('user_id', $user->id)->first();
        $this->assertSame(64, strlen($stored->digest));
        $this->assertNotSame($code, $stored->digest);
        $submit = route('verification.code');
        $this->actingAs($other)->postJson($submit, ['verification_code' => $code])->assertUnprocessable();
        $this->assertFalse($other->fresh()->hasVerifiedEmail());

        $this->actingAs($user)->post($submit, ['verification_code' => $code])->assertStatus(303);
        $this->actingAs($user->fresh())->post($submit, ['verification_code' => $code])->assertStatus(303);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertNotNull(DB::table('email_verification_codes')->where('user_id', $user->id)->value('consumed_at'));
        Event::assertDispatchedTimes(Verified::class, 1);
    }

    public function test_resend_replaces_the_code_and_expired_codes_and_limited_attempts_fail(): void
    {
        Mail::fake();
        $user = User::factory()->unverified()->create();
        $send = route('verification.send');
        $verify = route('verification.code');
        $this->actingAs($user)->post($send);
        $first = Mail::sent(EmailVerificationCode::class)->sole()->code;
        $this->post($send)->assertSessionHas('verificationDelivery', 'verification-cooldown');
        Mail::assertSentCount(1);

        $this->travel(60)->seconds();
        $this->post($send);
        $second = Mail::sent(EmailVerificationCode::class)->last()->code;
        $this->assertNotSame($first, $second);
        $this->post($verify, ['verification_code' => $first])
            ->assertSessionHasErrors('verification_code')->assertSessionMissing('_old_input.verification_code');
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson($verify, ['verification_code' => $first])->assertUnprocessable();
        }
        $this->postJson($verify, ['verification_code' => $second])->assertUnprocessable();

        $this->travel(60)->seconds();
        $this->post($send);
        $third = Mail::sent(EmailVerificationCode::class)->last()->code;
        $this->travel(300)->seconds();
        $this->postJson($verify, ['verification_code' => $third])->assertUnprocessable();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_resend_enforces_the_rolling_hour_limit_and_never_uses_log_mail(): void
    {
        Mail::fake();
        $user = User::factory()->unverified()->create();
        $send = route('verification.send');
        config(['mail.default' => 'log']);
        $this->actingAs($user)->post($send)->assertSessionHas('verificationDelivery', 'verification-delivery-unavailable');
        Mail::assertNothingSent();
        config(['mail.default' => 'array']);

        for ($sent = 0; $sent < 5; $sent++) {
            $this->post($send);
            $this->travel(61)->seconds();
        }
        Mail::assertSentCount(5);
        $this->travel(10)->minutes();
        $this->post($send)->assertSessionHas('verificationDelivery', 'verification-hourly-limit');
        Mail::assertSentCount(5);
        $this->travel(60)->minutes();
        $this->post($send);
        Mail::assertSentCount(6);
    }

    public function test_delivery_failure_is_reported_and_cannot_leave_a_usable_code(): void
    {
        config(['mail.default' => 'array']);
        Mail::shouldReceive('mailer')->with('array')->once()
            ->andThrow(new TransportException('Synthetic test failure'));
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->post(route('verification.send'))
            ->assertRedirect()->assertSessionHas('verificationDelivery', 'verification-delivery-failed');
        $this->assertNotNull(DB::table('email_verification_codes')->where('user_id', $user->id)->value('consumed_at'));
    }
}
