<?php

declare(strict_types=1);

use Cake\Core\Configure;
use Crustum\Ignis\Mcp\Tools\ReadLogEntries;
use Crustum\Mcp\Request;
use Cake\Log\Formatter\JsonFormatter;

beforeEach(function (): void {
    cleanFeatureLogDirectory();
});

it('defaults to the error log channel when channel is omitted or blank', function (): void {
    configureFeatureAppLogChannels();

    writeFeatureLog('debug', 'First log message');
    writeFeatureLog('error', 'Error occurred');

    $tool = new ReadLogEntries();

    foreach ([['entries' => 2], ['entries' => 2, 'channel' => '  ']] as $arguments) {
        $response = $tool->handle(new Request($arguments));

        expect($response)->isToolResult()
            ->toolHasNoError()
            ->toolTextContains('Error occurred')
            ->toolTextDoesNotContain('First log message');
    }
});

it('defaults to the first file channel when no error channel is configured', function (): void {
    $debugFile = configureFeatureLogChannel('debug', 'debug', options: [
        'levels' => ['notice', 'info', 'debug'],
    ]);
    file_put_contents($debugFile, "2026-01-01 10:00:00 Debug: Debug-only entry\n");

    $response = (new ReadLogEntries())->handle(new Request(['entries' => 1]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Debug-only entry');
});

it('reads the registered file when the error channel engine is not a file engine', function (): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'className' => 'CakeDC/CakePhpOtel.Otlp',
    ]);
    file_put_contents($logFile, "2026-01-01 10:00:00 Error: Mapped error entry\n2026-01-01 10:01:00 Info: Later entry\n");
    Configure::write('Ignis.log_channel_files', ['error' => $logFile]);

    try {
        $response = (new ReadLogEntries())->handle(new Request(['entries' => 2]));

        expect($response)->isToolResult()
            ->toolHasNoError()
            ->toolTextContains('Mapped error entry', 'Later entry');
    } finally {
        Configure::delete('Ignis.log_channel_files');
    }
});

