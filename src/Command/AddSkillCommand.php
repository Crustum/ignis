<?php
declare(strict_types=1);

namespace Crustum\Ignis\Command;

use Cake\Collection\Collection;
use Cake\Command\Command;
use Cake\Console\CommandFactoryInterface;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Crustum\Ignis\Skills\Remote\AuditResult;
use Crustum\Ignis\Skills\Remote\GitHubRepository;
use Crustum\Ignis\Skills\Remote\GitHubSkillProvider;
use Crustum\Ignis\Skills\Remote\RemoteSkill;
use Crustum\Ignis\Skills\Remote\SkillAuditor;
use Crustum\Ignis\Support\ProjectRoot;
use Crustum\Ignis\Trait\ConsolePromptTrait;
use InvalidArgumentException;
use Override;
use RuntimeException;

/**
 * Downloads and installs skills from a remote GitHub repository.
 */
class AddSkillCommand extends Command
{
    use ConsolePromptTrait;

    /**
     * Parsed GitHub repository.
     */
    protected GitHubRepository $repository;

    /**
     * Remote skill provider.
     */
    protected GitHubSkillProvider $fetcher;

    /**
     * Discovered remote skills keyed by skill name.
     *
     * @var \Cake\Collection\Collection<string, \Crustum\Ignis\Skills\Remote\RemoteSkill>
     */
    protected Collection $availableSkills;

    /**
     * Relative project skills directory.
     */
    protected string $defaultSkillsPath = '.ai' . DS . 'skills';

    /**
     * Optional skill provider injected for testing.
     */
    protected ?GitHubSkillProvider $skillProvider = null;

    /**
     * Optional skill auditor injected for testing.
     */
    protected ?SkillAuditor $skillAuditor = null;

    /**
     * Constructor.
     *
     * @param \Cake\Console\CommandFactoryInterface|null $factory Command factory
     * @param \Crustum\Ignis\Skills\Remote\GitHubSkillProvider|null $skillProvider Optional skill provider
     * @param \Crustum\Ignis\Skills\Remote\SkillAuditor|null $skillAuditor Optional skill auditor
     */
    public function __construct(
        ?CommandFactoryInterface $factory = null,
        ?GitHubSkillProvider $skillProvider = null,
        ?SkillAuditor $skillAuditor = null,
    ) {
        parent::__construct($factory);

        $this->skillProvider = $skillProvider;
        $this->skillAuditor = $skillAuditor;
    }

    /**
     * Execute the command.
     *
     * @return int|null
     */
    public function execute(): ?int
    {
        $this->applyProjectOption();
        $this->displayHeader();
        if (!$this->initializeRepository()) {
            return static::CODE_ERROR;
        }

        if (!$this->discoverAvailableSkills()) {
            return static::CODE_ERROR;
        }

        return $this->handleAction();
    }

    /**
     * Parse and validate the GitHub repository input.
     *
     * @return bool
     */
    protected function initializeRepository(): bool
    {
        $repository = $this->parseRepository();
        if (!$repository instanceof GitHubRepository) {
            return false;
        }

        $this->repository = $repository;
        $this->fetcher = $this->skillProvider ?? new GitHubSkillProvider($this->repository);

        return true;
    }

    /**
     * Discover skills from the configured repository.
     *
     * @return bool
     */
    protected function discoverAvailableSkills(): bool
    {
        try {
            $this->availableSkills = $this->promptSpin(
                fn(): Collection => $this->fetcher->discoverSkills(),
                "Fetching skills from {$this->repository->source()}...",
            );
        } catch (RuntimeException $runtimeException) {
            $this->io->error($runtimeException->getMessage());

            return false;
        }

        if ($this->availableSkills->isEmpty()) {
            $this->io->error('No valid skills are found in the repository. Each skill must live in its own directory containing a SKILL.md or SKILL.twig вЂ” a SKILL.md at the repository root is not a skill. SKILL.blade.php is not supported.');

            return false;
        }

        return true;
    }

    /**
     * Route to list or install actions.
     *
     * @return int|null
     */
    protected function handleAction(): ?int
    {
        if ($this->args->getBooleanOption('list') === true) {
            return $this->displaySkillsTable();
        }

        return $this->installSkills();
    }

