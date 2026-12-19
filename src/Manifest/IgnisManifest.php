<?php
declare(strict_types=1);

namespace Crustum\Ignis\Manifest;

use Crustum\Ignis\IgnisPlugin;
use Crustum\PluginManifest\Manifest\ManifestOps;
use Crustum\PluginManifest\Manifest\Tag;

/**
 * Standalone manifest provider for the Ignis plugin.
 *
 * Plain class without interface or trait dependencies, so the plugin loads
 * and runs without `crustum/plugin-manifest` installed. Discovered by the
 * installer through the provider convention when the plugin class itself
 * provides no manifest. All package references stay inside method bodies,
 * which only execute when the installer (and therefore the package) exists.
 */
final class IgnisManifest
{
    /**
     * Plugin install assets via crustum/plugin-manifest.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function manifest(): array
    {
        $pluginPath = dirname(__DIR__, 2);
        $plugin = ManifestOps::pluginName(IgnisPlugin::class);

        return array_merge(
            ManifestOps::manifestConfig(
                $plugin,
                $pluginPath . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'ignis.php',
                CONFIG . 'ignis.php',
                false,
            ),
            ManifestOps::manifestBootstrapAppend(
                $plugin,
                "if (file_exists(CONFIG . 'ignis.php')) {\n    Configure::load('ignis', 'default');\n}",
                '// Ignis Plugin Configuration',
            ),
            ManifestOps::manifestDependencies($plugin, [
                'Crustum/Mcp' => [
                    'required' => true,
                    'tags' => [Tag::CONFIG, Tag::BOOTSTRAP],
                    'reason' => 'MCP runtime for cake-ignis (Registrar, ContainerInvoker, mcp start)',
                ],
            ]),
            ManifestOps::manifestStarRepo($plugin, 'Crustum/ignis'),
        );
    }
}
