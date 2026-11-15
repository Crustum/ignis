<?php
declare(strict_types=1);

use Cake\Core\Configure;
use Crustum\Ignis\Mcp\ToolRegistry;
use Crustum\Ignis\Mcp\Tools\DatabaseConnections;

beforeEach(function (): void {
    ToolRegistry::clearCache();
    Configure::write('App.name', 'TestApp');
    Configure::write('Ignis.mcp.tools.exclude', []);
});

afterEach(function (): void {
    Configure::delete('Ignis.mcp.tools.exclude');
    Configure::delete('Ignis.mcp.tools.include');
    ToolRegistry::clearCache();
});

it('lists available tools', function (): void {
    $this->exec('ignis list-tools');

    $this->assertExitSuccess();
    $this->assertOutputContains('Found ');
    $this->assertOutputContains('DatabaseConnections');
})->skip(fn(): bool => isPreferLowestCi(), preferLowestPromptsStdoutSkipReason());

it('outputs tools as JSON', function (): void {
    $this->exec('ignis list-tools --format json');

    $this->assertExitSuccess();

    $json = json_decode(implode("\n", $this->_out->messages()), true);

    expect($json)->toBeArray()->and($json)->not->toBeEmpty();
    expect($json[0])->toHaveKeys(['name', 'description']);
});

it('shows message when no tools available', function (): void {
    Configure::write('Ignis.mcp.tools.exclude', ToolRegistry::getAvailableTools());
    ToolRegistry::clearCache();

    $this->exec('ignis list-tools');

    $this->assertExitSuccess();
    $this->assertOutputContains('No Ignis MCP tools available in this project.');
});

it('omits excluded tools from JSON output', function (): void {
    Configure::write('Ignis.mcp.tools.exclude', [DatabaseConnections::class]);
    ToolRegistry::clearCache();

    $this->exec('ignis list-tools --format json');

    $this->assertExitSuccess();

    $json = json_decode(implode("\n", $this->_out->messages()), true);
    $names = array_column(is_array($json) ? $json : [], 'name');

    expect($names)->not->toContain('DatabaseConnections');
});
