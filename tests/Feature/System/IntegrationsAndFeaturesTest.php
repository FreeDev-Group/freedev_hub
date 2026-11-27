<?php

namespace Tests\Feature\System;

use App\Enums\Feature;
use App\Enums\HealthStatus;
use App\Livewire\Mentees\Trainings;
use App\Livewire\System\Features as FeaturesPage;
use App\Livewire\System\Integrations;
use App\Models\AuditLog;
use App\Models\IntegrationSetting;
use App\Models\LearningPath;
use App\Models\Mentorship;
use App\Models\SystemHealthCheck;
use App\Models\Training;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Services\System\Features;
use App\Support\Navigation;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class IntegrationsAndFeaturesTest extends SystemTestCase
{
    private function pem(): string
    {
        openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]), $pem);

        return $pem;
    }

    private function configure(array $fields, bool $enabled = false)
    {
        return Livewire::actingAs($this->root)->test(Integrations::class)
            ->call('edit', 'github')
            ->set('fields', array_merge(['app_id' => '', 'client_id' => '', 'app_slug' => '', 'client_secret' => '', 'webhook_secret' => '', 'private_key' => ''], $fields))
            ->set('enabled', $enabled)
            ->call('save');
    }

    public function test_github_credentials_are_validated_encrypted_and_masked(): void
    {
        $this->configure(['app_id' => '123', 'private_key' => 'not a key'])->assertHasErrors('private_key');
        $this->configure(['app_id' => '123'], enabled: true)->assertHasErrors('enabled');

        $pem = $this->pem();
        $this->configure(['app_id' => '123', 'webhook_secret' => 'whsec-0123456789abcdef', 'private_key' => $pem], enabled: true)->assertHasNoErrors();

        $setting = IntegrationSetting::where('provider', 'github')->sole();
        $this->assertTrue($setting->enabled);
        $this->assertStringNotContainsString('whsec-0123456789abcdef', $setting->getRawOriginal('secrets'));
        $this->assertSame($pem, $setting->secrets['private_key']);
        $this->assertArrayNotHasKey('secrets', $setting->toArray());

        Livewire::actingAs($this->root)->test(Integrations::class)->assertDontSee('whsec-0123456789abcdef')->assertSee('••••••••');
        $this->assertStringNotContainsString('whsec', AuditLog::pluck('properties')->toJson());

        // Blank secrets keep stored values.
        $this->configure(['app_id' => '456'], enabled: true)->assertHasNoErrors();
        $this->assertSame('whsec-0123456789abcdef', $setting->fresh()->secrets['webhook_secret']);
    }

    public function test_connection_check_uses_signed_jwt_and_records_history(): void
    {
        $this->configure(['app_id' => '123', 'webhook_secret' => 'whsec-0123456789abcdef', 'private_key' => $this->pem()], enabled: true);

        Http::fake(['api.github.com/app' => Http::sequence()->push(['name' => 'FreeDev Hub'], 200)->push([], 401)]);
        Livewire::actingAs($this->root)->test(Integrations::class)->call('check', 'github');

        Http::assertSent(fn ($request) => $request->url() === 'https://api.github.com/app' && count(explode('.', str_replace('Bearer ', '', $request->header('Authorization')[0]))) === 3);
        $this->assertSame(HealthStatus::Ok, IntegrationSetting::first()->status);

        Livewire::actingAs($this->root)->test(Integrations::class)->call('check', 'github');
        $this->assertSame(HealthStatus::Failing, IntegrationSetting::first()->status);
        $this->assertSame(2, SystemHealthCheck::where('check', 'integration.github')->count());
    }

    public function test_disabling_weekly_reports_blocks_routes_navigation_and_actions_but_keeps_data(): void
    {
        $mentorship = Mentorship::factory()->create();
        $report = WeeklyReport::factory()->create(['mentee_id' => $mentorship->mentee_id]);

        Livewire::actingAs($this->root)->test(FeaturesPage::class)->call('toggle', Feature::WeeklyReports->value);
        $this->assertFalse(app(Features::class)->enabled(Feature::WeeklyReports));
        $this->assertTrue(AuditLog::where('action', 'features.disabled')->exists());

        $this->actingAs($mentorship->mentee)->get(route('reports.index'))->assertNotFound();
        $this->assertNotContains('reports.index', collect(Navigation::for($mentorship->mentee))->flatten(1)->pluck('route'));
        $this->assertModelExists($report);

        $this->actingAs($mentorship->mentor)->get(route('dashboard'))->assertOk()->assertDontSee('Weekly reports awaiting feedback');

        Livewire::actingAs($this->root)->test(FeaturesPage::class)->call('toggle', Feature::WeeklyReports->value);
        $this->actingAs($mentorship->mentee)->get(route('reports.index'))->assertOk();
    }

    public function test_disabling_learning_paths_blocks_path_assignment(): void
    {
        app(Features::class)->set(Feature::LearningPaths, false, $this->root);
        $mentorship = Mentorship::factory()->create();
        $path = LearningPath::factory()->create();
        $path->trainings()->attach(Training::factory()->create(), ['position' => 1]);

        $this->actingAs($mentorship->mentor)->get(route('trainings.paths'))->assertNotFound();

        Livewire::actingAs($mentorship->mentor)->test(Trainings::class, ['mentee' => $mentorship->mentee])
            ->set('item', 'path:'.$path->id)
            ->call('assign')
            ->assertHasErrors('item');
    }

    public function test_only_super_admins_toggle_features(): void
    {
        $admin = User::factory()->admin()->create();
        Livewire::actingAs($admin)->test(FeaturesPage::class)->assertForbidden();
    }
}
