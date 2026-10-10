<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /** The site root opens the admin (1.9: it used to show Laravel's default welcome page). */
    public function test_the_site_root_redirects_to_the_admin(): void
    {
        $this->get('/')->assertRedirect('/'.config('backpack.base.route_prefix', 'admin'));
    }
}
