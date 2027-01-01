<?php

namespace Tests\Feature\Api;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    public function test_every_api_endpoint_is_in_the_docs(): void
    {
        $docs = file_get_contents(base_path('docs/API.md'));
        $routes = collect(Routes::getRoutes()->getRoutes())->filter(fn (Route $r) => str_starts_with($r->uri(), 'api/'));
        $this->assertGreaterThan(10, $routes->count());

        foreach ($routes as $route) {
            $method = in_array('POST', $route->methods(), true) ? 'POST' : $route->methods()[0];
            $uri = str_replace('{shift}', '{id}', $route->uri());
            $this->assertMatchesRegularExpression('#^\#\#\# `'.$method.' /'.preg_quote($uri, '#').'[`?]#m', $docs, "{$method} /{$uri} is missing from docs/API.md");
        }
    }
}
