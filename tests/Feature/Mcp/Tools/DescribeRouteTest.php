<?php

declare(strict_types=1);

use Cake\Core\Configure;
use Crustum\Ignis\Mcp\Tools\DescribeRoute;
use Crustum\Ignis\Support\BootedApplication;
use Crustum\Ignis\Support\RouteMap;
use Crustum\Mcp\Request;

beforeEach(function (): void {
    Configure::delete('Ignis.mcp.tools.exclude');
    Configure::delete('Ignis.mcp.tools.include');
    BootedApplication::clear();
    RouteMap::clearCache();
    configureRouteMapFixtureRoutes();
});

afterEach(function (): void {
    BootedApplication::clear();
    RouteMap::clearCache();
});

test('it explains what to pass when no route is given', function (): void {
    expect((new RouteMap())->describe(''))
        ->toContain('Pass a route URI, name, or action fragment');
});

test('it requires a route argument', function (): void {
    $response = (new DescribeRoute())->handle(new Request(['route' => '']));

    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('The "route" argument is required');
});

test('it describes a route by its name', function (): void {
    $out = (new RouteMap())->describe('articles:view');

    expect($out)
        ->toContain('Articles:view')
        ->toContain('Middleware')
        ->toContain('articles:view')
        ->toContain('/articles/{id}');
});

test('it describes a route by its name through the tool', function (): void {
    $response = (new DescribeRoute())->handle(new Request(['route' => 'articles:view']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Articles:view')
        ->toolTextContains('/articles/{id}');
});

test('it describes a route by its URI fragment', function (): void {
    expect((new RouteMap())->describe('/articles/{id}'))
        ->toContain('Articles:view');
});

test('it reports route-model bindings from placeholders', function (): void {
    expect((new RouteMap())->describe('articles:show'))
        ->toContain('{article}');
});

test('it says so when nothing matches', function (): void {
    expect((new RouteMap())->describe('no-such-route-xyz'))
        ->toContain("No route matches 'no-such-route-xyz'");
});

test('it reports unmatched routes through the tool', function (): void {
    $response = (new DescribeRoute())->handle(new Request(['route' => 'no-such-route-xyz']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains("No route matches 'no-such-route-xyz'");
});

test('it resolves a route by its URI and reports the constrained HTTP method', function (): void {
    $out = (new RouteMap())->describe('/webhooks/gitlab');

    expect($out)
        ->toContain('Webhooks:gitlab')
        ->toContain('webhooks:gitlab')
        ->toContain('Method    POST')
        ->toContain('/webhooks/gitlab');
});

test('it resolves a route by its registered _name', function (): void {
    expect((new RouteMap())->describe('webhook.gitlab'))
        ->toContain('Webhooks:gitlab')
        ->toContain('/webhooks/gitlab');
});

test('it resolves any URL to its concrete controller and action, including fallbacks', function (): void {
    $fallback = (new RouteMap())->describe('/blog/foo/bar');

    expect($fallback)
        ->toContain('My/Blog.Foo:bar')
        ->toContain('Method');

    $plain = (new RouteMap())->describe('/webhooks/gitlab');

    expect($plain)
        ->toContain('Webhooks:gitlab')
        ->toContain('Method');
});

test('it is forgiving about handler separators', function (): void {
    expect((new RouteMap())->describe('Webhooks::gitlab'))
        ->toContain('Webhooks:gitlab');
});

test('it reports scoped route middleware alongside the application middleware', function (): void {
    $out = (new RouteMap())->describe('/secure/ping');

    expect($out)
        ->toContain('Secure:ping')
        ->toContain('Middleware')
        ->toContain('    csrf');
});

test('it describes a plugin route by name with its namespace', function (): void {
    expect((new RouteMap())->describe('blog.posts:index'))
        ->toContain('My/Blog.Posts:index');
});

test('it describes a prefixed route by name', function (): void {
    expect((new RouteMap())->describe('admin:reports:index'))
        ->toContain('Admin:Reports:index');
});

test('it resolves a prefixed fallback without matching the global fallback', function (): void {
    $out = (new RouteMap())->describe('/admin/test-scopes');

    expect($out)
        ->toContain('Admin:TestScopes:index')
        ->not->toContain('Admin:testScopes')
        ->not->toContain('TestScopesController::');
});

test('it prefers the captured booted application over building one', function (): void {
    BootedApplication::set(new TestApp\MapSupport\Application(CONFIG));

    $out = (new RouteMap())->describe('articles:view');

    expect($out)
        ->toContain('App middleware')
        ->toContain('ErrorHandlerMiddleware');
});

test('it reports the application middleware the route runs inside', function (): void {
    $previous = Configure::read('App.namespace');

    try {
        Configure::write('App.namespace', 'TestApp\MapSupport');
        RouteMap::clearCache();

        $out = (new RouteMap())->describe('articles:view');

        expect($out)
            ->toContain('App middleware')
            ->toContain('ErrorHandlerMiddleware');
    } finally {
        Configure::write('App.namespace', $previous);
        RouteMap::clearCache();
    }
});
