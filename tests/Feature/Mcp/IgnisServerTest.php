<?php

declare(strict_types=1);

use Cake\Core\Configure;
use Crustum\Ignis\Mcp\Ignis;
use Crustum\Ignis\Mcp\ToolRegistry;
use Crustum\Ignis\Mcp\Tools\AppInfo;
use Crustum\Ignis\Mcp\Tools\DescribeRoute;
use Crustum\Ignis\Mcp\Tools\DescribeTables;
use Crustum\Ignis\Mcp\Tools\ListRoutes;

test('server exposes the ported introspection tools', function (): void {
    Configure::delete('Ignis.mcp.tools.exclude');
    Configure::delete('Ignis.mcp.tools.include');

    $server = (new ReflectionClass(Ignis::class))->newInstanceWithoutConstructor();
    $boot = new ReflectionMethod(Ignis::class, 'boot');
    $boot->invoke($server);

    $tools = new ReflectionProperty(Ignis::class, 'tools');

    expect($tools->getValue($server))->toContain(
        AppInfo::class,
        ListRoutes::class,
        DescribeRoute::class,
        DescribeTables::class,
    );
});

test('server tool list matches discovered tools', function (): void {
    Configure::delete('Ignis.mcp.tools.exclude');
    Configure::delete('Ignis.mcp.tools.include');
    ToolRegistry::clearCache();

    $server = (new ReflectionClass(Ignis::class))->newInstanceWithoutConstructor();
    $boot = new ReflectionMethod(Ignis::class, 'boot');
    $boot->invoke($server);

    $tools = new ReflectionProperty(Ignis::class, 'tools');

    $served = $tools->getValue($server);

    foreach (ToolRegistry::getAvailableTools() as $toolClass) {
        expect($served)->toContain($toolClass);
    }
});
