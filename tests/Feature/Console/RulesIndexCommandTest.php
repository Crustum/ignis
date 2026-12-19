<?php

declare(strict_types=1);

it('regenerates a conflicted index from the rule files', function (): void {
    ensureDirectoryExists(base_path('.ai/rules/ignis'));
    file_put_contents(base_path('.ai/rules/models.md'), "---\npaths:\n  - src/Model/**\n---\n\n# Models\n");
    file_put_contents(base_path('.ai/rules/ignis/tests.md'), "---\npaths:\n  - tests/**\n---\n\n# Tests\n");
    file_put_contents(base_path('.ai/rules/index.md'), "<<<<<<< HEAD\n| a | b |\n=======\n| c | d |\n>>>>>>> feature\n");

    $this->exec('ignis index-rules');

    $this->assertExitSuccess();
    $this->assertOutputContains('Regenerated .ai/rules/index.md');

    $contents = (string)file_get_contents(base_path('.ai/rules/index.md'));

    expect($contents)
        ->not->toContain('<<<<<<<')
        ->toContain('| src/Model/** | .ai/rules/models.md |')
        ->toContain('| tests/** | .ai/rules/ignis/tests.md |');
});

it('refuses to regenerate while rule files contain conflict markers', function (): void {
    ensureDirectoryExists(base_path('.ai/rules'));
    file_put_contents(base_path('.ai/rules/models.md'), "---\npaths:\n<<<<<<< HEAD\n  - src/Model/**\n=======\n  - src/Model/*.php\n>>>>>>> feature\n---\n\n# Models\n");
    file_put_contents(base_path('.ai/rules/index.md'), 'original');

    $this->exec('ignis index-rules');

    $this->assertExitError();
    $this->assertOutputContains('.ai/rules/models.md');

    expect((string)file_get_contents(base_path('.ai/rules/index.md')))->toBe('original');
});

it('refuses to regenerate while managed rule files contain conflict markers', function (): void {
    ensureDirectoryExists(base_path('.ai/rules/ignis'));
    file_put_contents(base_path('.ai/rules/ignis/tests.md'), "---\npaths:\n  - tests/**\n---\n\n# Tests\n>>>>>>> feature\n");

    $this->exec('ignis index-rules');

    $this->assertExitError();
    $this->assertOutputContains('.ai/rules/ignis/tests.md');

    expect(is_file(base_path('.ai/rules/index.md')))->toBeFalse();
});

it('warns about rule files with invalid frontmatter', function (): void {
    ensureDirectoryExists(base_path('.ai/rules'));
    file_put_contents(base_path('.ai/rules/models.md'), "---\npaths:\n  - src/Model/**\n paths:\n  - src/*.php\n---\n\n# Models\n");

    $this->exec('ignis index-rules');

    $this->assertExitSuccess();
    $this->assertErrorContains('Skipped .ai/rules/models.md');
});

it('does not mistake a markdown heading underline for a conflict marker', function (): void {
    ensureDirectoryExists(base_path('.ai/rules'));
    file_put_contents(base_path('.ai/rules/models.md'), "---\npaths:\n  - src/Model/**\n---\n\nTesting\n=======\n");

    $this->exec('ignis index-rules');

    $this->assertExitSuccess();

    expect((string)file_get_contents(base_path('.ai/rules/index.md')))->toContain('| src/Model/** | .ai/rules/models.md |');
});

it('does nothing when there are no project rules', function (): void {
    $this->exec('ignis index-rules');

    $this->assertExitSuccess();
    $this->assertOutputContains('No project rules found');

    expect(is_dir(base_path('.ai/rules')))->toBeFalse();
});

