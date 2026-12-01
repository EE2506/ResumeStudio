<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use App\Support\WorkspaceAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StagingAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_staging_requires_https_and_valid_access_credentials_even_for_health_checks(): void
    {
        $this->app->instance('env', 'staging');
        config(['app.debug' => false, 'resume-studio.staging_access_sha256' => null]);
        $this->get('https://localhost/up')->assertServiceUnavailable();

        $password = 'fictional staging test credential';
        config(['resume-studio.staging_access_sha256' => hash('sha256', $password)]);
        $this->get('http://localhost/up')->assertForbidden();
        $this->get('https://localhost/up')->assertUnauthorized()
            ->assertHeader('WWW-Authenticate', 'Basic realm="Resume Studio Staging"');
        $this->withServerVariables(['PHP_AUTH_USER' => 'staging', 'PHP_AUTH_PW' => 'wrong'])
            ->get('https://localhost/up')->assertUnauthorized();

        $this->withServerVariables(['PHP_AUTH_USER' => 'staging', 'PHP_AUTH_PW' => $password])
            ->get('https://localhost/up')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        config(['app.debug' => true]);
        $this->get('https://localhost/up')->assertServiceUnavailable();
    }

    public function test_workspace_access_is_opt_in_on_staging_and_stays_disabled_in_production(): void
    {
        $password = 'fictional staging workspace credential';
        $this->app->instance('env', 'staging');
        config([
            'app.debug' => false,
            'resume-studio.staging_access_sha256' => hash('sha256', $password),
            'resume-studio.staging_enabled' => false,
        ]);

        $this->actingAs(User::factory()->create())
            ->withHeader('Sec-Fetch-Site', 'same-origin')
            ->withServerVariables(['PHP_AUTH_USER' => 'staging', 'PHP_AUTH_PW' => $password]);
        $this->post('https://localhost/documents', ['title' => 'Sample résumé'])->assertNotFound();

        config(['resume-studio.staging_enabled' => true]);
        $this->post('https://localhost/documents', ['title' => 'Sample résumé'])->assertRedirect();
        $this->assertDatabaseCount('documents', 1);
        $this->get('https://localhost/dev')->assertNotFound();

        $this->app->instance('env', 'production');
        $this->assertFalse(WorkspaceAvailability::enabled());
        $this->get('https://localhost/documents/'.Document::query()->sole()->id)->assertNotFound();
    }
}
