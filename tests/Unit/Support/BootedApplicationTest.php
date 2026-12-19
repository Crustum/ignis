<?php

declare(strict_types=1);

use Crustum\Ignis\Support\BootedApplication;
use TestApp\Application;

afterEach(function (): void {
    BootedApplication::clear();
});

test('it remembers the booted application', function (): void {
    expect(BootedApplication::get())->toBeNull();

    $app = new Application(CONFIG);
    BootedApplication::set($app);

    expect(BootedApplication::get())->toBe($app);
});

test('it forgets the booted application', function (): void {
    BootedApplication::set(new Application(CONFIG));

    BootedApplication::clear();

    expect(BootedApplication::get())->toBeNull();
});