    /**
     * Parse repository input from argument or prompt.
     *
     * @return \Crustum\Ignis\Skills\Remote\GitHubRepository|null
     */
    protected function parseRepository(): ?GitHubRepository
    {
        $input = $this->args->getArgument('repo');
        if (!is_string($input) || $input === '') {
            if (!$this->isInteractive()) {
                $this->io->error('Repository argument is required in non-interactive mode.');

                return null;
            }

            $input = $this->promptText(
                'Which GitHub repository would you like to fetch skills from?',
                'e.g., vercel-labs/agent-skills or https://github.com/owner/repo',
                function (string $value): ?string {
                    try {
                        GitHubRepository::fromInput($value);

                        return null;
                    } catch (InvalidArgumentException $invalidArgumentException) {
                        return $invalidArgumentException->getMessage();
                    }
                },
            );
        }

        try {
            return GitHubRepository::fromInput($input);
        } catch (InvalidArgumentException $invalidArgumentException) {
            $this->io->error($invalidArgumentException->getMessage());

            return null;
        }
    }

    /**
     * Render the command header.
     *
     * @return void
     */
    protected function displayHeader(): void
    {
        $projectName = (string)Configure::read('App.name', 'Application');
        $this->displayIgnisHeader('Skill', $projectName);
    }

    /**
     * Render available skills.
     *
     * @return int|null
     */
    protected function displaySkillsTable(): ?int
    {
        $this->displayNote(
            "Found {$this->availableSkills->count()} available skills",
        );
        $this->displayGrid(array_keys($this->availableSkills->toArray()));

        return static::CODE_SUCCESS;
    }

    /**
     * Install selected skills from the repository.
     *
     * @return int|null
     */
    protected function installSkills(): ?int
    {
        $selectedSkills = $this->selectSkills();
        if ($selectedSkills->isEmpty()) {
            $this->io->warning('No skills are selected.');

            return static::CODE_SUCCESS;
        }

        $skillsToInstall = $this->skillsToInstall($selectedSkills);
        if ($skillsToInstall->isEmpty()) {
            return static::CODE_SUCCESS;
        }

        $auditAllowed = $this->runAuditBeforeInstall($skillsToInstall);
        if ($auditAllowed === null) {
            return static::CODE_ERROR;
        }

        if ($auditAllowed === false) {
            return static::CODE_SUCCESS;
        }

        $results = $this->promptSpin(
            fn(): array => $this->addSkills($skillsToInstall),
            'Downloading skills...',
        );
        if ($results['installedNames'] !== []) {
            $this->io->success('Skills installed:');
            $this->displayGrid($results['installedNames']);
            $this->runIgnisUpdate();
            $this->showOutro();
        }

        if ($results['failedDetails'] !== []) {
            $this->io->error('Some skills failed to install:');

            $rows = [];

            foreach ($results['failedDetails'] as $name => $reason) {
                $rows[] = [$name, $reason];
            }

            $this->displayTable(['Skill', 'Reason'], $rows);
        }

        return static::CODE_SUCCESS;
    }

    /**
     * Select skills to install from flags or prompt.
     *
     * @return \Cake\Collection\Collection<string, \Crustum\Ignis\Skills\Remote\RemoteSkill>
     */
    protected function selectSkills(): Collection
    {
        if ($this->args->getBooleanOption('all') === true) {
            return $this->availableSkills;
        }

        $skillOptions = $this->args->getArrayOption('skill') ?? [];
        if ($skillOptions !== []) {
            return $this->availableSkills->filter(
                fn(RemoteSkill $skill, string $name): bool => in_array($name, $skillOptions, true),
            );
        }

        if (!$this->isInteractive()) {
            $this->io->error('Use --all or --skill to select skills in non-interactive mode.');

            return new Collection([]);
        }

        $options = $this->availableSkills
            ->map(fn(RemoteSkill $skill, string $name): array => [$name => $name])
            ->reduce(fn(array $carry, array $item): array => array_merge($carry, $item), []);
        $selected = $this->promptMultiselect(
            'Which skills would you like to install?',
            $options,
            [],
            true,
            'Use --all to install all skills at once',
        );

        return $this->availableSkills->filter(
            fn(RemoteSkill $skill, string $name): bool => in_array($name, $selected, true),
        );
    }

    /**
     * Filter out existing skills unless overwrite is confirmed.
     *
     * @param \Cake\Collection\Collection<string, \Crustum\Ignis\Skills\Remote\RemoteSkill> $skills Selected skills
     * @return \Cake\Collection\Collection<string, \Crustum\Ignis\Skills\Remote\RemoteSkill>
     */
    protected function skillsToInstall(Collection $skills): Collection
    {
        $existingSkills = $skills->filter(fn(RemoteSkill $skill): bool => $this->skillExists($skill));
        $newSkills = $skills->filter(fn(RemoteSkill $skill): bool => !$this->skillExists($skill));

        if ($existingSkills->isEmpty() || $this->shouldUpdateExisting($existingSkills)) {
            return $skills;
        }

        return $newSkills;
    }

