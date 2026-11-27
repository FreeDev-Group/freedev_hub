<?php

namespace Tests\Feature\Competencies;

use App\Enums\CompetencyLevel;
use App\Livewire\Mentees\Competencies;
use App\Models\Mentorship;
use App\Models\Skill;
use App\Models\SkillAssessment;
use App\Models\SkillCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CompetencyAssessmentTest extends TestCase
{
    use RefreshDatabase;

    private function assess(User $mentor, User $mentee, array $input)
    {
        return Livewire::actingAs($mentor)->test(Competencies::class, ['mentee' => $mentee])
            ->call('assess')
            ->set($input)
            ->call('save');
    }

    public function test_active_mentor_records_assessments_as_history(): void
    {
        $mentorship = Mentorship::factory()->create();
        $skill = Skill::factory()->create();

        $this->assess($mentorship->mentor, $mentorship->mentee, ['skill_id' => (string) $skill->id, 'level' => '1', 'comment' => 'First steps.'])
            ->assertHasNoErrors();
        $this->travel(1)->days();
        $this->assess($mentorship->mentor, $mentorship->mentee, ['skill_id' => (string) $skill->id, 'level' => '3', 'comment' => 'Works independently.', 'evidence_url' => 'https://github.com/example/pr/1'])
            ->assertHasNoErrors();

        $assessments = SkillAssessment::where('mentee_id', $mentorship->mentee_id)->orderBy('id')->get();
        $this->assertCount(2, $assessments);
        $this->assertSame(CompetencyLevel::Beginner, $assessments[0]->level);
        $this->assertSame(CompetencyLevel::Autonomous, $assessments[1]->level);
        $this->assertSame($mentorship->mentor_id, $assessments[1]->assessor_id);

        Livewire::actingAs($mentorship->mentor)->test(Competencies::class, ['mentee' => $mentorship->mentee])
            ->assertViewHas('current', fn ($current) => $current->flatten()->count() === 1
                && $current->flatten()->first()->level === CompetencyLevel::Autonomous)
            ->call('showHistory', $skill->id)
            ->assertViewHas('history', fn ($history) => $history->count() === 2);
    }

    public function test_assessment_validation(): void
    {
        $mentorship = Mentorship::factory()->create();
        $archived = Skill::factory()->archived()->create();

        $this->assess($mentorship->mentor, $mentorship->mentee, ['skill_id' => (string) $archived->id, 'level' => '7', 'comment' => '', 'evidence_url' => 'not-a-url'])
            ->assertHasErrors(['skill_id', 'level', 'comment', 'evidence_url']);

        $this->assertSame(0, SkillAssessment::count());
    }

    public function test_only_the_active_mentor_can_assess(): void
    {
        $mentorship = Mentorship::factory()->create();
        $skill = Skill::factory()->create();

        foreach ([User::factory()->mentor()->create(), User::factory()->admin()->create(), $mentorship->mentee] as $user) {
            if ($user->is($mentorship->mentee) || $user->can('viewMenteeProfile', $mentorship->mentee)) {
                Livewire::actingAs($user)->test(Competencies::class, ['mentee' => $mentorship->mentee])
                    ->call('assess', $skill->id)
                    ->assertForbidden();
            } else {
                Livewire::actingAs($user)->test(Competencies::class, ['mentee' => $mentorship->mentee])->assertForbidden();
            }
        }

        $this->assertSame(0, SkillAssessment::count());
    }

    public function test_competencies_are_grouped_in_category_order(): void
    {
        $mentorship = Mentorship::factory()->create();
        $first = SkillCategory::factory()->create(['name' => 'Backend', 'position' => 1]);
        $second = SkillCategory::factory()->create(['name' => 'Soft skills', 'position' => 2]);
        foreach ([$second, $first] as $category) {
            SkillAssessment::factory()->create([
                'mentee_id' => $mentorship->mentee_id,
                'skill_id' => Skill::factory()->create(['skill_category_id' => $category->id])->id,
            ]);
        }

        Livewire::actingAs($mentorship->mentor)->test(Competencies::class, ['mentee' => $mentorship->mentee])
            ->assertViewHas('current', fn ($current) => $current->keys()->all() === ['Backend', 'Soft skills']);
    }

    public function test_mentee_sees_own_competencies_on_profile(): void
    {
        $assessment = SkillAssessment::factory()->create(['level' => CompetencyLevel::Advanced]);

        $this->actingAs($assessment->mentee)
            ->get(route('mentees.show', ['mentee' => $assessment->mentee, 'tab' => 'competencies']))
            ->assertOk()
            ->assertSee($assessment->skill->name)
            ->assertSee(CompetencyLevel::Advanced->label());
    }
}
