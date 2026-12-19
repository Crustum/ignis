<?php
declare(strict_types=1);

namespace Crustum\Ignis\Command;

use Cake\Collection\Collection;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Crustum\Ignis\Mcp\ToolRegistry;
use Crustum\Ignis\Trait\ConsolePromptTrait;
use Override;
use ReflectionClass;

/**
 * Lists Ignis MCP tools available in the current project.
 */
class ListToolsCommand extends Command
{
    use ConsolePromptTrait;

    /**
     * Execute the command.
     *
     * @param \Cake\Console\Arguments $args Command arguments
     * @param \Cake\Console\ConsoleIo $io Console IO
     * @return int|null
     */
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $this->applyProjectOption($args);

        $names = ToolRegistry::getToolNames();
        ksort($names);
        $tools = new Collection($names);

        if ($tools->isEmpty()) {
            $io->info('No Ignis MCP tools available in this project.');

            return static::CODE_SUCCESS;
        }

        if ((string)$args->getOption('format') === 'json') {
            $this->displayToolsJson($io, $tools);

            return static::CODE_SUCCESS;
        }

        $projectName = (string)Configure::read('App.name', 'Application');
        $this->displayIgnisHeader($io, 'Tools', $projectName);

        $count = $tools->count();
        $this->displayNote($io, "Found {$count} tool" . ($count === 1 ? '' : 's'));

        $this->displayToolsList($io, $tools);

        return static::CODE_SUCCESS;
    }

    /**
     * Render tools as a list with highlighted names.
     *
     * @param \Cake\Console\ConsoleIo $io Console IO
     * @param \Cake\Collection\Collection<string, class-string> $tools Tool names mapped to classes
     * @return void
     */
    protected function displayToolsList(ConsoleIo $io, Collection $tools): void
    {
        foreach ($tools as $name => $class) {
            $io->out('');
            $io->out("<info>{$name}</info>");
            $io->out($this->describe($class));
        }
    }

    /**
     * Render tools as JSON.
     *
     * @param \Cake\Console\ConsoleIo $io Console IO
     * @param \Cake\Collection\Collection<string, class-string> $tools Tool names mapped to classes
     * @return void
     */
    protected function displayToolsJson(ConsoleIo $io, Collection $tools): void
    {
        $list = [];

        foreach ($tools as $name => $class) {
            $list[] = ['name' => $name, 'description' => $this->describe($class)];
        }

        $io->out((string)json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), 0);
    }

    /**
     * Read a tool description without instantiating the tool.
     *
     * @param class-string $class Tool class name
     * @return string
     */
    protected function describe(string $class): string
    {
        $defaults = (new ReflectionClass($class))->getDefaultProperties();
        $description = $defaults['description'] ?? '';

        return is_string($description) ? $description : '';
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
            ->addOption('format', [
                'help' => 'Output format: list or json.',
                'default' => 'list',
                'choices' => ['list', 'json'],
            ]);

        return $parser;
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'ignis list-tools';
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'List all available Ignis MCP tools in the current project';
    }
}
