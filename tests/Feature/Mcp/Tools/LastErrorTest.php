<?php

declare(strict_types=1);

use Cake\Core\Configure;
use Crustum\Ignis\Mcp\Tools\LastError;
use Crustum\Mcp\Request;
use Cake\Log\Formatter\JsonFormatter;

beforeEach(function (): void {
    cleanFeatureLogDirectory();
});

it('returns the latest error written to the error log channel', function (): void {
    configureFeatureAppLogChannels();

    writeFeatureLog('debug', 'Debug message');
    writeFeatureLog('error', 'File-based error message');
    writeFeatureLog('info', 'Info message');

    $tool = new LastError();
    $response = $tool->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('error:', 'File-based error message')
        ->toolTextDoesNotContain('Debug message', 'Info message');
});

it('reads the registered file when the error channel engine is not a file engine', function (): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'className' => 'CakeDC/CakePhpOtel.Otlp',
    ]);

    writeFeatureLogFile($logFile, "2024-01-15 10:00:00 Info: Import started\n2024-01-15 10:01:00 Error: Mapped failure\n");
    Configure::write('Ignis.log_channel_files', ['error' => $logFile]);

    try {
        $response = (new LastError())->handle(new Request([]));

        expect($response)->isToolResult()->toolHasNoError()
            ->and(toolResponseText($response))->toContain('Mapped failure');
    } finally {
        Configure::delete('Ignis.log_channel_files');
    }
});

it('keeps timestamps and stack traces inside the last error', function (string $eol): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info'],
    ]);

    $errorEntry = '2024-01-15 10:01:00 Error: Import failed for record 2024-01-15 09:30:00: invalid date'
        . $eol . '#0 /app/Import.php(42): importRecord()';

    writeFeatureLogFile(
        $logFile,
        '2024-01-15 10:00:00 Info: Import started' . $eol . $errorEntry . $eol . '2024-01-15 10:02:00 Info: Import stopped',
    );

    $response = (new LastError())->handle(new Request([]));

    expect($response)->isToolResult()->toolHasNoError()
        ->and(toolResponseText($response))->toBe($errorEntry);
})->with(['LF' => ["\n"], 'CRLF' => ["\r\n"]]);

it('ignores error level text inside later non-error messages', function (string $entry): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info', 'debug'],
    ]);

    $errorEntry = '[2024-01-15 10:00:00] local.ERROR: Actual application failure';

    writeFeatureLogFile($logFile, $errorEntry . "\n" . $entry);

    $response = (new LastError())->handle(new Request([]));

    expect($response)->isToolResult()->toolHasNoError()
        ->and(toolResponseText($response))->toBe($errorEntry);
})->with([
    'info message' => ['[2024-01-15 10:01:00] local.INFO: Replayed production.ERROR: Historical failure'],
    'warning message' => ['[2024-01-15 10:01:00] local.WARNING: Replayed production.ERROR: Historical failure'],
    'context value' => ['[2024-01-15 10:01:00] local.DEBUG: Log imported {"original":"production.ERROR: Historical failure"}'],
]);

it('ignores error level text inside later CakePHP messages', function (): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info'],
    ]);

    $errorEntry = '2024-01-15 10:00:00 Error: Actual application failure';

    writeFeatureLogFile(
        $logFile,
        $errorEntry . "\n" . '2024-01-15 10:01:00 Info: Replayed production.ERROR: Historical failure',
    );

    $response = (new LastError())->handle(new Request([]));

    expect($response)->isToolResult()->toolHasNoError()
        ->and(toolResponseText($response))->toBe($errorEntry);
});

it('does not find an error when only message text contains an error level', function (): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info'],
    ]);

    writeFeatureLogFile($logFile, '[2024-01-15 10:00:00] local.INFO: Replayed production.ERROR: Historical failure');

    $response = (new LastError())->handle(new Request([]));

    expect($response)->isToolResult()->toolHasError()
        ->toolTextContains('Unable to find an ERROR entry');
});

it('recognizes error entries with custom channel names', function (string $channel): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info'],
    ]);

    $errorEntry = "[2024-01-15 10:00:00] {$channel}.ERROR: Actual application failure";

    writeFeatureLogFile($logFile, $errorEntry);

    $response = (new LastError())->handle(new Request([]));

    expect($response)->isToolResult()->toolHasNoError()
        ->and(toolResponseText($response))->toBe($errorEntry);
})->with(['dotted' => ['app.worker'], 'colon' => ['app:worker'], 'spaces' => ['App Worker']]);

it('finds entries logged above the error level', function (string $level): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info', 'critical', 'alert', 'emergency'],
    ]);

    $entry = "[2024-01-15 10:01:00] local.{$level}: Payment gateway unreachable";

    writeFeatureLogFile(
        $logFile,
        "[2024-01-15 10:00:00] local.ERROR: Older failure\n" . $entry . "\n[2024-01-15 10:02:00] local.INFO: Retrying",
    );

    $response = (new LastError())->handle(new Request([]));

    expect($response)->isToolResult()->toolHasNoError()
        ->and(toolResponseText($response))->toBe($entry);
})->with(['CRITICAL', 'ALERT', 'EMERGENCY']);

