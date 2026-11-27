<?php

namespace App\Enums\Contracts;

/**
 * Enums rendered with the <x-ui.badge> component.
 */
interface HasBadge
{
    public function label(): string;

    /**
     * A Flux badge color (zinc, blue, green, amber, red, ...).
     */
    public function color(): string;
}
