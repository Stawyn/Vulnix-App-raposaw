<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_local_session_opens_the_dashboard(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Configure sua primeira análise');
    }

    public function test_default_admin_can_log_in(): void
    {
        $response = $this->post(route('auth.login.store'), [
            'login' => 'admin',
            'password' => 'admin',
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticated();
    }
}
