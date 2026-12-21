<?php

namespace Tests\Feature\Communication;

use App\Enums\ProjectRole;
use App\Livewire\Messages\Workspace;
use App\Models\User;
use App\Services\System\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AttachmentsTest extends TestCase
{
    use CommunicationTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPeople();
        Storage::fake('local');
    }

    public function test_files_are_stored_privately_and_downloaded_by_readers_only(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);
        $message = $this->send($this->mentor, $conversation, 'Spec attached', ['files' => [
            UploadedFile::fake()->create('spec.pdf', 20, 'application/pdf'),
            UploadedFile::fake()->image('screen.png'),
        ]]);
        [$pdf, $image] = $message->attachments()->orderBy('id')->get()->all();

        $this->assertSame('local', $pdf->disk);
        Storage::disk('local')->assertExists($pdf->path);

        $this->actingAs($this->mentee)->get(route('message-attachments.show', $pdf))
            ->assertOk()->assertDownload('spec.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->mentee)->get(route('message-attachments.show', ['attachment' => $image, 'inline' => 1]))
            ->assertOk()->assertHeader('Content-Type', 'image/png');

        foreach ([$this->admin, User::factory()->mentee()->create(), User::factory()->superAdmin()->create()] as $outsider) {
            $this->actingAs($outsider)->get(route('message-attachments.show', $pdf))->assertForbidden();
        }
    }

    public function test_former_project_members_lose_file_access(): void
    {
        $project = $this->project([[$this->mentor, ProjectRole::Lead], [$this->mentee, ProjectRole::Member]]);
        $message = $this->send($this->mentor, $this->projectChannel($project), 'Logo', ['files' => [UploadedFile::fake()->image('logo.png')]]);
        $file = $message->attachments()->first();

        $this->actingAs($this->mentee)->get(route('message-attachments.show', $file))->assertOk();
        $project->memberships()->where('user_id', $this->mentee->id)->delete();
        $this->actingAs($this->mentee)->get(route('message-attachments.show', $file))->assertForbidden();
    }

    public function test_type_and_size_are_validated(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);

        try {
            $this->send($this->mentor, $conversation, 'Script', ['files' => [UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload')]]);
            $this->fail('Executable accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('files.0', $e->errors());
        }

        app(SystemSettings::class)->update('communication', ['communication.attachment_max_kb' => 100, 'communication.attachment_max_files' => 1], null);

        try {
            $this->send($this->mentor, $conversation, 'Big', ['files' => [UploadedFile::fake()->create('big.pdf', 200, 'application/pdf')]]);
            $this->fail('Oversized file accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('files.0', $e->errors());
        }

        $this->expectException(ValidationException::class);
        $this->send($this->mentor, $conversation, 'Two', ['files' => [UploadedFile::fake()->create('a.pdf', 5, 'application/pdf'), UploadedFile::fake()->create('b.pdf', 5, 'application/pdf')]]);
    }

    public function test_upload_from_the_composer(): void
    {
        $conversation = $this->direct($this->mentor, $this->mentee);

        Livewire::actingAs($this->mentee)->test(Workspace::class, ['conversation' => $conversation])
            ->set('uploads', [UploadedFile::fake()->create('report.pdf', 15, 'application/pdf')])
            ->call('send')
            ->assertHasNoErrors()
            ->assertSee('report.pdf');

        $this->assertDatabaseHas('message_attachments', ['original_name' => 'report.pdf', 'user_id' => $this->mentee->id]);
    }
}
