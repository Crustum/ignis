<?php
declare(strict_types=1);

use Crustum\Ignis\IgnisPlugin;
use Crustum\Ignis\Manifest\IgnisManifest;
use Crustum\PluginManifest\Manifest\ManifestResolver;

it('emits config, bootstrap, dependency and star operations', function (): void {
    $ops = IgnisManifest::manifest();
    $tags = array_column($ops, 'tag');

    expect($tags)->toContain('config')
        ->and($tags)->toContain('bootstrap')
        ->and($tags)->toContain('dependencies')
        ->and($tags)->toContain('star-repo');

    foreach ($ops as $op) {
        if (($op['type'] ?? null) === 'dependencies') {
            expect($op['dependencies']['Crustum/Mcp']['required'])->toBeTrue();
        }
    }
});

it('is discoverable through the resolver', function (): void {
    expect(ManifestResolver::providerClass(IgnisPlugin::class))->toBe(IgnisManifest::class)
        ->and(ManifestResolver::manifestFor(IgnisPlugin::class))->toBe(IgnisManifest::manifest());
});

it('leaves the plugin class without a manifest contract', function (): void {
    expect(method_exists(IgnisPlugin::class, 'manifest'))->toBeFalse();
});
