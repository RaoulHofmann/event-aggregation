<?php

namespace Tests\Feature;

use App\Jobs\SendRegistrationAlert;
use App\Mail\PendingRegistrationMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class RegistrationAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.resend.key' => 'test-only-resend-key',
            'public-site.url' => 'https://eventjunction.app',
        ]);
    }

    public function test_alert_job_respects_delivery_budget_and_only_emails_pending_accounts(): void
    {
        Mail::fake();
        $applicant = User::factory()->create();
        (new SendRegistrationAlert($applicant->id))->handle();
        Mail::assertNothingSent();

        $applicant->forceFill(['account_status' => User::PENDING])->save();
        (new SendRegistrationAlert($applicant->id))->handle();
        Mail::assertNothingSent();

        $admin = User::factory()->create();
        $admin->forceFill(['is_platform_admin' => true, 'email' => 'operator@example.test'])->save();
        RateLimiter::increment('registration-alerts:delivery', 3600, 9);
        (new SendRegistrationAlert($applicant->id))->handle();
        (new SendRegistrationAlert($applicant->id))->handle();

        Mail::assertSentCount(1);
        Mail::assertSent(PendingRegistrationMail::class, fn ($mail) => $mail->hasTo('operator@example.test')
            && $mail->applicantEmail === $applicant->email
            && $mail->content()->with['reviewUrl'] === 'https://eventjunction.app/admin?status=pending');
    }
}