    /**
     * Determine whether existing skills should be overwritten.
     *
     * @param \Cake\Collection\Collection<string, \Crustum\Ignis\Skills\Remote\RemoteSkill> $existingSkills Existing skills
     * @return bool
     */
    protected function shouldUpdateExisting(Collection $existingSkills): bool
    {
        if ($this->args->getBooleanOption('force') === true) {
            return true;
        }

        if (!$this->isInteractive()) {
            return false;
        }

        return $this->promptConfirm("Update {$existingSkills->count()} existing skill(s)?");
    }

    /**
     * Determine whether a skill directory already exists.
     *
     * @param \Crustum\Ignis\Skills\Remote\RemoteSkill $skill Remote skill
     * @return bool
     */
    protected function skillExists(RemoteSkill $skill): bool
    {
        return is_dir($this->skillTargetPath($skill));
    }

    /**
     * Resolve the local install path for a skill.
     *
     * @param \Crustum\Ignis\Skills\Remote\RemoteSkill $skill Remote skill
     * @return string
     */
    protected function skillTargetPath(RemoteSkill $skill): string
    {
        return ProjectRoot::path() . DS . $this->defaultSkillsPath . DS . $skill->name;
    }

    /**
     * Download and install skills to the project.
     *
     * @param \Cake\Collection\Collection<string, \Crustum\Ignis\Skills\Remote\RemoteSkill> $skills Skills to install
     * @return array{installedNames: array<int, string>, failedDetails: array<string, string>}
     */
    protected function addSkills(Collection $skills): array
    {
        $results = ['installedNames' => [], 'failedDetails' => []];

        foreach ($skills as $skill) {
            $targetPath = $this->skillTargetPath($skill);
            $temporaryPath = dirname($targetPath) . DS . '.' . $skill->name . '-' . bin2hex(random_bytes(4));

            try {
                if (!$this->fetcher->downloadSkill($skill, $temporaryPath)) {
                    $results['failedDetails'][$skill->name] = 'Download failed';
                    $this->deleteDirectory($temporaryPath);

                    continue;
                }

                if (!$this->moveDirectory($temporaryPath, $targetPath)) {
                    $results['failedDetails'][$skill->name] = "Install failed, download kept at {$temporaryPath}";

                    continue;
                }

                $results['installedNames'][] = $skill->name;
            } catch (RuntimeException $exception) {
                $results['failedDetails'][$skill->name] = $exception->getMessage();
                $this->deleteDirectory($temporaryPath);
            }
        }

        return $results;
    }

    /**
     * Run security audit before installing skills.
     *
     * Returns true to continue, false when the user declines a risky install,
     * or null when no auditor is configured (caller should exit with an error).
     *
     * @param \Cake\Collection\Collection<string, \Crustum\Ignis\Skills\Remote\RemoteSkill> $selectedSkills Selected skills
     * @return bool|null
     */
    protected function runAuditBeforeInstall(Collection $selectedSkills): ?bool
    {
        if ($this->args->getBooleanOption('skip-audit') === true) {
            return true;
        }

        $auditor = $this->skillAuditor ?? new SkillAuditor();

        if (!$auditor->isConfigured()) {
            $this->io->warning(
                'No remote skill auditor is configured (Ignis.hosted.audit_url / IGNIS_HOSTED_AUDIT_URL).',
            );
            $this->io->warning(
                'Set an audit endpoint, or re-run with --skip-audit to install without an audit.',
            );

            return null;
        }

        $skillNames = array_keys($selectedSkills->toArray());

        $auditResults = $this->promptSpin(
            fn(): array => $this->auditSkills($selectedSkills),
            'Running security audit...',
        );

        if (!$this->hasRiskySkills($auditResults)) {
            return true;
        }

        $this->displayAuditResults($auditResults, $skillNames);

        if (!$this->isInteractive()) {
            return true;
        }

        return $this->promptConfirm('Do you want to install these skills?');
    }

    /**
     * Audit selected skills grouped by their repository parent directory.
     *
     * The audit service resolves a skill as source + '/' + name, so each skill
     * has to be sent under its own parent directory.
     *
     * @param \Cake\Collection\Collection<string, \Crustum\Ignis\Skills\Remote\RemoteSkill> $skills Selected skills
     * @return array<string, array<int, \Crustum\Ignis\Skills\Remote\AuditResult>>
     */
    protected function auditSkills(Collection $skills): array
    {
        $auditor = $this->skillAuditor ?? new SkillAuditor();
        $results = [];

        foreach ($skills->groupBy($this->skillParent(...)) as $parent => $group) {
            $source = $this->repository->fullName() . ($parent === '' ? '' : '/' . $parent);
            $names = [];
            foreach ($group as $skill) {
                $names[] = $skill->name;
            }

            $results = [...$results, ...$auditor->audit($source, $names)];
        }

        return $results;
    }

