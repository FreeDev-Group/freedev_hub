<?php

namespace App\Support;

/**
 * Validates icon names entered in the UI against the bundled Flux (Heroicons) set.
 */
class Icons
{
    public static function exists(string $name): bool
    {
        if (! preg_match('/^[a-z0-9-]+$/', $name)) {
            return false;
        }

        return is_file(resource_path("views/flux/icon/{$name}.blade.php"))
            || is_file(base_path("vendor/livewire/flux/stubs/resources/views/flux/icon/{$name}.blade.php"));
    }
}
