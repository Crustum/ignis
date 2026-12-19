<?php
declare(strict_types=1);

use Crustum\Ignis\Support\PharMode;
use Crustum\Ignis\Support\ProjectRoot;

it('resolves explicit project option first', function (): void {
    ProjectRoot::set(null);

    expect(PharMode::resolveProject('/tmp/custom'))->toBe((string)realpath('/tmp/custom') ?: '/tmp/custom');
});

it('resolves project from IGNIS_PROJECT env', function (): void {
    ProjectRoot::set(null);
    putenv('IGNIS_PROJECT=/tmp/from-env');
    $_SERVER['IGNIS_PROJECT'] = '/tmp/from-env';

    expect(PharMode::resolveProject())->toContain('from-env');

    putenv('IGNIS_PROJECT');
    unset($_SERVER['IGNIS_PROJECT']);
});

it('detects isolated mode via env flag', function (): void {
    putenv('IGNIS_PHAR=1');

    expect(PharMode::isIsolated())->toBeTrue();

    putenv('IGNIS_PHAR');
});

it('detects isolated mode via IGNIS_ISOLATED set by bin/ignis', function (): void {
    putenv('IGNIS_ISOLATED=1');

    expect(PharMode::isIsolated())->toBeTrue();

    putenv('IGNIS_ISOLATED');
});

it('resolves the bundled bin/ignis entrypoint outside a PHAR', function (): void {
    $entrypoint = PharMode::entrypoint();

    expect($entrypoint)->toBeString()
        ->and($entrypoint)->toEndWith('bin' . DS . 'ignis')
        ->and(is_file((string)$entrypoint))->toBeTrue();
});
