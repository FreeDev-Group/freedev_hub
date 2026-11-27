<?php

namespace Tests\Feature\Evaluations;

use App\Enums\EvaluationStatus;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Livewire\Evaluations\Index as EvaluationIndex;
use App\Livewire\Evaluations\Show;
use App\Livewire\Projects\Evaluations;
use App\Livewire\Projects\Settings;
use App\Models\EvaluationTemplate;
use App\Models\Project;
use App\Models\ProjectEvaluation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private Project $project;

    private User $lead;

    private User $mentee;

    private User $teammate;

    private EvaluationTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mentee = User::factory()->mentee()->create();
        $this->teammate = User::factory()->mentee()->create();
        $this->project = Project::factory()->withLead()->withMentees([$this->mentee, $this->teammate])->create(['status' => ProjectStatus::Completed]);
        $this->lead = $this->project->leads()->first();
        $this->template = EvaluationTemplate::factory()->default()->withDefaultCriteria()->create();
    }

    private function start(User $mentee): ProjectEvaluation
    {
        Livewire::actingAs($this->lead)->test(Evaluations::class, ['project' => $this->project])
            ->call('start', $mentee->id)
            ->assertHasNoErrors();

        return ProjectEvaluation::where('mentee_id', $mentee->id)->firstOrFail();
    }

    /**
     * @param  list<int>  $values
     */
    private function fill(ProjectEvaluation $evaluation, array $values, bool $feedback = true)
    {
        $component = Livewire::actingAs($this->lead)->test(Show::class, ['evaluation' => $evaluation]);

        foreach ($evaluation->scores()->get()->values() as $i => $row) {
            $component->set("scores.{$row->id}.score", $values[$i] ?? '');
        }

        if ($feedback) {
            $component->set('strengths', 'Clean code')->set('weaknesses', 'Late questions')->set('recommendations', 'Ask earlier');
        }

        return $component;
    }

    public function test_lead_starts_evaluation_with_snapshot_of_template_criteria(): void
    {
        $evaluation = $this->start($this->mentee);

        $this->assertSame(EvaluationStatus::Draft, $evaluation->status);
        $this->assertSame($this->template->name, $evaluation->template_name);
        $this->assertSame(array_values(EvaluationTemplate::DEFAULT_CRITERIA), $evaluation->scores->pluck('weight')->all());

        // Idempotent: starting again returns the same evaluation.
        $this->start($this->mentee);
        $this->assertSame(1, ProjectEvaluation::count());

        // Later template changes do not alter the snapshot.
        $this->template->criteria()->first()->update(['name' => 'Renamed', 'weight' => 30]);
        $this->assertSame('Technical skills', $evaluation->scores()->first()->criterion_name);
        $this->assertSame(20, $evaluation->scores()->first()->weight);
    }

    public function test_draft_saves_partial_scores_and_publish_computes_weighted_score(): void
    {
        $evaluation = $this->start($this->mentee);

        $this->fill($evaluation, [8, 7], feedback: false)->call('saveDraft')->assertHasNoErrors();
        $evaluation->refresh();
        $this->assertSame(EvaluationStatus::Draft, $evaluation->status);
        $this->assertNull($evaluation->final_score);
        $this->assertSame(8, $evaluation->scores()->first()->score);

        $this->fill($evaluation, [8, 7], feedback: false)->call('publish')->assertHasErrors(['strengths']);
        $this->assertSame(EvaluationStatus::Draft, $evaluation->fresh()->status);

        // 8*20 + 7*15 + 8*15 + 6*10 + 7*10 + 8*10 + 9*10 + 8*5 + 5*5 = 750 → 75.00
        $this->fill($evaluation, [8, 7, 8, 6, 7, 8, 9, 8, 5])->call('publish')->assertHasNoErrors();

        $evaluation->refresh();
        $this->assertSame(EvaluationStatus::Published, $evaluation->status);
        $this->assertSame('75.00', $evaluation->final_score);
        $this->assertSame($this->lead->id, $evaluation->published_by);
        $this->assertNotNull($evaluation->published_at);
    }

    public function test_scores_must_be_between_0_and_10_and_all_scored_to_publish(): void
    {
        $evaluation = $this->start($this->mentee);
        $first = $evaluation->scores()->first();

        $this->fill($evaluation, [11])->call('saveDraft')->assertHasErrors("scores.{$first->id}.score");
        $this->fill($evaluation, [8, 7, 8])->call('publish')->assertHasErrors();
        $this->assertSame(EvaluationStatus::Draft, $evaluation->fresh()->status);
    }

    public function test_published_evaluation_is_final(): void
    {
        $evaluation = $this->start($this->mentee);
        $this->fill($evaluation, array_fill(0, 9, 10))->call('publish')->assertHasNoErrors();

        Livewire::actingAs($this->lead)->test(Show::class, ['evaluation' => $evaluation->fresh()])
            ->call('saveDraft')->assertForbidden();

        $this->assertSame('100.00', $evaluation->fresh()->final_score);
    }

    public function test_evaluations_require_completed_project(): void
    {
        $this->project->update(['status' => ProjectStatus::Active]);

        Livewire::actingAs($this->lead)->test(Evaluations::class, ['project' => $this->project])
            ->call('start', $this->mentee->id)
            ->assertHasErrors('evaluation');

        $this->assertSame(0, ProjectEvaluation::count());
    }

    public function test_only_lead_mentors_evaluate(): void
    {
        $outsider = User::factory()->mentor()->create();
        Livewire::actingAs($outsider)->test(Evaluations::class, ['project' => $this->project])->assertForbidden();

        $others = [$outsider, User::factory()->admin()->create(), $this->mentee];

        foreach (array_slice($others, 1) as $user) {
            Livewire::actingAs($user)->test(Evaluations::class, ['project' => $this->project->fresh()])
                ->call('start', $this->teammate->id)
                ->assertForbidden();
        }

        $evaluation = $this->start($this->teammate);

        foreach ($others as $user) {
            $this->actingAs($user)->get(route('evaluations.show', $evaluation))
                ->assertStatus($user->hasRoleEnum(Role::Admin) ? 200 : 403);
        }

        Livewire::actingAs(User::factory()->admin()->create())->test(Show::class, ['evaluation' => $evaluation])
            ->call('saveDraft')->assertForbidden();
    }

    public function test_mentee_sees_only_own_published_evaluation(): void
    {
        $mine = $this->start($this->mentee);
        $theirs = $this->start($this->teammate);

        $this->actingAs($this->mentee)->get(route('evaluations.show', $mine))->assertForbidden();

        $this->fill($mine, array_fill(0, 9, 7))->call('publish')->assertHasNoErrors();
        $this->fill($theirs, array_fill(0, 9, 9))->call('publish')->assertHasNoErrors();

        $this->actingAs($this->mentee)->get(route('evaluations.show', $mine))->assertOk()->assertSee('Clean code');
        $this->actingAs($this->mentee)->get(route('evaluations.show', $theirs))->assertForbidden();

        Livewire::actingAs($this->mentee)->test(Evaluations::class, ['project' => $this->project])
            ->assertSee($this->mentee->name)
            ->assertDontSee($this->teammate->name);

        $this->actingAs($this->mentee)->get(route('dashboard'))->assertOk()->assertSee('70.00');
    }

    public function test_closure_requires_all_mentees_published_and_freezes_project(): void
    {
        $first = $this->start($this->mentee);
        $this->fill($first, array_fill(0, 9, 8))->call('publish');

        Livewire::actingAs($this->lead)->test(Evaluations::class, ['project' => $this->project])
            ->call('close')
            ->assertHasErrors('closure');
        $this->assertFalse($this->project->fresh()->isClosed());

        $second = $this->start($this->teammate);
        $this->fill($second, array_fill(0, 9, 6))->call('saveDraft');

        Livewire::actingAs($this->lead)->test(Evaluations::class, ['project' => $this->project])
            ->call('close')->assertHasErrors('closure');

        $this->fill($second, array_fill(0, 9, 6))->call('publish')->assertHasNoErrors();

        Livewire::actingAs($this->lead)->test(Evaluations::class, ['project' => $this->project])
            ->call('close')->assertHasNoErrors()
            ->call('close')->assertHasNoErrors();

        $project = $this->project->fresh();
        $this->assertTrue($project->isClosed());
        $this->assertSame($this->lead->id, $project->closed_by);

        // Frozen: status stays completed and members cannot change.
        Livewire::actingAs($this->lead)->test(Settings::class, ['project' => $project])
            ->set('status', ProjectStatus::Active->value)->call('save')->assertHasErrors('status')
            ->call('removeMember', $project->memberships()->where('user_id', $this->mentee->id)->value('id'))->assertHasErrors('member_id')
            ->set('member_id', (string) User::factory()->mentee()->create()->id)->call('addMember')->assertHasErrors('member_id');

        $this->assertSame(ProjectStatus::Completed, $project->fresh()->status);
        $this->assertSame(3, $project->memberships()->count());
    }

    public function test_evaluated_mentee_cannot_be_removed_from_project(): void
    {
        $this->start($this->mentee);

        Livewire::actingAs($this->lead)->test(Settings::class, ['project' => $this->project])
            ->call('removeMember', $this->project->memberships()->where('user_id', $this->mentee->id)->value('id'))
            ->assertHasErrors('member_id');
    }

    public function test_mentor_queue_and_dashboard_list_pending_evaluations(): void
    {
        $this->start($this->mentee);

        Livewire::actingAs($this->lead)->test(EvaluationIndex::class)
            ->assertSee($this->mentee->name)
            ->assertSee($this->teammate->name)
            ->assertSee('To do (2)');

        $this->actingAs($this->lead)->get(route('dashboard'))->assertOk()->assertSee('Pending project evaluations')->assertSee($this->teammate->name);
        $this->actingAs($this->mentee)->get(route('evaluations.index'))->assertForbidden();
    }
}
