<?php
declare(strict_types=1);

namespace Crustum\Ignis\Command;

use Cake\Command\Command;
use Cake\Console\ConsoleOptionParser;
use Crustum\Ignis\Rules\RuleRepository;
use Crustum\Ignis\Trait\ConsolePromptTrait;
use Override;

/**
 * Regenerates the project rules index from the rule files in .ai/rules.
 */
class RulesIndexCommand extends Command
{
    use ConsolePromptTrait;

    /**
     * Constructor.
     *
     * @param \Crustum\Ignis\Rules\RuleRepository $ruleRepository Rule repository
     */
    public function __construct(protected RuleRepository $ruleRepository)
    {
        parent::__construct();
    }

    /**
     * Execute the command.
     *
     * @return int|null
     */
    public function execute(): ?int
    {
        $this->applyProjectOption();

        if (!$this->ruleRepository->exists()) {
            $this->io->info('No project rules found in .ai/rules.');

            return static::CODE_SUCCESS;
        }

        $conflicted = $this->ruleRepository->conflictedFiles();
        if ($conflicted !== []) {
            $this->io->error('Resolve the merge conflicts in these rule files first:');

            foreach ($conflicted as $file) {
                $this->io->out('  - ' . $this->ruleRepository->relativePath($file));
            }

            return static::CODE_ERROR;
        }

        foreach ($this->ruleRepository->unindexedFiles() as $file) {
            $this->io->warning('Skipped ' . $this->ruleRepository->relativePath($file) . ': no valid `paths` frontmatter.');
        }

        $path = $this->ruleRepository->writeIndex();
        $this->io->info('Regenerated ' . $this->ruleRepository->relativePath($path) . '.');

        return static::CODE_SUCCESS;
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

        return $this->configureIgnisOptionParser($parser);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'ignis index-rules';
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Regenerate the project rules index from the rule files in .ai/rules';
    }
}
