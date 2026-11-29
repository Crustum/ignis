<?php
declare(strict_types=1);

use Crustum\Ignis\Mcp\ToolExecutor;
use Crustum\Ignis\Support\ProjectRoot;

it('builds isolated command with project flag', function (): void {
    ProjectRoot::set('/tmp/target-app');
    putenv('IGNIS_PHAR=1');

    try {
        $executor = new ToolExecutor();
        $method = (new ReflectionClass($executor))->getMethod('buildCommand');
        $command = $method->invoke($executor, 'SomeTool', []);

        expect(end($command))->toStartWith('--project=')
            ->and(implode(' ', $command))->toContain('execute-tool');
    } finally {
        putenv('IGNIS_PHAR');
        ProjectRoot::set(null);
    }
});

it('keeps plugin mode without isolation flag', function (): void {
    putenv('IGNIS_PHAR');

    $executor = new ToolExecutor();
    $method = (new ReflectionClass($executor))->getMethod('buildCommand');
    $command = $method->invoke($executor, 'SomeTool', []);

    expect(implode(' ', $command))->toContain('cake.php');
});
