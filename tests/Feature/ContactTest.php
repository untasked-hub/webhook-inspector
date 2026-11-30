<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('serves the contact page with the configured collector and existing frame protection', function () {
    config(['contact.collector_key' => 'a60ef9c7']);

    $this->get('/contact')
        ->assertOk()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Contact', false)
            ->where('collectorKey', 'a60ef9c7'));
});

it('links to contact from the blog footer and public sitemap', function () {
    $this->get('/blog')->assertOk()->assertSee('href="/contact">Contact</a>', false);
    $this->get('/sitemap.xml')->assertOk()->assertSee(url('/contact'));
});
