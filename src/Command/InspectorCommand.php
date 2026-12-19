<?php
declare(strict_types=1);

namespace Crustum\Ignis\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\CommandFactoryInterface;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Crustum\Ignis\Support\CommandNormalizer;
use Crustum\Ignis\Support\PharMode;
use Crustum\Ignis\Trait\ConsolePromptTrait;
use Crustum\Mcp\Command\McpInspectorCommand;
use Override;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Opens the MCP Inspector for the Cake Ignis server.
 */
class InspectorCommand extends Command
{
    use ConsolePromptTrait;

    /**
     * Constructor.
     *
     * @param \Cake\Console\CommandFactoryInterface|null $factory Command factory
     */
    public function __construct(?CommandFactoryInterface $factory = null)
    {
        parent::__construct($factory);
    }

    /**
     * Execute the command.
     *
     * @param \Cake\Console\Arguments $args Command arguments
     * @param \Cake\Console\ConsoleIo $io Console IO
     * @return int|null
     */
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $project = $args->getOption('project');

        if (is_string($project) && $project !== '') {
            $this->applyProjectOption($args);

            return $this->executeIsolatedInspector($args, $io);
        }

        $inspectorArgs = ['cake-ignis'];

        $host = $args->getOption('host');

        if (is_string($host) && $host !== '') {
            $inspectorArgs[] = '--host=' . $host;
        }

        $port = $args->getOption('port');

        if (is_string($port) && $port !== '') {
            $inspectorArgs[] = '--port=' . $port;
        }

        $url = $args->getOption('url');

        if (is_string($url) && $url !== '') {
            $inspectorArgs[] = '--url=' . $url;
        }

        return $this->executeCommand(McpInspectorCommand::class, $inspectorArgs, $io);
    }

    /**
     * Launch the MCP Inspector against the isolated entrypoint.
     *
     * Vendor `McpInspectorCommand` hardcodes `ROOT/bin/cake.php mcp start`,
     * which fails on hosts without the MCP plugin. In isolated mode the
     * spawned STDIO server must be this package (`bin/ignis` or PHAR)
     * with `--project` instead.
     *
     * @param \Cake\Console\Arguments $args Command arguments
     * @param \Cake\Console\ConsoleIo $io Console IO
     * @return int|null
     */
    protected function executeIsolatedInspector(Arguments $args, ConsoleIo $io): ?int
    {
        $project = PharMode::resolveProject((string)$args->getOption('project'));
        $handle = 'cake-ignis';
        $serverConfig = $this->buildIsolatedServerConfig($project);

        $env = [];
        $host = $args->getOption('host');

        if (is_string($host) && $host !== '') {
            $env['HOST'] = $host;
        }

        $port = $args->getOption('port');

        if (is_string($port) && $port !== '') {
            $env['CLIENT_PORT'] = $port;
        }

        $io->info("Starting the MCP Inspector for server [{$handle}]");

        $guidance = [
            'Transport Type' => 'STDIO',
            'Command' => $serverConfig['command'],
            'Arguments' => implode(' ', $serverConfig['args']),
            'Protocol Era' => 'modern',
            'Project' => $project,
        ];

        $configPath = tempnam(sys_get_temp_dir(), 'mcp-inspector-');

        if ($configPath === false) {
            $io->error('Unable to write the MCP Inspector configuration file.');

            return static::CODE_ERROR;
        }

        file_put_contents($configPath, (string)json_encode([
            'mcpServers' => [$handle => $serverConfig + ['protocolEra' => 'modern']],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $guidance['Config'] = $configPath;

        foreach ($guidance as $guidanceKey => $guidanceValue) {
            $io->out(sprintf('%s => %s', $guidanceKey, $guidanceValue));
        }

        $io->out('');
        $this->flushOutput();

        $process = new Process(['npx', '@modelcontextprotocol/inspector', '--config', $configPath], $project, $env);
        $process->setTimeout(null);

        try {
            $process->mustRun(function (int|string $type, string $buffer): void {
                echo $buffer;
                $this->flushOutput();
            });
        } catch (Throwable $throwable) {
            $io->error('Failed to start MCP Inspector: ' . $throwable->getMessage());

            return static::CODE_ERROR;
        }

        return static::CODE_SUCCESS;
    }

    /**
     * Build the STDIO server config pointing at the isolated entrypoint.
     *
     * @param string $project Target CakePHP project root
     * @return array{command: string, args: array<int, string>, type: string}
     */
    protected function buildIsolatedServerConfig(string $project): array
    {
        $php = Configure::read('Ignis.executable_paths.php') ?: PHP_BINARY;
        $normalized = CommandNormalizer::normalize((string)$php);

        if (PharMode::isPhar()) {
            $entrypoint = PharMode::pharPath();
        } else {
            $entrypoint = dirname(__DIR__, 2) . DS . 'bin' . DS . 'ignis';
        }

        return [
            'type' => 'stdio',
            'command' => str_replace('\\', '/', $normalized['command']),
            'args' => [
                ...array_map(static fn(string $arg): string => str_replace('\\', '/', $arg), $normalized['args']),
                str_replace('\\', '/', $entrypoint),
                'mcp',
                '--project=' . str_replace('\\', '/', $project),
            ],
        ];
    }

    /**
     * Flush output buffers so long-running commands stream under piped STDOUT.
     *
     * @return void
     */
    protected function flushOutput(): void
    {
        if (defined('STDOUT')) {
            fflush(STDOUT);
        }
    }

    /**
     * Build the option parser.
     *
     * @param \Cake\Console\ConsoleOptionParser $parser Option parser
     * @return \Cake\Console\ConsoleOptionParser
     */
    #[Override]
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser = parent::buildOptionParser($parser);
        $parser = $this->configureIgnisOptionParser($parser);

        $parser
            ->addOption('host', [
                'help' => 'The host the inspector should bind to.',
                'default' => null,
            ])
            ->addOption('port', [
                'help' => 'The port the inspector should bind to.',
                'default' => null,
            ])
            ->addOption('url', [
                'help' => 'Absolute MCP server URL for HTTP transport.',
                'default' => null,
            ]);

        return $parser;
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'ignis inspector';
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Open the MCP Inspector for the Cake Ignis server';
    }
}
