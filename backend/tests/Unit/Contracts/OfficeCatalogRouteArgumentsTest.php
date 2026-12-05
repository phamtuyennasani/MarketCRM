<?php

declare(strict_types=1);

namespace Tests\Unit\Contracts;

use App\Http\Controllers\Office\V1\CatalogController;
use Illuminate\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Routing\ControllerDispatcher;
use Illuminate\Routing\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionParameter;

final class OfficeCatalogRouteArgumentsTest extends TestCase
{
    #[DataProvider('catalogActions')]
    public function test_laravel_binds_the_record_id_before_the_catalog_route_default(string $kind, string $method, string $action): void
    {
        $id = '10000000-0000-4000-8000-000000000001';
        $request = Request::create('/api/office/v1/'.$kind.'/'.$id, $method);
        $route = (new Route($method, 'api/office/v1/'.$kind.'/{id}', [CatalogController::class, $action]))
            ->whereUuid('id')->defaults('kind', $kind);
        $route->bind($request);

        $container = new Container;
        $container->instance(Request::class, $request);
        $reflection = new ReflectionMethod(CatalogController::class, $action);
        $resolved = (new ControllerDispatcher($container))->resolveMethodDependencies($route->parametersWithoutNulls(), $reflection);
        $arguments = array_combine(
            array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $reflection->getParameters()),
            array_values($resolved),
        );

        $this->assertSame($request, $arguments['request']);
        $this->assertSame($id, $arguments['id']);
        $this->assertSame($kind, $arguments['kind']);
    }

    public static function catalogActions(): array
    {
        $cases = [];
        foreach (['products', 'suppliers', 'customers', 'reasons'] as $kind) {
            foreach (['GET' => 'show', 'PUT' => 'update'] as $method => $action) {
                $cases[$kind.' '.$action] = [$kind, $method, $action];
            }
        }

        return $cases;
    }
}
