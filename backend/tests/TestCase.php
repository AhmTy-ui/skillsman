<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Behave like the first-party SPA so Sanctum applies stateful session middleware.
        $this->withHeaders([
            'Accept' => 'application/json',
            'Referer' => 'http://localhost',
        ]);
    }
}
