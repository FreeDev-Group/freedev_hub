<?php

namespace Tests\Feature\Communication;

use App\Actions\Communication\OpenDirectConversation;
use App\Actions\Communication\SendMessage;
use App\Models\Mentorship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmokeTest extends TestCase
{
    use RefreshDatabase;

    public function test_smoke(): void
    {
        $mentor = User::factory()->mentor()->create(['name' => 'Ada Mentor']);
        $mentee = User::factory()->mentee()->create(['name' => 'Mia Mentee']);
        Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'started_at' => now()->subWeek()]);

        $c = app(OpenDirectConversation::class)->handle($mentor, $mentee);
        app(SendMessage::class)->handle($mentor, $c, "Hello @mia.mentee **bold** <script>alert(1)</script>\n```php\necho 1;\n```");

        $this->actingAs($mentee)->get(route('messages.index', $c))->assertOk()->assertSee('Hello')->assertDontSee('<script>alert(1)</script>', false);
        $this->actingAs($mentee)->get(route('messages.index'))->assertOk();
    }
}
