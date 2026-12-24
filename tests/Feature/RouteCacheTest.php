<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteCacheTest extends TestCase
{
    /** `php artisan route:cache`, part of `optimize`, refuses two routes with one name. */
    public function test_route_names_are_unique_so_routes_can_be_cached(): void
    {
        $names = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => $route->getName())
            ->filter(fn ($name) => $name !== null && ! str_ends_with($name, '.'));

        $this->assertSame([], $names->duplicates()->values()->all());
    }
}
