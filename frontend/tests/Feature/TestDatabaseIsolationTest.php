<?php

namespace Tests\Feature;

use Tests\TestCase;

class TestDatabaseIsolationTest extends TestCase
{
    public function test_testing_environment_uses_an_isolated_in_memory_database(): void
    {
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }
}
