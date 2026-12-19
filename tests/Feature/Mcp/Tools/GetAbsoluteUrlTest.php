<?php

declare(strict_types=1);

use Cake\Routing\Router;
use Crustum\Ignis\Mcp\Tools\GetAbsoluteUrl;
use Crustum\Mcp\Request;

beforeEach(function (): void {
    configureFeatureRouter();
});

test('it returns absolute url for root path by default', function (): void {
    $tool = new GetAbsoluteUrl();
    $response = $tool->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('http://localhost');
});

test('it returns absolute url for given path', function (): void {
    $tool = new GetAbsoluteUrl();
    $response = $tool->handle(new Request(['path' => '/dashboard']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('http://localhost/dashboard');
});

test('it returns absolute url for named route', function (): void {
    $tool = new GetAbsoluteUrl();
    $response = $tool->handle(new Request(['route' => 'test.route']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('http://localhost/test');
});

test('it prioritizes path over route when both are provided', function (): void {
    $tool = new GetAbsoluteUrl();
    $response = $tool->handle(new Request(['path' => '/dashboard', 'route' => 'test.route']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('http://localhost/dashboard');
});

test('it handles empty path', function (): void {
    $tool = new GetAbsoluteUrl();
    $response = $tool->handle(new Request(['path' => '']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('http://localhost');
});

test('it builds named route url with parameters', function (): void {
    $routes = Router::createRouteBuilder('/');
    $routes->connect('/orders/{id}', ['controller' => 'Orders', 'action' => 'view'], ['_name' => 'orders.show']);

    $tool = new GetAbsoluteUrl();
    $response = $tool->handle(new Request([
        'route' => 'orders.show',
        'parameters' => ['id' => 42],
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('http://localhost/orders/42');
});

test('it turns extra route parameters into query string', function (): void {
    $routes = Router::createRouteBuilder('/');
    $routes->connect('/orders/{id}', ['controller' => 'Orders', 'action' => 'view'], ['_name' => 'orders.show']);

    $tool = new GetAbsoluteUrl();
    $response = $tool->handle(new Request([
        'route' => 'orders.show',
        'parameters' => ['id' => 42, 'tab' => 'details'],
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('http://localhost/orders/42?tab=details');
});

test('it ignores non-array parameters', function (): void {
    $tool = new GetAbsoluteUrl();
    $response = $tool->handle(new Request([
        'route' => 'test.route',
        'parameters' => 'not-an-array',
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('http://localhost/test');
});
