<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * The root path redirects to the team-access portal's login page.
     */
    public function test_the_application_redirects_to_the_login_page(): void
    {
        $response = $this->get('/');

        $response->assertRedirect(route('portal.login'));
    }
}
