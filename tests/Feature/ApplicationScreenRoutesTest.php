<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class ApplicationScreenRoutesTest extends TestCase
{
    public function test_every_registered_screen_has_a_named_get_route_in_laravel(): void
    {
        $registry = file_get_contents(resource_path('js/app/applicationScreens.ts'));
        $this->assertIsString($registry);
        preg_match_all("/^  '([a-z0-9.-]+)': '[^']+',$/m", $registry, $matches);

        $names = $matches[1];
        $this->assertNotEmpty($names);
        $this->assertSame($names, array_unique($names));

        $routes = Route::getRoutes();
        foreach ($names as $name) {
            $route = $routes->getByName($name);
            $this->assertNotNull($route, "Rota de página inexistente: {$name}");
            $this->assertContains('GET', $route->methods(), "A rota de página {$name} precisa aceitar GET.");
        }
    }
}
