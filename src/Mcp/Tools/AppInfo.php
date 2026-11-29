<?php
declare(strict_types=1);

namespace Crustum\Ignis\Mcp\Tools;

use Cake\Core\Configure;
use Crustum\Ignis\Support\ProjectRoot;
use Crustum\JsonSchema\Contracts\JsonSchema;
use Crustum\Mcp\Request;
use Crustum\Mcp\Response;
use Crustum\Mcp\Server\Tool;
use Crustum\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;
use Throwable;

/**
 * Reports the application stack at a glance.
 */
#[IsReadOnly]
class AppInfo extends Tool
{
    /**
     * Packages worth calling out for stack detection.
     *
     * @var list<string>
     */
    private const array NOTABLE = [
        'cakephp/cakephp',
        'cakephp/bake',
        'cakephp/migrations',
        'cakephp/authorization',
        'cakephp/authentication',
        'cakephp/queue',
        'cakephp/debug_kit',
        'cakephp/cakephp-codesniffer',
        'crustum/ignis',
        'crustum/mcp',
        'crustum/inspector',
        'crustum/cakephp-skills',
        'friendsofcake/bootstrap-ui',
        'pestphp/pest',
        'phpunit/phpunit',
        'phpstan/phpstan',
        'rector/rector',
        'mockery/mockery',
    ];

    /**
     * Tool description.
     *
     * @var string
     */
    #[Override]
    protected string $description = 'Report the application stack: CakePHP/PHP versions plus the notable installed '
        . 'packages (cakephp/cakephp, Ignis, DebugKit, Pest/PHPUnit, ...). '
        . 'Use it to learn the stack before writing code.';

    /**
     * Define the tool input schema.
     *
     * @param \Crustum\JsonSchema\Contracts\JsonSchema $schema JSON schema builder
     * @return array<string, mixed>
     */
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    /**
     * Handle the tool request.
     *
     * @param \Crustum\Mcp\Request $request MCP request
     * @return \Crustum\Mcp\Response Stack report
     */
    public function handle(Request $request): Response
    {
        $out = [];

        $cakeVersion = $this->cakeVersion();

        if ($cakeVersion !== '') {
            $out[] = 'CakePHP: ' . $cakeVersion;
        }

        $out[] = 'PHP: ' . PHP_VERSION;

        $configured = Configure::read('App.namespace');

        if (is_string($configured) && $configured !== '') {
            $out[] = 'App namespace: ' . $configured;
        }

        $packages = $this->notablePackages();

        if ($packages !== []) {
            $out[] = '';
            $out[] = 'Notable packages: ' . implode(', ', $packages);
        }

        return Response::text(implode("\n", $out));
    }

    /**
     * Resolve the CakePHP version from the project lock file.
     *
     * @return string
     */
    private function cakeVersion(): string
    {
        $installed = $this->installedPackages();

        return $installed['cakephp/cakephp'] ?? '';
    }

    /**
     * Scan composer.lock for the notable packages.
     *
     * @return list<string>
     */
    private function notablePackages(): array
    {
        $installed = $this->installedPackages();
        $found = [];

        foreach (self::NOTABLE as $name) {
            if (isset($installed[$name])) {
                $found[] = $name . ' ' . $installed[$name];
            }
        }

        return $found;
    }

    /**
     * Read installed package versions from the project lock file.
     *
     * @return array<string, string>
     */
    private function installedPackages(): array
    {
        $lock = ProjectRoot::path() . DIRECTORY_SEPARATOR . 'composer.lock';

        if (!is_file($lock)) {
            return [];
        }

        try {
            $contents = file_get_contents($lock);

            if (!is_string($contents)) {
                return [];
            }

            $data = json_decode($contents, true);
        } catch (Throwable) {
            return [];
        }

        if (!is_array($data)) {
            return [];
        }

        $installed = [];

        foreach (array_merge($data['packages'] ?? [], $data['packages-dev'] ?? []) as $package) {
            if (is_array($package) && isset($package['name']) && is_string($package['name'])) {
                $installed[$package['name']] = isset($package['version']) && is_string($package['version'])
                    ? $package['version']
                    : '';
            }
        }

        return $installed;
    }
}
