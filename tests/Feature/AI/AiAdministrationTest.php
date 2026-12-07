<?php

namespace Tests\Feature\AI;

use App\Enums\Feature;
use App\Enums\HealthStatus;
use App\Livewire\System\Ai;
use App\Models\AiMessage;
use App\Models\AiUsageLog;
use App\Models\AuditLog;
use App\Models\SystemHealthCheck;
use App\Models\User;
use App\Services\AI\AIPrompt;
use App\Services\AI\AISettings;
use App\Services\System\Features;
use App\Services\System\HealthMonitor;
use App\Services\System\SystemSettings;
use App\Support\Navigation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class AiAdministrationTest extends AiTestCase
{
    private User $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = User::factory()->superAdmin()->create();
        session()->put('auth.password_confirmed_at', time());
    }

    private function form(array $overrides = [])
    {
        return Livewire::actingAs($this->root)->test(Ai::class)->set(array_merge([
            'provider' => 'ollama',
            'models' => ['qwen3:1.7b', 'qwen3:4b-instruct'],
            'default_model' => 'qwen3:4b-instruct',
            'timeout' => '240',
            'context_length' => '4096',
            'max_output' => '512',
            'daily_user_limit' => '50',
            'max_concurrent' => '1',
            'retention_days' => '30',
            'system_prompt' => '',
        ], $overrides));
    }

    public function test_only_super_administrators_with_2fa_reach_the_page(): void
    {
        $this->actingAs($this->root)->get(route('system.ai'))->assertOk()->assertSee(__('Test AI connection'));
        $this->assertContains('system.ai', collect(Navigation::for($this->root))->flatten(1)->pluck('route')->all());

        foreach ([User::factory()->admin()->create(), User::factory()->mentor()->create(), User::factory()->mentee()->create()] as $user) {
            $this->actingAs($user)->get(route('system.ai'))->assertForbidden();
            $this->assertNotContains('system.ai', collect(Navigation::for($user))->flatten(1)->pluck('route')->all());
        }

        // Mandatory 2FA is preserved.
        $this->actingAs(User::factory()->superAdmin(twoFactor: false)->create())->get(route('system.ai'))->assertRedirect();
    }

    public function test_settings_are_validated_saved_audited_and_applied(): void
    {
        $this->form(['models' => [], 'default_model' => 'x'])->call('save')->assertHasErrors(['ai.models', 'ai.default_model']);
        $this->form(['default_model' => 'not-offered'])->call('save')->assertHasErrors('ai.default_model');
        $this->form(['timeout' => '5000', 'max_output' => '9000', 'max_concurrent' => '0'])->call('save')->assertHasErrors(['ai.timeout', 'ai.max_output', 'ai.max_concurrent']);
        $this->form(['models' => ['bad model; rm -rf']])->call('save')->assertHasErrors('ai.models.0');
        $this->form(['provider' => 'openai'])->call('save')->assertHasErrors('ai.provider');

        $this->form(['system_prompt' => 'You are a strict Laravel tutor.'])->call('save')->assertHasNoErrors();

        $settings = app(AISettings::class);
        $this->assertSame(['qwen3:1.7b', 'qwen3:4b-instruct'], $settings->models());
        $this->assertSame('qwen3:4b-instruct', $settings->defaultModel());
        $this->assertSame([240, 4096, 512, 50, 1, 30], [$settings->timeout(), $settings->contextLength(), $settings->maxTokens(), $settings->dailyUserLimit(), $settings->maxConcurrent(), $settings->retentionDays()]);
        $this->assertStringStartsWith('You are a strict Laravel tutor.', app(AIPrompt::class)->for(User::factory()->mentee()->create()));

        $audit = AuditLog::where('action', 'settings.ai_updated')->sole();
        $change = $audit->properties['changes']['ai.max_output'];
        $this->assertCount(2, $change);
        $this->assertSame(256, $change['from']);
        $this->assertSame(512, $change['to']);

        // Revert restores the previous values.
        Livewire::actingAs($this->root)->test(Ai::class)->call('revert');
        $this->assertSame(256, app(AISettings::class)->maxTokens());
    }

    public function test_endpoint_is_server_controlled(): void
    {
        // No form field, no setting: AI_BASE_URL (+ AI_ALLOWED_HOSTS) only.
        $this->assertFalse(property_exists(Ai::class, 'endpoint'));
        $this->actingAs($this->root)->get(route('system.ai'))->assertSee('http://127.0.0.1:11434');
        $this->assertSame('http://127.0.0.1:11434', config('ai.providers.ollama.base_url'));
        $this->assertArrayNotHasKey('ai.base_url', SystemSettings::definitions()['ai']);
    }

    public function test_enable_and_disable_the_module(): void
    {
        config(['ai.enabled' => false]);
        $page = Livewire::actingAs($this->root)->test(Ai::class)->assertSee(__('Disabled'));

        $page->call('toggle');
        $this->assertTrue(app(Features::class)->enabled(Feature::AiAssistant));
        $page->call('toggle');
        $this->assertFalse(app(Features::class)->enabled(Feature::AiAssistant));

        $this->assertSame(['features.enabled', 'features.disabled'], AuditLog::orderBy('id')->pluck('action')->all());
    }

    public function test_sensitive_actions_require_a_recent_password_confirmation(): void
    {
        session()->put('auth.password_confirmed_at', time() - 3600);

        $this->form()->call('save')->assertRedirect(route('password.confirm'));
        Livewire::actingAs($this->root)->test(Ai::class)->call('toggle')->assertRedirect(route('password.confirm'));
        $this->assertSame(0, AuditLog::count());
    }

    public function test_connection_test_records_status_and_installed_models(): void
    {
        Http::fake([
            '127.0.0.1:11434/api/version' => Http::response(['version' => '0.12.3']),
            '127.0.0.1:11434/api/tags' => Http::response(['models' => [['name' => 'qwen3:1.7b'], ['name' => 'qwen3:4b-instruct']]]),
        ]);

        Livewire::actingAs($this->root)->test(Ai::class)->call('testConnection')
            ->assertSee('0.12.3')
            ->assertSee('qwen3:4b-instruct');

        $check = SystemHealthCheck::where('check', 'ai.provider')->sole();
        $this->assertSame(HealthStatus::Ok, $check->status);
        $this->assertSame(['qwen3:1.7b', 'qwen3:4b-instruct'], $check->meta['models']);
        $this->assertSame(1, AuditLog::where('action', 'ai.connection_tested')->count());

        // The general health checks never call Ollama.
        app(HealthMonitor::class)->run();
        $this->assertNotContains('ai.provider', array_keys(app(HealthMonitor::class)->latest()->all()));
        Http::assertSentCount(2);
    }

    public function test_connection_test_reports_failures(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect'));

        Livewire::actingAs($this->root)->test(Ai::class)->call('testConnection');

        $this->assertSame(HealthStatus::Failing, SystemHealthCheck::where('check', 'ai.provider')->sole()->status);
    }

    public function test_monitoring_shows_real_usage(): void
    {
        $answer = $this->queuedAnswer();
        AiUsageLog::query()->update(['status' => 'completed', 'prompt_tokens' => 100, 'completion_tokens' => 50, 'duration_ms' => 4000]);
        AiUsageLog::create(['provider' => 'ollama', 'model' => 'm', 'status' => 'failed', 'error_code' => 'timeout']);
        AiMessage::whereKey($answer->id)->update(['status' => 'generating']);

        Livewire::actingAs($this->root)->test(Ai::class)
            ->assertViewHas('stats', fn ($stats) => $stats['total'] === 2 && $stats['completed'] === 1 && $stats['failed'] === 1
                && $stats['average_ms'] === 4000 && $stats['prompt_tokens'] === 100 && $stats['completion_tokens'] === 50)
            ->assertViewHas('pending', ['queued' => 0, 'generating' => 1])
            ->assertSee('4.0 s');
    }
}
