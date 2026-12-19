<?php
declare(strict_types=1);

namespace Crustum\Ignis\Support;

use Cake\Http\BaseApplication;

/**
 * Holds the booted host application for support helpers.
 *
 * Set once during plugin bootstrap, read by helpers that need the running
 * application (routes, middleware) rather than a fresh instance.
 */
class BootedApplication
{
    /**
     * Booted application instance, null before plugin bootstrap.
     *
     * @var \Cake\Http\BaseApplication|null
     */
    protected static ?BaseApplication $instance = null;

    /**
     * Remember the booted host application.
     *
     * @param \Cake\Http\BaseApplication|null $app Booted application
     * @return void
     */
    public static function set(?BaseApplication $app): void
    {
        self::$instance = $app;
    }

    /**
     * Return the booted host application, if captured.
     *
     * @return \Cake\Http\BaseApplication|null
     */
    public static function get(): ?BaseApplication
    {
        return self::$instance;
    }

    /**
     * Forget the captured application, used by tests and long-lived processes.
     *
     * @return void
     */
    public static function clear(): void
    {
        self::$instance = null;
    }
}
