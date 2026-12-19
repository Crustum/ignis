<?php
declare(strict_types=1);

use Crustum\Ignis\Command\InspectorCommand;
use Crustum\Ignis\Support\ProjectRoot;

it('builds isolated server config pointing at bin/ignis with project', function (): void {
    ProjectRoot::set('/tmp/target-app');

    $command = new InspectorCommand();
    $method = (new ReflectionClass($command))->getMethod('buildIsolatedServerConfig');
    $config = $method->invoke($command, '/tmp/target-app');

    expect($config['type'])->toBe('stdio')
        ->and(implode(' ', $config['args']))->toContain('mcp')
        ->and(implode(' ', $config['args']))->toContain('--project=/tmp/target-app')
        ->and(implode(' ', $config['args']))->toContain('bin/ignis');

    ProjectRoot::set(null);
});
