<?php

namespace Tests\Feature\Mentorship\Advanced;

use App\Actions\Onboarding\ApproveOnboarding;
use App\Actions\Onboarding\CompleteOnboardingStep;
use App\Actions\Onboarding\SendOnboardingReminders;
use App\Actions\Onboarding\SyncOnboarding;
use App\Enums\NotificationType;
use App\Livewire\Mentees\Onboarding as MenteeOnboardingTab;
use App\Livewire\Onboarding\Index;
use App\Models\DevelopmentGoal;
use App\Models\GitHubAccount;
use App\Models\InitialAssessment;
use App\Models\OnboardingStep;
use App\Models\SkillAssessment;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Services\Mentorship\OnboardingProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use MentorshipTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMentorship();
    }

    private function checklist(?User $mentee = null): array
    {
        app()->forgetInstance(OnboardingProgress::class);

        return app(OnboardingProgress::class)->checklist(($mentee ?? $this->mentee)->fresh());
    }

    private function row(array $checklist, string $key): array
    {
        return collect($checklist['rows'])->first(fn ($r) => $r['step']->key === $key);
    }

    /** Fulfils every required step except the mentee confirmation and approval. */
    private function fulfilAutomaticSteps(): void
    {
        $this->mentee->update(['timezone' => 'Africa/Kinshasa']);
        InitialAssessment::create(['mentee_id' => $this->mentee->id, 'assessor_id' => $this->mentor->id, 'status' => 'published', 'assessed_on' => today(), 'published_at' => now()]);
        DevelopmentGoal::factory()->create(['mentee_id' => $this->mentee->id]);
        TrainingAssignment::factory()->create(['mentee_id' => $this->mentee->id]);
    }

    public function test_a_new_mentee_gets_a_checklist_with_automatic_progress(): void
    {
        $checklist = $this->checklist();

        $this->assertTrue($this->row($checklist, 'account_activation')['done']);
        $this->assertFalse($this->row($checklist, 'profile_completion')['done']);
        $this->assertFalse($checklist['completed']);
        // 6 applicable required steps (GitHub not required) + mentor approval.
        $this->assertSame(7, $checklist['total']);
        $this->assertSame(1, $checklist['done']);
        $this->assertSame(today()->addDays(14)->toDateString(), $checklist['onboarding']->due_on->toDateString());
    }

    public function test_github_is_only_required_when_the_learning_path_needs_it(): void
    {
        $this->assertFalse($this->row($this->checklist(), 'github_connection')['applicable']);

        $this->checklist()['onboarding']->update(['requires_github' => true]);
        $checklist = $this->checklist();
        $this->assertTrue($this->row($checklist, 'github_connection')['applicable']);
        $this->assertSame(8, $checklist['total']);

        GitHubAccount::create(['user_id' => $this->mentee->id, 'github_id' => 42, 'login' => 'mia', 'verified_at' => now()]);
        $this->assertTrue($this->row($this->checklist(), 'github_connection')['done']);
    }

    public function test_mentee_confirms_manual_step_and_mentor_is_notified(): void
    {
        $onboarding = $this->checklist()['onboarding'];
        $step = OnboardingStep::where('key', 'freedev_resources')->first();

        app(CompleteOnboardingStep::class)->handle($this->mentee, $onboarding, $step);

        $this->assertTrue($this->row($this->checklist(), 'freedev_resources')['done']);
        $this->assertContains(NotificationType::OnboardingProgress->value, $this->kinds($this->mentor));

        // Automatic steps cannot be ticked by hand; mentee steps cannot be ticked by the mentor.
        $this->expectException(ValidationException::class);
        app(CompleteOnboardingStep::class)->handle($this->mentee, $onboarding, OnboardingStep::where('key', 'initial_assessment')->first());
    }

    public function test_mentor_cannot_tick_mentee_steps(): void
    {
        $this->expectException(ValidationException::class);
        app(CompleteOnboardingStep::class)->handle($this->mentor, $this->checklist()['onboarding'], OnboardingStep::where('key', 'freedev_resources')->first());
    }

    public function test_sync_records_automatic_steps_once_and_notifies_readiness_once(): void
    {
        $this->fulfilAutomaticSteps();
        app(CompleteOnboardingStep::class)->handle($this->mentee, $this->checklist()['onboarding'], OnboardingStep::where('key', 'freedev_resources')->first());

        app(SyncOnboarding::class)->handle();
        app(SyncOnboarding::class)->handle();

        $onboarding = $this->checklist()['onboarding'];
        $this->assertSame(6, $onboarding->completions()->count(), 'five observed automatic steps (no GitHub account) + the manual one');
        $ready = $this->mentor->notifications()->where('data->kind', NotificationType::OnboardingProgress->value)->get()
            ->filter(fn ($n) => str_contains($n->data['title'], 'ready'));
        $this->assertCount(1, $ready);
        $this->assertTrue($this->checklist()['ready']);
    }

    public function test_approval_requires_every_required_step_and_never_validates_competencies(): void
    {
        $onboarding = $this->checklist()['onboarding'];

        try {
            app(ApproveOnboarding::class)->handle($this->mentor, $onboarding);
            $this->fail('Approved too early');
        } catch (ValidationException) {
            $this->assertNull($onboarding->fresh()->completed_at);
        }

        $this->fulfilAutomaticSteps();
        app(CompleteOnboardingStep::class)->handle($this->mentee, $onboarding, OnboardingStep::where('key', 'freedev_resources')->first());
        $assessmentsBefore = SkillAssessment::count();

        app(ApproveOnboarding::class)->handle($this->mentor, $onboarding->fresh(), 'Welcome aboard');

        $this->assertNotNull($onboarding->fresh()->completed_at);
        $this->assertSame($this->mentor->id, $onboarding->fresh()->completed_by);
        $this->assertSame($assessmentsBefore, SkillAssessment::count(), 'onboarding does not create competency assessments');
        $this->assertContains(NotificationType::OnboardingCompleted->value, $this->kinds($this->mentee));
        $this->assertContains(NotificationType::OnboardingCompleted->value, $this->kinds($this->admin));
        $this->assertSame(100, $this->checklist()['percent']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'onboarding.approved']);
    }

    public function test_reminders_follow_configured_intervals_without_duplicates(): void
    {
        $this->checklist();
        $reminders = fn () => $this->mentee->notifications()->where('data->kind', NotificationType::OnboardingReminder->value)->count();

        app(SendOnboardingReminders::class)->handle();
        $this->assertSame(0, $reminders(), 'not before reminder_after_days');

        $this->travel(4)->days();
        app(SendOnboardingReminders::class)->handle();
        app(SendOnboardingReminders::class)->handle();
        $this->assertSame(1, $reminders());

        $this->travel(7)->days();
        app(SendOnboardingReminders::class)->handle();
        $this->assertSame(2, $reminders());
    }

    public function test_access_rules_and_former_mentor(): void
    {
        $onboarding = $this->checklist()['onboarding'];
        $newMentor = User::factory()->mentor()->create();
        $stranger = User::factory()->mentee()->create();

        $this->assertTrue($this->mentor->can('manage', $onboarding));
        $this->assertTrue($this->admin->can('view', $onboarding));
        $this->assertFalse($this->admin->can('manage', $onboarding), 'approval belongs to the mentor');
        $this->assertFalse($stranger->can('view', $onboarding));

        $this->reassign($this->mentee, $newMentor);
        $onboarding = $onboarding->fresh();
        $this->assertFalse($this->mentor->can('view', $onboarding));
        $this->assertFalse($this->mentor->can('manage', $onboarding));
        $this->assertTrue($newMentor->can('manage', $onboarding));
    }

    public function test_monitoring_pages_are_scoped(): void
    {
        $other = User::factory()->mentee()->create(['name' => 'Otto Other']);
        $this->pair(User::factory()->mentor()->create(), $other);

        Livewire::actingAs($this->mentor)->test(Index::class)->assertSee('Mia Mentee')->assertDontSee('Otto Other');
        Livewire::actingAs($this->admin)->test(Index::class)->assertSee('Mia Mentee')->assertSee('Otto Other');
        $this->actingAs($this->mentee)->get(route('onboarding.index'))->assertForbidden();
        $this->actingAs($this->mentor)->get(route('onboarding.index'))->assertOk();

        Livewire::actingAs($this->mentee)->test(MenteeOnboardingTab::class, ['mentee' => $this->mentee])->assertOk()->assertSee('Introduction to FreeDev resources');
        Livewire::actingAs($this->mentee)->test(MenteeOnboardingTab::class, ['mentee' => $this->mentee])
            ->call('approve')->assertForbidden();
    }
}
