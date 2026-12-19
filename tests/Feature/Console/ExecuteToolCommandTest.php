<?php

declare(strict_types=1);

use Cake\Core\Configure;
use Crustum\Ignis\Mcp\ToolRegistry;
use Crustum\Ignis\Mcp\Tools\DatabaseConnections;
use Crustum\Ignis\Mcp\Tools\DatabaseQuery;
use Crustum\Ignis\Mcp\Tools\ReadLogEntries;
use Crustum\Ignis\Test\Fixtures\ThrowingTool;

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

it('exits with error when the tool class is not in the registry', function (): void {
    $this->exec('ignis execute-tool App\\Fake\\NonExistentTool ' . base64_encode('{}'));

    $this->assertExitError();
    $this->assertErrorContains('Tool not registered or not allowed');
});

it('exits with error when the tool is in the exclude config', function (): void {
    Configure::write('Ignis.mcp.tools.exclude', [DatabaseConnections::class]);
    ToolRegistry::clearCache();

    $this->exec('ignis execute-tool ' . DatabaseConnections::class . ' ' . base64_encode('{}'));

    $this->assertExitError();
    $this->assertErrorContains('Tool not registered or not allowed');
});

it('exits with error when decoded arguments contain invalid JSON', function (): void {
    $this->exec('ignis execute-tool ' . DatabaseConnections::class . ' ' . base64_encode('{not valid json'));

    $this->assertExitError();
    $this->assertErrorContains('Invalid arguments format');
});

it('outputs JSON with isError false on successful tool execution', function (): void {
    $this->exec('ignis execute-tool ' . DatabaseConnections::class . ' ' . base64_encode('{}'));

    $this->assertExitSuccess();

    $json = json_decode($this->_out->messages()[0] ?? '', true);

    expect($json)->toHaveKeys(['isError', 'content'])
        ->and($json['isError'])->toBeFalse();
});

it('outputs JSON with isError true when the tool returns an error response', function (): void {
    $this->exec('ignis execute-tool ' . DatabaseQuery::class . ' ' . base64_encode(json_encode([
        'query' => 'DELETE FROM users',
    ])));

    $json = json_decode($this->_out->messages()[0] ?? '', true);

    expect($json['isError'])->toBeTrue();
});

it('catches tool exceptions and outputs error JSON with failure exit code', function (): void {
    Configure::write('Ignis.mcp.tools.include', [ThrowingTool::class]);
    ToolRegistry::clearCache();
    $this->mockService(ThrowingTool::class, static fn (): ThrowingTool => new ThrowingTool());

    $this->exec('ignis execute-tool ' . ThrowingTool::class . ' ' . base64_encode('{}'));

    $this->assertExitError();
    $this->assertErrorContains('Intentional test exception');
});

it('resolves late-registered tools from the container on demand', function (): void {
    Configure::write('Ignis.mcp.tools.include', [ThrowingTool::class]);
    ToolRegistry::clearCache();

    $this->exec('ignis execute-tool ' . ThrowingTool::class . ' ' . base64_encode('{}'));

    $this->assertExitError();
    $this->assertErrorContains('Intentional test exception');
});

it('outputs error JSON when a tool exception message contains invalid UTF-8', function (): void {
    Configure::write('Ignis.mcp.tools.include', [ThrowingTool::class]);
    ToolRegistry::clearCache();
    $this->mockService(ThrowingTool::class, static fn (): ThrowingTool => new ThrowingTool());

    $this->exec('ignis execute-tool ' . ThrowingTool::class . ' ' . base64_encode(json_encode(['invalid_utf8' => true])));

    $this->assertExitError();
    $this->assertErrorContains('Intentional test exception \ufffd');
});

it('outputs valid JSON when tool content contains invalid UTF-8', function (): void {
    $logFile = configureFeatureLogChannel('error', 'invalid-utf8-test');
    file_put_contents($logFile, "2026-01-01 10:00:00 Error: bad binding \xE9\xFF here\n2026-01-01 10:01:00 Info: latest entry\n");

    $this->exec('ignis execute-tool ' . ReadLogEntries::class . ' ' . base64_encode(json_encode([
        'entries' => 2,
        'channel' => 'error',
    ])));

    $this->assertExitSuccess();

    $json = json_decode($this->_out->messages()[0] ?? '', true);

    expect($json['isError'])->toBeFalse()
        ->and($json['content'][0]['text'])->toContain('latest entry')
        ->and($json['content'][0]['text'])->toContain("\u{FFFD}");
});
