<?php

namespace Tests\Feature\System;

use App\Services\System\LivewireEndpointValidator;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Routing\RouteCollection;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Tests\TestCase;

/**
 * Regression: after the production APP_KEY was corrected, routes cached under the old key kept serving
 * /livewire-<old hash>/… while pages loaded /livewire-<new hash>/…, so every Livewire button did nothing.
 */
class LivewireEndpointValidationTest extends TestCase
{
    public function test_pages_reference_routable_livewire_endpoints(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<script src="[^"]*/livewire-[0-9a-f]{8}/livewire(\.min)?\.js[^"]*"[^>]*data-update-uri="[^"]*/livewire-[0-9a-f]{8}/update"#', $html);
        preg_match('#<script src="([^"]+)"[^>]*data-update-uri="([^"]+)"#', $html, $m);

        $this->get(parse_url(html_entity_decode($m[1]), PHP_URL_PATH))->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=utf-8');
        $update = app('router')->getRoutes()->match(Request::create(parse_url($m[2], PHP_URL_PATH), 'POST'));
        $this->assertSame('default-livewire.update', $update->getName());

        $this->artisan('system:verify-livewire')->assertSuccessful();
    }

    public function test_endpoints_hashed_with_another_key_are_detected(): void
    {
        // Simulates a route cache built under the previous APP_KEY.
        $stale = new RouteCollection;
        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'livewire-')) {
                $stale->add($route);
            }
        }
        $old = 'livewire-deadbeef';
        $stale->add((new Route(['POST'], "{$old}/update", fn () => null))->name('default-livewire.update'));
        $stale->add(new Route(['GET', 'HEAD'], "{$old}/livewire.min.js", fn () => null));
        app('router')->setRoutes($stale);

        $problems = app(LivewireEndpointValidator::class)->problems();

        $this->assertContains('Livewire update route POST '.EndpointResolver::updatePath().' is not registered.', $problems);
        $this->assertNotEmpty(preg_grep('/^Livewire script route GET /', $problems));
        foreach ($problems as $problem) {
            $this->assertStringNotContainsString((string) config('app.key'), $problem);
        }
        $this->artisan('system:verify-livewire')->assertFailed();
    }

    public function test_endpoint_hash_depends_on_the_app_key(): void
    {
        $before = EndpointResolver::prefix();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);

        $this->assertNotSame($before, EndpointResolver::prefix());
    }
}
