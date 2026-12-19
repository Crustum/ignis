<?php

declare(strict_types=1);

use Crustum\Ignis\Mcp\Tools\AppInfo;
use Crustum\Ignis\Support\ProjectRoot;
use Crustum\Mcp\Request;

beforeEach(function (): void {
    file_put_contents(
        ProjectRoot::path() . DIRECTORY_SEPARATOR . 'composer.lock',
        (string)json_encode([
            'packages' => [
                ['name' => 'cakephp/cakephp', 'version' => '5.2.0'],
                ['name' => 'cakephp/debug_kit', 'version' => '5.2.1'],
                ['name' => 'some/other', 'version' => '1.0.0'],
            ],
            'packages-dev' => [
                ['name' => 'phpunit/phpunit', 'version' => '11.0.0'],
            ],
        ]),
    );
});

test('it reports php and cakephp versions', function (): void {
    $tool = new AppInfo();
    $response = $tool->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('PHP: ' . PHP_VERSION)
        ->toolTextContains('CakePHP: 5.2.0');
});

test('it lists notable packages from the project lock file', function (): void {
    $tool = new AppInfo();
    $response = $tool->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('cakephp/cakephp 5.2.0', 'phpunit/phpunit 11.0.0')
        ->toolTextDoesNotContain('some/other');
});
