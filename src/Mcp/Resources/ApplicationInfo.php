<?php
declare(strict_types=1);

namespace Crustum\Ignis\Mcp\Resources;

use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Database\Driver\Mysql;
use Cake\Database\Driver\Postgres;
use Cake\Database\Driver\Sqlite;
use Cake\Database\Driver\Sqlserver;
use Cake\Datasource\ConnectionManager;
use Crustum\Ignis\Support\PackageRegistry;
use Crustum\Inspector\Package;
use Crustum\Inspector\ProjectManager;
use Crustum\Mcp\Response;
use Crustum\Mcp\Server\Resource;
use Crustum\Mcp\Support\ContainerRegistry;
use Override;
use Throwable;

/**
 * Exposes application information as an MCP resource.
 */
class ApplicationInfo extends Resource
{
    /**
     * Resource description.
     *
     * @var string
     */
    #[Override]
    protected string $description = 'Comprehensive CakePHP application information including runtime and package versions.';

    /**
     * Resource URI.
     *
     * @var string
     */
    #[Override]
    protected string $uri = 'file://instructions/application-info.md';

    /**
     * Resource MIME type.
     *
     * @var string
     */
    #[Override]
    protected string $mimeType = 'text/markdown';

    /**
     * Handle the resource request.
     *
     * The server resolves resources via no-argument construction, so the
     * project inspector is read from the shared container here.
     *
     * @return \Crustum\Mcp\Response Application data
     */
    public function handle(): Response
    {
        $container = ContainerRegistry::getInstance();
        /** @var \Crustum\Inspector\ProjectManager $project */
        $project = $container->get(ProjectManager::class);

        return Response::json([
            'php_version' => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
            'cakephp_version' => $this->resolveCakephpVersion($project),
            'database_engine' => $this->resolveDatabaseEngine(),
            'packages' => array_map(
                static fn(Package $package): array => [
                    'inspector_name' => PackageRegistry::inspectorName($package->name()),
                    'version' => $package->version(),
                    'package_name' => $package->name(),
                ],
                [
                    ...$project->php()->packages()->all(),
                    ...$project->js()->packages()->all(),
                ],
            ),
        ]);
    }

    /**
     * Resolve the installed CakePHP version from packages or configuration.
     *
     * @param \Crustum\Inspector\ProjectManager $project Project manager
     * @return string
     */
    protected function resolveCakephpVersion(ProjectManager $project): string
    {
        $package = $project->php()->package(PackageRegistry::CAKEPHP);

        if ($package instanceof Package) {
            return $package->version();
        }

        $configuredVersion = Configure::read('Cake.version');

        if (is_string($configuredVersion) && $configuredVersion !== '') {
            return $configuredVersion;
        }

        return 'unknown';
    }

    /**
     * Resolve the database driver name without exposing connection details.
     *
     * @return string
     */
    protected function resolveDatabaseEngine(): string
    {
        try {
            $connection = ConnectionManager::get('default');
        } catch (Throwable) {
            return 'default';
        }

        if (!$connection instanceof Connection) {
            return 'default';
        }

        $driver = $connection->getDriver();

        if ($driver instanceof Mysql) {
            return 'mysql';
        }

        if ($driver instanceof Postgres) {
            return 'pgsql';
        }

        if ($driver instanceof Sqlite) {
            return 'sqlite';
        }

        if ($driver instanceof Sqlserver) {
            return 'sqlsrv';
        }

        return 'default';
    }
}
