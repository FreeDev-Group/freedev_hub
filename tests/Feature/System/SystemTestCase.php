<?php

namespace Tests\Feature\System;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class SystemTestCase extends TestCase
{
    use RefreshDatabase;

    protected User $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = User::factory()->superAdmin()->create();
        session()->put('auth.password_confirmed_at', time());
    }
}
