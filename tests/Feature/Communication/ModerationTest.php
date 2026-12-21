<?php

namespace Tests\Feature\Communication;

use App\Actions\Communication\ReportMessage;
use App\Actions\Communication\ResolveReport;
use App\Actions\Communication\RunCommunicationMaintenance;
use App\Enums\ProjectRole;
use App\Enums\ReportStatus;
use App\Livewire\Messages\Moderation;
use App\Livewire\System\Communication;
use App\Models\AuditLog;
use App\Models\Message;
use App\Models\MessageReport;
use App\Models\User;
use App\Services\System\SystemSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    use CommunicationTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPeople();
    }

    public function test_moderators_see_only_the_reported_message(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $this->send($this->mentor, $conversation, 'An ordinary private remark');
        $offensive = $this->send($this->mentor, $conversation, 'Something offensive');

        app(ReportMessage::class)->handle($this->mentee, $offensive, 'harassment', 'Not acceptable');

        Livewire::actingAs($this->admin)->test(Moderation::class)
            ->assertSee('Something offensive')
            ->assertDontSee('An ordinary private remark')
            ->assertSee(__('Private conversation'));

        $this->assertDatabaseHas('audit_logs', ['action' => 'communication.message_reported']);
        Livewire::actingAs($this->mentor)->test(Moderation::class)->assertForbidden();
    }

    public function test_reports_require_access_and_are_unique(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $message = $this->send($this->mentor, $conversation, 'Hello');

        try {
            app(ReportMessage::class)->handle(User::factory()->mentee()->create(), $message, 'spam', null);
            $this->fail('Outsider could report');
        } catch (AuthorizationException) {
        }

        try {
            app(ReportMessage::class)->handle($this->mentor, $message, 'spam', null);
            $this->fail('Own message reported');
        } catch (AuthorizationException) {
        }

        app(ReportMessage::class)->handle($this->mentee, $message, 'spam', null);
        $this->expectException(ValidationException::class);
        app(ReportMessage::class)->handle($this->mentee, $message, 'spam', null);
    }

    public function test_removing_a_reported_message_is_audited_and_closes_reports(): void
    {
        Storage::fake('local');
        $peer = User::factory()->mentee()->create();
        $project = $this->project([[$this->mentor, ProjectRole::Lead], [$this->mentee, ProjectRole::Member], [$peer, ProjectRole::Member]]);
        $message = $this->send($peer, $this->projectChannel($project), 'Spam link', ['files' => [UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')]]);
        $report = app(ReportMessage::class)->handle($this->mentee, $message, 'spam', null);
        app(ReportMessage::class)->handle($this->mentor, $message, 'spam', null);

        app(ResolveReport::class)->handle($this->admin, $report, true, 'Removed as spam');

        $this->assertTrue($message->fresh()->isDeleted());
        $this->assertSame(0, MessageReport::where('status', ReportStatus::Open->value)->count(), 'every open report of the message is closed');
        $this->assertDatabaseHas('audit_logs', ['action' => 'communication.message_removed', 'subject_id' => $message->id, 'user_id' => $this->admin->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'communication.report_resolved']);
        $this->assertStringNotContainsString('Spam link', AuditLog::pluck('properties')->toJson(), 'audit has no message content');
    }

    public function test_reporters_cannot_resolve_their_own_reports(): void
    {
        $otherAdmin = User::factory()->admin()->create();
        $message = $this->send($otherAdmin, $this->direct($otherAdmin, $this->admin), 'Hi');
        $report = app(ReportMessage::class)->handle($this->admin, $message, 'other', null);

        $this->expectException(AuthorizationException::class);
        app(ResolveReport::class)->handle($this->admin, $report, false, null);
    }

    public function test_super_admin_configures_limits_without_access_to_messages(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $conversation = $this->direct($this->mentor, $this->mentee);
        $this->send($this->mentor, $conversation, 'Private mentoring content');

        $this->actingAs($superAdmin)->withSession(['auth.password_confirmed_at' => time()]);
        Livewire::test(Communication::class)
            ->assertDontSee('Private mentoring content')
            ->set('retention_days', '180')->set('attachment_max_files', '3')
            ->call('save')->assertHasNoErrors();

        $this->assertSame(180, app(SystemSettings::class)->get('communication.retention_days'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'system.communication_settings_updated', 'user_id' => $superAdmin->id]);
        $this->get(route('messages.index', $conversation))->assertForbidden();
        $this->get(route('communication.moderation'))->assertForbidden();

        Livewire::actingAs($this->admin)->test(Communication::class)->assertForbidden();
    }

    public function test_retention_removes_old_messages_and_files_but_keeps_reported_ones(): void
    {
        Storage::fake('local');
        $conversation = $this->direct($this->mentor, $this->mentee);
        $old = $this->send($this->mentor, $conversation, 'Old', ['files' => [UploadedFile::fake()->create('old.pdf', 5, 'application/pdf')]]);
        $reported = $this->send($this->mentor, $conversation, 'Old but reported');
        app(ReportMessage::class)->handle($this->mentee, $reported, 'other', null);
        $path = $old->attachments()->first()->path;
        Message::whereKey([$old->id, $reported->id])->update(['created_at' => now()->subDays(40)]);
        $recent = $this->send($this->mentor, $conversation, 'Recent');

        $this->assertSame(['messages' => 0, 'files' => 0], app(RunCommunicationMaintenance::class)->handle(), 'kept forever by default');

        app(SystemSettings::class)->update('communication', ['communication.retention_days' => 30], null);
        $result = app(RunCommunicationMaintenance::class)->handle();

        $this->assertSame(1, $result['messages']);
        $this->assertModelMissing($old);
        $this->assertModelExists($reported);
        $this->assertModelExists($recent);
        Storage::disk('local')->assertMissing($path);
    }
}
