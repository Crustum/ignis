<?php

declare(strict_types=1);

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Crustum\Ignis\Mcp\Resources\ApplicationInfo as ApplicationInfoResource;
use Crustum\Ignis\Support\PackageRegistry;
use Crustum\Inspector\Enums\PackageSource;
use Crustum\Inspector\Package;
use Crustum\Inspector\ProjectManager;
use Crustum\Mcp\Support\ContainerRegistry;

if (!function_exists('bindApplicationInfoProject')) {
    /**
     * Bind a mocked inspector project for resource tests.
     *
     * @param \Crustum\Inspector\ProjectManager $project Project manager
     * @return void
     */
    function bindApplicationInfoProject(ProjectManager $project): void
    {
        ContainerRegistry::getInstance()->addShared(ProjectManager::class, $project, true);
    }
}

it('returns php version, cakephp version, database engine, and packages', function (): void {
    bindApplicationInfoProject(mockApplicationInfoProject([
        new Package(PackageRegistry::CAKEPHP, '5.0.0', PackageSource::Composer),
        new Package(PackageRegistry::PEST, '3.0.0', PackageSource::Composer),
    ]));

    $response = (new ApplicationInfoResource())->handle();

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolJsonContentToMatchArray([
            'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'cakephp_version' => '5.0.0',
            'packages' => [
                [
                    'inspector_name' => 'CAKEPHP',
                    'package_name' => 'cakephp/cakephp',
                    'version' => '5.0.0',
                ],
                [
                    'inspector_name' => 'PEST',
                    'package_name' => 'pestphp/pest',
                    'version' => '3.0.0',
                ],
            ],
        ]);
});

it('returns application info with no packages', function (): void {
    bindApplicationInfoProject(mockApplicationInfoProject());

    $response = (new ApplicationInfoResource())->handle();

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolJsonContentToMatchArray([
            'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'cakephp_version' => 'unknown',
            'packages' => [],
        ]);
});

it('falls back to Configure when cakephp is missing from inspector', function (): void {
    Configure::write('Cake.version', '5.4.2');

    bindApplicationInfoProject(mockApplicationInfoProject([
        new Package(PackageRegistry::PEST, '3.0.0', PackageSource::Composer),
    ]));

    $response = (new ApplicationInfoResource())->handle();

    expect($response)->toolJsonContentToMatchArray([
        'cakephp_version' => '5.4.2',
    ]);

    Configure::delete('Cake.version');
});

it('reflects updated inspector data on subsequent resource reads', function (): void {
    bindApplicationInfoProject(mockApplicationInfoProject([
        new Package(PackageRegistry::CAKEPHP, '5.0.0', PackageSource::Composer),
    ]));

    $response = (new ApplicationInfoResource())->handle();

    expect($response)->toolJsonContent(function (array $data): void {
        expect($data['packages'])->toHaveCount(1)
            ->and($data['packages'][0]['version'])->toBe('5.0.0');
    });

    bindApplicationInfoProject(mockApplicationInfoProject([
        new Package(PackageRegistry::CAKEPHP, '5.1.0', PackageSource::Composer),
        new Package(PackageRegistry::PEST, '3.1.0', PackageSource::Composer),
    ]));

    $response = (new ApplicationInfoResource())->handle();

    expect($response)->toolJsonContent(function (array $data): void {
        expect($data['packages'])->toHaveCount(2)
            ->and($data['packages'][0]['version'])->toBe('5.1.0')
            ->and($data['packages'][1]['package_name'])->toBe('pestphp/pest');
    });
});

it('reports the driver name when the default connection has a custom name', function (): void {
    configureFeatureSchemaConnection();
    Configure::write('Datasources.default', 'tenant');

    bindApplicationInfoProject(mockApplicationInfoProject());

    $response = (new ApplicationInfoResource())->handle();

    expect($response)->toolJsonContent(function (array $data): void {
        expect($data['database_engine'])->toBe('sqlite');
    });

    Configure::delete('Datasources.default');
});

it('does not expose datasource credentials in application info', function (): void {
    configureFeatureSchemaConnection();
    $secretPassword = 'ignis-secret-db-password-' . uniqid();

    ConnectionManager::setConfig('leaky', [
        'className' => \Cake\Database\Connection::class,
        'driver' => \Cake\Database\Driver\Sqlite::class,
        'database' => ':memory:',
        'username' => 'secret-user',
        'password' => $secretPassword,
        'url' => 'sqlite://secret-user:' . $secretPassword . '@/:memory:',
    ]);
    if (array_key_exists('default', ConnectionManager::aliases())) {
        ConnectionManager::dropAlias('default');
    }

    ConnectionManager::alias('leaky', 'default');
    Configure::write('Datasources.default', 'leaky');

    bindApplicationInfoProject(mockApplicationInfoProject());

    $response = (new ApplicationInfoResource())->handle();

    expect($response)->toolJsonContent(function (array $data) use ($secretPassword): void {
        expect($data['database_engine'])->toBe('sqlite')
            ->and($data['database_engine'])->not->toBeArray();

        $encoded = json_encode($data);
        expect($encoded)->not->toContain($secretPassword)
            ->and($encoded)->not->toContain('secret-user')
            ->and($encoded)->not->toContain('password');
    });

    if (array_key_exists('default', ConnectionManager::aliases())) {
        ConnectionManager::dropAlias('default');
    }

    ConnectionManager::drop('leaky');
    Configure::delete('Datasources.default');
});