it('finds error entries with custom timestamp formats', function (string $timestamp): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info'],
    ]);

    $entry = "[{$timestamp}] local.ERROR: Payment gateway unreachable";

    writeFeatureLogFile($logFile, $entry . "\n[{$timestamp}] local.INFO: Retrying");

    $response = (new LastError())->handle(new Request([]));

    expect($response)->isToolResult()->toolHasNoError()
        ->and(toolResponseText($response))->toBe($entry);
})->with([
    'microseconds' => ['2024-01-15 10:00:00.123456'],
    'ISO 8601' => ['2024-01-15T10:00:00.123456+00:00'],
    'UTC suffix' => ['2024-01-15T10:00:00Z'],
]);

it('finds critical entries in Logstash-formatted logs', function (): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info'],
    ]);

    writeFeatureLogFile($logFile, implode("\n", [
        '{"@timestamp":"2024-01-15T10:00:00.000Z","message":"Logstash critical found","channel":"local","level":"CRITICAL","monolog_level":500}',
        '{"@timestamp":"2024-01-15T10:01:00.000Z","message":"Logstash info","channel":"local","level":"INFO","monolog_level":200}',
    ]));

    $response = (new LastError())->handle(new Request([]));

    expect($response)->isToolResult()->toolHasNoError()
        ->toolTextContains('Logstash critical found')
        ->toolTextDoesNotContain('Logstash info');
});

it('returns an error when the configured log file does not exist yet', function (): void {
    configureFeatureLogChannel('error', 'missing', options: [
        'levels' => ['error'],
    ]);

    $tool = new LastError();
    $response = $tool->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('Log file not found');
});

it('returns an error when the error log has no error entries', function (): void {
    configureFeatureAppLogChannels();

    writeFeatureLog('debug', 'Debug message');
    writeFeatureLog('info', 'Info message');
    writeFeatureLog('warning', 'Warning message');

    $tool = new LastError();
    $response = $tool->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('Unable to find an ERROR entry');
});

it('reads from a named log channel configured with Log::setConfig', function (): void {
    configureFeatureLogChannel('payments', 'payments', options: [
        'scopes' => ['payment'],
    ]);

    writeFeatureLog('error', 'Payment channel error', ['scope' => 'payment']);

    $tool = new LastError();
    $response = $tool->handle(new Request(['channel' => 'payments']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Payment channel error');
});

it('returns an error when the log channel is not configured', function (): void {
    $tool = new LastError();
    $response = $tool->handle(new Request(['channel' => 'missing']));

    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('Log channel `missing` is not configured');
});

it('finds errors written with the JsonFormatter', function (): void {
    configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info'],
        'formatter' => [
            'className' => JsonFormatter::class,
        ],
    ]);

    writeFeatureLog('info', 'Info message');
    writeFeatureLog('error', 'JSON error message');

    $tool = new LastError();
    $response = $tool->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('JSON error message')
        ->toolTextDoesNotContain('Info message');
});

it('returns an error when no error entry exists in JsonFormatter logs', function (): void {
    configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info', 'debug'],
        'formatter' => [
            'className' => JsonFormatter::class,
        ],
    ]);

    writeFeatureLog('info', 'Info message');
    writeFeatureLog('debug', 'Debug message');

    $tool = new LastError();
    $response = $tool->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('Unable to find an ERROR entry');
});

it('finds errors in imported Logstash-formatted log files', function (): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error'],
    ]);

    writeFeatureLogFile($logFile, implode("\n", [
        '{"@timestamp":"2024-01-15T10:00:00.000Z","@version":1,"host":"server","message":"Logstash info","type":"app","channel":"local","level":"INFO","monolog_level":200}',
        '{"@timestamp":"2024-01-15T10:01:00.000Z","@version":1,"host":"server","message":"Logstash error found","type":"app","channel":"local","level":"ERROR","monolog_level":400}',
        '{"@timestamp":"2024-01-15T10:02:00.000Z","@version":1,"host":"server","message":"Logstash warning","type":"app","channel":"local","level":"WARNING","monolog_level":300}',
    ]));

    $tool = new LastError();
    $response = $tool->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Logstash error found')
        ->toolTextDoesNotContain('Logstash info', 'Logstash warning');
});

it('does not return info or warning entries when an error exists', function (): void {
    configureFeatureAppLogChannels();

    writeFeatureLog('info', 'This is an info message');
    writeFeatureLog('warning', 'This is a warning message');
    writeFeatureLog('error', 'This is the actual error');

    $tool = new LastError();
    $response = $tool->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('This is the actual error')
        ->toolTextDoesNotContain('This is an info message', 'This is a warning message');
});
