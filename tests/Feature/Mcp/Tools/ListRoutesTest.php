<?php

declare(strict_types=1);

use Crustum\Ignis\Mcp\Tools\ListRoutes;
use Crustum\Ignis\Support\BootedApplication;
use Crustum\Ignis\Support\RouteMap;
use Crustum\Mcp\Request;

beforeEach(function (): void {
    BootedApplication::clear();
    RouteMap::clearCache();
    configureRouteMapFixtureRoutes();
});

afterEach(function (): void {
    BootedApplication::clear();
    RouteMap::clearCache();
});

test('it lists registered routes as json', function (): void {
    $response = (new ListRoutes())->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolJsonContent(function (array $routes): void {
            expect($routes)->not->toBeEmpty();

            $uris = array_column($routes, 'uri');

            expect($uris)->toContain('/articles/{id}')
                ->and($uris)->toContain('/webhooks/gitlab');

            foreach ($routes as $row) {
                expect($row)->toHaveKeys(['methods', 'uri', 'name', 'handler']);
            }
        });
});

test('it resolves a url to its handler', function (): void {
    $response = (new ListRoutes())->handle(new Request(['url' => '/webhooks/gitlab']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolJsonContent(function (array $routes): void {
            expect($routes)->toHaveCount(1)
                ->and($routes[0]['handler'])->toContain('Webhooks')
                ->and($routes[0]['methods'])->toContain('POST');
        });
});

test('it reports unmatched urls', function (): void {
    $response = (new ListRoutes())->handle(new Request(['url' => 'no-such-route-xyz']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('No route matched');
});

test('it filters the route list by uri, name, or handler substring', function (): void {
    $byName = (new ListRoutes())->handle(new Request(['filter' => 'webhook.gitlab']));

    expect($byName)->isToolResult()
        ->toolHasNoError()
        ->toolJsonContent(function (array $routes): void {
            expect($routes)->toHaveCount(1)
                ->and($routes[0]['uri'])->toBe('/webhooks/gitlab');
        });

    $byUri = (new ListRoutes())->handle(new Request(['filter' => '/blog/api']));

    expect($byUri)->isToolResult()
        ->toolHasNoError()
        ->toolJsonContent(function (array $routes): void {
            expect($routes)->toHaveCount(1)
                ->and($routes[0]['handler'])->toBe('My/Blog.Posts:index');
        });

    $byHandler = (new ListRoutes())->handle(new Request(['filter' => 'Secure:ping']));

    expect($byHandler)->isToolResult()
        ->toolHasNoError()
        ->toolJsonContent(function (array $routes): void {
            expect($routes)->toHaveCount(1)
                ->and($routes[0]['uri'])->toBe('/secure/ping');
        });
});

test('it filters the route list by HTTP method, case-insensitively', function (): void {
    $post = (new ListRoutes())->handle(new Request(['method' => 'POST']));

    expect($post)->isToolResult()
        ->toolHasNoError()
        ->toolJsonContent(function (array $routes): void {
            $uris = array_column($routes, 'uri');

            expect($uris)->toContain('/webhooks/gitlab');

            foreach ($routes as $row) {
                $methods = (array)$row['methods'];

                expect(in_array('POST', $methods, true) || in_array('ANY', $methods, true))->toBeTrue();
            }
        });

    $get = (new ListRoutes())->handle(new Request(['method' => 'get']));

    expect($get)->isToolResult()
        ->toolHasNoError()
        ->toolJsonContent(function (array $routes): void {
            $uris = array_column($routes, 'uri');

            expect($uris)->toContain('/articles/{id}')
                ->and($uris)->not->toContain('/webhooks/gitlab');
        });
});

test('it reports when no route matches the filter', function (): void {
    $response = (new ListRoutes())->handle(new Request(['filter' => 'zzz-no-such-route']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('No routes matched the filter.');
});