    /**
     * Resolve a skill's repository parent directory.
     *
     * @param \Crustum\Ignis\Skills\Remote\RemoteSkill $skill Remote skill
     * @return string
     */
    protected function skillParent(RemoteSkill $skill): string
    {
        $path = $skill->path;

        return str_contains($path, '/') ? substr($path, 0, (int)strrpos($path, '/')) : '';
    }

    /**
     * Render audit results in a table.
     *
     * @param array<string, array<int, \Crustum\Ignis\Skills\Remote\AuditResult>> $auditResults Audit results
     * @param array<int, string> $skillNames Skill names
     * @return void
     */
    protected function displayAuditResults(array $auditResults, array $skillNames): void
    {
        $partnerKeys = new Collection($auditResults)
            ->map(fn(array $results): array => array_map(
                fn(AuditResult $auditResult): string => $auditResult->partner,
                $results,
            ))
            ->reduce(fn(array $carry, array $partners): array => array_merge($carry, $partners), []);

        $partnerKeys = array_values(array_unique($partnerKeys));

        $headers = array_merge(['Skill'], array_map(ucfirst(...), $partnerKeys));
        $rows = [];

        foreach ($skillNames as $skillName) {
            $partnerResults = $auditResults[$skillName] ?? [];
            $partnerMap = new Collection($partnerResults)
                ->indexBy(fn(AuditResult $auditResult): string => $auditResult->partner)
                ->toArray();

            $row = [$skillName];

            foreach ($partnerKeys as $partnerKey) {
                $row[] = isset($partnerMap[$partnerKey])
                    ? $this->colorizeRisk($partnerMap[$partnerKey])
                    : 'вЂ”';
            }

            $rows[] = $row;
        }

        $this->io->out('');
        $this->displayNote('Security Audit');
        $this->displayTable($headers, $rows);
    }

    /**
     * Determine whether any audit results exceed the risk threshold.
     *
     * @param array<string, array<int, \Crustum\Ignis\Skills\Remote\AuditResult>> $auditResults Audit results
     * @return bool
     */
    protected function hasRiskySkills(array $auditResults): bool
    {
        foreach ($auditResults as $results) {
            foreach ($results as $result) {
                if ($result->risk->weight() >= 3) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Colorize a risk label for console output.
     *
     * @param \Crustum\Ignis\Skills\Remote\AuditResult $result Audit result
     * @return string
     */
    protected function colorizeRisk(AuditResult $result): string
    {
        return match ($result->risk->color()) {
            'red' => '<error>' . $result->risk->label() . '</error>',
            'yellow' => '<warning>' . $result->risk->label() . '</warning>',
            'green' => '<success>' . $result->risk->label() . '</success>',
            default => '<comment>' . $result->risk->label() . '</comment>',
        };
    }

    /**
     * Run ignis update after installing skills.
     *
     * @return void
     */
    protected function runIgnisUpdate(): void
    {
        $this->executeCommand(UpdateCommand::class, ['--no-interaction']);
    }

    /**
     * Render the command outro banner.
     *
     * @return void
     */
    protected function showOutro(): void
    {
        $this->displayOutro('Enjoy the ignis');
    }

    /**
     * Move a downloaded skill into place, replacing any existing skill.
     *
     * @param string $from Temporary download directory
     * @param string $to Skill target directory
     * @return bool Whether the move succeeded
     */
    protected function moveDirectory(string $from, string $to): bool
    {
        if (is_dir($to)) {
            $this->deleteDirectory($to);
        }

        return rename($from, $to);
    }

    /**
     * Recursively delete a directory.
     *
     * @param string $path Directory path
     * @return void
     */
    protected function deleteDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        $items = scandir($path);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.') {
                continue;
            }

            if ($item === '..') {
                continue;
            }

            $target = $path . DS . $item;

            if (is_dir($target)) {
                $this->deleteDirectory($target);
            } else {
                unlink($target);
            }
        }

        rmdir($path);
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
            ->addArgument('repo', [
                'help' => 'GitHub repository (owner/repo or full URL)',
                'required' => false,
            ])
            ->addOption('list', [
                'help' => 'List available skills',
                'boolean' => true,
            ])
            ->addOption('all', [
                'help' => 'Install all skills',
                'boolean' => true,
            ])
            ->addOption('skill', [
                'help' => 'Specific skills to install',
                'multiple' => true,
            ])
            ->addOption('force', [
                'help' => 'Overwrite existing skills',
                'boolean' => true,
            ])
            ->addOption('skip-audit', [
                'help' => 'Skip security audit',
                'boolean' => true,
            ]);

        return $parser;
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'ignis add-skill';
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Add skills from a remote GitHub repository';
    }
}
