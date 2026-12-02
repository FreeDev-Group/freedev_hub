<?php

namespace App\Services\System;

use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Livewire\Mechanisms\HandleRequests\EndpointResolver;
use Throwable;

/**
 * Livewire 4 serves its script and update endpoints under `/livewire-{hash}`, where the hash is derived
 * from APP_KEY. Pages render those URLs from the live configuration, but a route cache built under another
 * APP_KEY (or APP_DEBUG value) still registers the old paths: the script and every action then return 404
 * and no Livewire button works. This compares what pages advertise with what the router can match.
 *
 * Messages contain only the public endpoint paths, never the key.
 */
class LivewireEndpointValidator
{
    public function __construct(private readonly Router $router) {}

    /**
     * @return list<string> empty when every Livewire endpoint the pages reference is routable
     */
    public function problems(): array
    {
        $problems = [];
        $script = EndpointResolver::scriptPath(minified: ! config('app.debug'));
        $update = EndpointResolver::updatePath();

        if (! $this->routable('GET', $script)) {
            $problems[] = "Livewire script route GET {$script} is not registered.";
        }

        if (! $this->routable('POST', $update)) {
            $problems[] = "Livewire update route POST {$update} is not registered.";
        }

        try {
            $advertised = app('livewire')->getUpdateUri();
        } catch (Throwable $e) {
            $advertised = null;
        }

        if ($advertised !== $update) {
            $problems[] = 'Pages advertise the Livewire update endpoint '.($advertised ?? '(none)')." instead of {$update}.";
        }

        if ($problems !== [] && app()->routesAreCached()) {
            $problems[] = 'The route cache was built with a different APP_KEY or APP_DEBUG: run `php artisan config:cache && php artisan route:cache` (or redeploy), then reload PHP-FPM.';
        }

        return $problems;
    }

    private function routable(string $method, string $path): bool
    {
        try {
            $this->router->getRoutes()->match(Request::create($path, $method));

            return true;
        } catch (Throwable) {
            return false;
        }
    }
}