it('defaults to the first file channel when the error channel is not a file channel', function (): void {
    configureFeatureLogChannel('error', 'error', options: ['className' => 'Syslog']);
    $debugFile = configureFeatureLogChannel('debug', 'debug');
    file_put_contents($debugFile, "2026-01-01 10:00:00 Debug: Debug channel entry\n");

    $response = (new ReadLogEntries())->handle(new Request(['entries' => 1]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Debug channel entry');
});

it('lists configured file channels when the requested channel is not a file channel', function (): void {
    configureFeatureLogChannel('error', 'error', options: ['className' => 'Syslog']);
    configureFeatureLogChannel('debug', 'debug');

    $response = (new ReadLogEntries())->handle(new Request(['entries' => 1, 'channel' => 'error']));

    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('Log channel `error` is not a file log channel')
        ->toolTextContains('Configured file log channels: debug');
});

it('returns entries written to the error log channel', function (): void {
    configureFeatureAppLogChannels();

    writeFeatureLog('debug', 'First log message');
    writeFeatureLog('error', 'Error occurred');
    writeFeatureLog('warning', 'Warning message');

    $tool = new ReadLogEntries();
    $response = $tool->handle(new Request([
        'channel' => 'error',
        'entries' => 2,
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Warning message', 'Error occurred')
        ->toolTextDoesNotContain('First log message');
});

it('returns entries written to the debug log channel', function (): void {
    configureFeatureAppLogChannels();

    writeFeatureLog('debug', 'Debug channel log message');

    $tool = new ReadLogEntries();
    $response = $tool->handle(new Request([
        'channel' => 'debug',
        'entries' => 1,
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Debug channel log message');
});

it('keeps timestamps inside log messages in the same entry', function (string $eol): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info'],
    ]);

    $lastEntry = '2024-01-15 10:01:00 Error: Import failed for record 2024-01-15 09:30:00: invalid date'
        . $eol . '#0 /app/Import.php(42): importRecord()';

    writeFeatureLogFile($logFile, '2024-01-15 10:00:00 Info: Import started' . $eol . $lastEntry);

    $response = (new ReadLogEntries())->handle(new Request([
        'channel' => 'error',
        'entries' => 1,
    ]));

    expect($response)->isToolResult()->toolHasNoError()
        ->and(toolResponseText($response))->toBe($lastEntry);
})->with(['LF' => ["\n"], 'CRLF' => ["\r\n"]]);

it('splits entries with custom timestamp formats', function (string $timestamp): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info'],
    ]);

    writeFeatureLogFile($logFile, "[{$timestamp}] local.INFO: Import started\n[{$timestamp}] local.ERROR: Import failed");

    $response = (new ReadLogEntries())->handle(new Request([
        'channel' => 'error',
        'entries' => 1,
    ]));

    expect($response)->isToolResult()->toolHasNoError()
        ->and(toolResponseText($response))->toBe("[{$timestamp}] local.ERROR: Import failed");
})->with([
    'microseconds' => ['2024-01-15 10:00:00.123456'],
    'ISO 8601' => ['2024-01-15T10:00:00.123456+00:00'],
    'UTC suffix' => ['2024-01-15T10:00:00Z'],
]);

it('returns entries written to a scoped queries log channel', function (): void {
    configureFeatureAppLogChannels();

    writeFeatureLog('debug', 'SELECT * FROM users', ['scope' => 'queriesLog']);

    $tool = new ReadLogEntries();
    $response = $tool->handle(new Request([
        'channel' => 'queries',
        'entries' => 1,
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('SELECT * FROM users');
});

it('returns error when entries argument is invalid', function (): void {
    configureFeatureAppLogChannels();

    $tool = new ReadLogEntries();

    $response = $tool->handle(new Request(['channel' => 'error', 'entries' => 0]));
    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('The "entries" argument must be greater than 0.');

    $response = $tool->handle(new Request(['channel' => 'error', 'entries' => -5]));
    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('The "entries" argument must be greater than 0.');
});

it('returns error when the configured log file does not exist yet', function (): void {
    configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error'],
    ]);

    $tool = new ReadLogEntries();
    $response = $tool->handle(new Request([
        'channel' => 'error',
        'entries' => 10,
    ]));

    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('Log file not found');
});

it('returns error when the log channel is not configured', function (): void {
    $tool = new ReadLogEntries();
    $response = $tool->handle(new Request([
        'channel' => 'missing',
        'entries' => 1,
    ]));

    expect($response)->isToolResult()
        ->toolHasError()
        ->toolTextContains('Log channel `missing` is not configured');
});

it('reads entries written with the JsonFormatter', function (): void {
    configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error', 'info'],
        'formatter' => [
            'className' => JsonFormatter::class,
        ],
    ]);

    writeFeatureLog('info', 'First message');
    writeFeatureLog('error', 'Second message');
    writeFeatureLog('info', 'Third message');

    $tool = new ReadLogEntries();
    $response = $tool->handle(new Request([
        'channel' => 'error',
        'entries' => 2,
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Second message', 'Third message')
        ->toolTextDoesNotContain('First message');
});

it('reads imported Monolog JSON-formatted log files', function (): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error'],
    ]);

    writeFeatureLogFile($logFile, implode("\n", [
        '{"message":"First message","context":{},"level":200,"level_name":"INFO","channel":"local","datetime":"2024-01-15T10:00:00+00:00"}',
        '{"message":"Second message","context":{},"level":400,"level_name":"ERROR","channel":"local","datetime":"2024-01-15T10:01:00+00:00"}',
        '{"message":"Third message","context":{},"level":200,"level_name":"INFO","channel":"local","datetime":"2024-01-15T10:02:00+00:00"}',
    ]));

    $tool = new ReadLogEntries();
    $response = $tool->handle(new Request([
        'channel' => 'error',
        'entries' => 2,
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Second message', 'Third message')
        ->toolTextDoesNotContain('First message');
});

it('reads imported Logstash-formatted log files', function (): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error'],
    ]);

    writeFeatureLogFile($logFile, implode("\n", [
        '{"@timestamp":"2024-01-15T10:00:00.000Z","@version":1,"host":"server","message":"Logstash info","type":"app","channel":"local","level":"INFO","monolog_level":200}',
        '{"@timestamp":"2024-01-15T10:01:00.000Z","@version":1,"host":"server","message":"Logstash error","type":"app","channel":"local","level":"ERROR","monolog_level":400}',
        '{"@timestamp":"2024-01-15T10:02:00.000Z","@version":1,"host":"server","message":"Logstash warning","type":"app","channel":"local","level":"WARNING","monolog_level":300}',
    ]));

    $tool = new ReadLogEntries();
    $response = $tool->handle(new Request([
        'channel' => 'error',
        'entries' => 2,
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Logstash error', 'Logstash warning')
        ->toolTextDoesNotContain('Logstash info');
});

it('reads imported Loggly-formatted log files', function (): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error'],
    ]);

    writeFeatureLogFile($logFile, implode("\n", [
        '{"message":"Loggly first","context":{},"level":200,"level_name":"INFO","channel":"local","timestamp":"2024-01-15T10:00:00.000000+00:00"}',
        '{"message":"Loggly second","context":{},"level":400,"level_name":"ERROR","channel":"local","timestamp":"2024-01-15T10:01:00.000000+00:00"}',
    ]));

    $tool = new ReadLogEntries();
    $response = $tool->handle(new Request([
        'channel' => 'error',
        'entries' => 1,
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Loggly second')
        ->toolTextDoesNotContain('Loggly first');
});

it('returns the correct count from imported Monolog JSON log files', function (): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error'],
    ]);

    $entries = [];

    for ($index = 1; $index <= 10; $index++) {
        $entries[] = '{"message":"Log entry ' . $index . '","context":{},"level":200,"level_name":"INFO","channel":"local","datetime":"2024-01-15T10:' . str_pad((string)$index, 2, '0', STR_PAD_LEFT) . ':00+00:00"}';
    }

    writeFeatureLogFile($logFile, implode("\n", $entries));

    $tool = new ReadLogEntries();
    $response = $tool->handle(new Request([
        'channel' => 'error',
        'entries' => 3,
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Log entry 8', 'Log entry 9', 'Log entry 10')
        ->toolTextDoesNotContain('Log entry 7');
});

it('returns a message when the log file exists but is empty', function (): void {
    $logFile = configureFeatureLogChannel('error', 'error', options: [
        'levels' => ['error'],
    ]);

    writeFeatureLogFile($logFile, '');

    $tool = new ReadLogEntries();
    $response = $tool->handle(new Request([
        'channel' => 'error',
        'entries' => 5,
    ]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Unable to retrieve log entries, or no entries yet.');
});
