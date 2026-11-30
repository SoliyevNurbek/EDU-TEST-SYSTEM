<?php

namespace Tests\Feature\Api;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use Symfony\Component\Yaml\Yaml;
use Tests\TestCase;

/**
 * Keeps docs/openapi.yaml (the frontend contract) in sync with the registered routes.
 */
class ApiContractTest extends TestCase
{
    public function test_every_api_route_is_documented_and_every_documented_path_exists(): void
    {
        $spec = Yaml::parseFile(base_path('docs/openapi.yaml'));
        $normalize = fn (string $path) => preg_replace('/\{[^}]+\}/', '{}', $path);

        $documented = collect($spec['paths'])
            ->flatMap(fn (array $operations, string $path) => collect($operations)
                ->keys()
                ->intersect(['get', 'post', 'put', 'patch', 'delete'])
                ->map(fn (string $method) => strtoupper($method).' '.$normalize($path)))
            ->unique()
            ->values();

        $registered = collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route) => str_starts_with($route->uri(), 'api/v1/') && $route->uri() !== 'api/v1/openapi.yaml')
            ->flatMap(fn (Route $route) => collect($route->methods())
                ->reject(fn (string $method) => $method === 'HEAD')
                ->map(fn (string $method) => $method.' '.$normalize(substr($route->uri(), strlen('api/v1')))))
            // apiResource registers PUT and PATCH for update; documenting PUT is enough.
            ->reject(fn (string $operation) => str_starts_with($operation, 'PATCH ') && collect(Router::getRoutes()->getRoutes())->contains(
                fn (Route $route) => in_array('PUT', $route->methods(), true) && 'PATCH '.$normalize(substr($route->uri(), strlen('api/v1'))) === $operation,
            ))
            ->unique()
            ->values();

        $this->assertSame([], $registered->diff($documented)->values()->all(), 'Routes missing from docs/openapi.yaml');
        $this->assertSame([], $documented->diff($registered)->values()->all(), 'Documented paths without a route');
    }

    public function test_spec_is_served_by_the_api(): void
    {
        $this->get('/api/v1/openapi.yaml')->assertOk()->assertHeader('content-type', 'application/yaml');
    }
}