it('indexes rule files grouped in sub-folders', function (): void {
    ensureDirectoryExists(base_path('.ai/rules/billing/providers'));
    ensureDirectoryExists(base_path('.ai/rules/ignis'));
    file_put_contents(base_path('.ai/rules/models.md'), "---\npaths:\n  - app/Models/**\n---\n\n# Models\n");
    file_put_contents(base_path('.ai/rules/billing/invoices.md'), "---\npaths:\n  - app/Billing/Invoices/**\n---\n\n# Invoices\n");
    file_put_contents(base_path('.ai/rules/billing/providers/stripe.md'), "---\npaths:\n  - app/Billing/Stripe/**\n---\n\n# Stripe\n");
    file_put_contents(base_path('.ai/rules/ignis/tests.md'), "---\npaths:\n  - tests/**\n---\n\n# Tests\n");
    ensureDirectoryExists(base_path('.ai/rules/billing/ignis'));
    file_put_contents(base_path('.ai/rules/billing/ignis/limits.md'), "---\npaths:\n  - app/Billing/Limits/**\n---\n\n# Limits\n");
    file_put_contents(base_path('.ai/rules/billing/notes.txt'), "---\npaths:\n  - app/Notes/**\n---\n");

    $this->exec('ignis index-rules');

    $this->assertExitSuccess();

    $index = (string)file_get_contents(base_path('.ai/rules/index.md'));

    expect($index)
        ->toContain('| app/Models/** | .ai/rules/models.md |')
        ->toContain('| app/Billing/Invoices/** | .ai/rules/billing/invoices.md |')
        ->toContain('| app/Billing/Stripe/** | .ai/rules/billing/providers/stripe.md |')
        ->toContain('| app/Billing/Limits/** | .ai/rules/billing/ignis/limits.md |')
        ->toContain('| tests/** | .ai/rules/ignis/tests.md |')
        ->not->toContain('notes.txt')
        ->and(substr_count($index, '.ai/rules/ignis/tests.md'))->toBe(1);
});

it('warns about nested markdown without paths frontmatter, including a nested index', function (): void {
    ensureDirectoryExists(base_path('.ai/rules/billing'));
    file_put_contents(base_path('.ai/rules/billing/invoices.md'), "---\npaths:\n  - app/Billing/**\n---\n\n# Invoices\n");
    file_put_contents(base_path('.ai/rules/billing/index.md'), "# Billing\n");

    $this->exec('ignis index-rules');

    $this->assertExitSuccess();
    $this->assertErrorContains('Skipped .ai/rules/billing/index.md: no valid `paths` frontmatter.');

    expect((string)file_get_contents(base_path('.ai/rules/index.md')))->toContain('| app/Billing/** | .ai/rules/billing/invoices.md |');
});

it('refuses to regenerate while a nested rule file contains conflict markers', function (): void {
    ensureDirectoryExists(base_path('.ai/rules/billing'));
    file_put_contents(base_path('.ai/rules/models.md'), "---\npaths:\n  - app/Models/**\n---\n\n# Models\n");
    file_put_contents(base_path('.ai/rules/billing/invoices.md'), "---\npaths:\n  - app/Billing/**\n---\n\n# Invoices\n<<<<<<< HEAD\n");
    file_put_contents(base_path('.ai/rules/index.md'), 'original');

    $this->exec('ignis index-rules');

    $this->assertExitError();
    $this->assertOutputContains('.ai/rules/billing/invoices.md');

    expect((string)file_get_contents(base_path('.ai/rules/index.md')))->toBe('original');
});

it('skips sub-folders it cannot read', function (): void {
    ensureDirectoryExists(base_path('.ai/rules/locked'));
    file_put_contents(base_path('.ai/rules/models.md'), "---\npaths:\n  - app/Models/**\n---\n\n# Models\n");
    chmod(base_path('.ai/rules/locked'), 0000);

    try {
        $this->exec('ignis index-rules');

        $this->assertExitSuccess();
    } finally {
        chmod(base_path('.ai/rules/locked'), 0755);
    }

    expect((string)file_get_contents(base_path('.ai/rules/index.md')))->toContain('| app/Models/** | .ai/rules/models.md |');
})->skip(
    fn(): bool => PHP_OS_FAMILY === 'Windows' || (function_exists('posix_getuid') && posix_getuid() === 0),
    'Windows cannot make directories unreadable; root can read any directory.',
);
