<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<string>
     */
    private function routesFor(User $user): array
    {
        return collect(Navigation::for($user))->flatten(1)->pluck('route')->all();
    }

    public function test_items_are_filtered_by_role_permissions(): void
    {
        $this->assertEqualsCanonicalizing(
            ['dashboard', 'inbox', 'calendar', 'projects.index', 'trainings.index', 'admin.users.index', 'admin.mentorships.index', 'admin.cohorts.index', 'admin.skills.index', 'admin.evaluation-templates.index', 'resources.index',
                'admin.mentorship-settings', 'meetings.index', 'plans.index', 'onboarding.index', 'engagement.index', 'cohort-objectives.index',
                'messages.index', 'announcements.index', 'communication.moderation'],
            $this->routesFor(User::factory()->admin()->create()),
        );
        $this->assertEqualsCanonicalizing(['dashboard', 'inbox', 'calendar', 'projects.index', 'trainings.index', 'mentees.index', 'reviews.index', 'evaluations.index', 'resources.index', 'meetings.index', 'plans.index', 'onboarding.index', 'engagement.index', 'cohort-objectives.index', 'messages.index', 'announcements.index'], $this->routesFor(User::factory()->mentor()->create()));
        $this->assertEqualsCanonicalizing(['dashboard', 'inbox', 'calendar', 'projects.index', 'trainings.index', 'reports.index', 'progress.show', 'resources.index', 'meetings.index', 'plans.index', 'messages.index', 'announcements.index'], $this->routesFor(User::factory()->mentee()->create()));
    }

    public function test_users_without_role_only_see_dashboard(): void
    {
        $this->assertSame(['dashboard', 'inbox'], $this->routesFor(User::factory()->create()));
    }

    public function test_items_with_unregistered_routes_are_hidden(): void
    {
        $routes = Route::getRoutes();
        $filtered = new RouteCollection;
        foreach ($routes as $route) {
            if ($route->getName() !== 'progress.show') {
                $filtered->add($route);
            }
        }
        Route::setRoutes($filtered);

        $this->assertNotContains('progress.show', $this->routesFor(User::factory()->mentee()->create()));
    }
}
