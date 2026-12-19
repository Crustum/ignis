<?php
declare(strict_types=1);

namespace Crustum\Ignis\Support;

use Phar;

/**
 * Detects isolated PHAR / cpx execution and resolves the target project.
 */
class PharMode
{
    /**
     * Whether the current process runs inside the Ignis PHAR.
     *
     * @return bool
     */
    public static function isPhar(): bool
    {
        return Phar::running() !== '';
    }

    /**
     * Whether isolated execution was explicitly requested.
     *
     * True inside a PHAR, or when `IGNIS_PHAR` / `IGNIS_ISOLATED` is set
     * (`bin/ignis` sets the latter so tool subprocesses call back into
     * the isolated entrypoint instead of the host `bin/cake.php`).
     *
     * @return bool
     */
    public static function isIsolated(): bool
    {
        if (self::isPhar()) {
            return true;
        }

        $env = env('IGNIS_PHAR', false);

        if (in_array($env, [true, '1', 1, 'true'], true)) {
            return true;
        }

        $isolated = env('IGNIS_ISOLATED', false);

        return in_array($isolated, [true, '1', 1, 'true'], true);
    }

    /**
     * Resolve the running PHAR path, or empty string when not in PHAR.
     *
     * @return string
     */
    public static function pharPath(): string
    {
        return Phar::running(false);
    }

    /**
     * Resolve the isolated entrypoint for MCP server commands.
     *
     * PHAR path when running inside the PHAR, otherwise the bundled
     * bin/ignis next to this package. Null when neither is available,
     * in which case isolated commands cannot be written.
     *
     * @return string|null
     */
    public static function entrypoint(): ?string
    {
        if (self::isPhar()) {
            return self::pharPath();
        }

        $candidate = dirname(__DIR__, 2) . DS . 'bin' . DS . 'ignis';

        return is_file($candidate) ? $candidate : null;
    }

    /**
     * Resolve the target CakePHP project root.
     *
     * Priority: explicit --project option, IGNIS_PROJECT env, current working directory.
     *
     * @param string|null $projectOption Project path from CLI option
     * @return string
     */
    public static function resolveProject(?string $projectOption = null): string
    {
        if (is_string($projectOption) && $projectOption !== '') {
            return self::normalizePath($projectOption);
        }

        $env = env('IGNIS_PROJECT', null);

        if (is_string($env) && $env !== '') {
            return self::normalizePath($env);
        }

        $override = ProjectRoot::override();

        if (is_string($override) && $override !== '') {
            return $override;
        }

        if (defined('ROOT')) {
            return (string)ROOT;
        }

        return (string)getcwd();
    }

    /**
     * Normalize a project path without requiring it to exist (tests, dry runs).
     *
     * @param string $path Raw path
     * @return string
     */
    protected static function normalizePath(string $path): string
    {
        $real = realpath($path);

        if ($real !== false) {
            return $real;
        }

        return rtrim($path, '/\\');
    }
}
