<?php

declare(strict_types=1);

use Cake\Command\Command;
use Cake\Collection\Collection;
use Cake\Console\Arguments;
use Cake\Core\Configure;
use Crustum\Ignis\Install\AgentsDetector;
use Crustum\Ignis\Support\Config;
use JMac\Testing\Double;

beforeEach(function (): void {
    flushIgnisConfig();
    Configure::write('Ignis.enforce_tests', false);
});

afterEach(function (): void {
    flushIgnisConfig();
    Configure::delete('Ignis.enforce_tests');
});

it('does not throw when no agents are saved and none are auto-detected in non-interactive mode', function (): void {
    $config = new Config();

    $container = freshTestContainer();
    registerTestAgents($container);
    $detector = Double::for(AgentsDetector::class);
    $detector->allows('getAgents')->returns(new Collection([]));
    $detector->allows('discoverSystemInstalledAgents')->returns([]);
    $detector->allows('discoverProjectInstalledAgents')->returns([]);

    $command = makeTestInstallCommand($config, $detector);

    expect(runInstallCommandNonInteractive($command, ['guidelines' => true, 'no-interaction' => true]))
        ->toBe(Command::CODE_SUCCESS);
});

it('silently drops stale agents no longer in the available list in non-interactive mode', function (): void {
    $config = new Config();
    $config->setAgents(['gemini']);

    $command = makeTestInstallCommand($config);

    expect(runInstallCommandNonInteractive($command, ['guidelines' => true, 'no-interaction' => true]))
        ->toBe(Command::CODE_SUCCESS);
});

it('enables isolated mcp entries with the explicit isolated flag', function (): void {
    $command = makeTestInstallCommand(new Config());
    $method = new ReflectionMethod($command, 'selectMcpIsolation');
    $args = new Arguments([], ['isolated' => true, 'no-interaction' => true], ['isolated', 'no-interaction']);
    new ReflectionProperty($command, 'args')->setValue($command, $args);
    $command->setIo(silentConsoleIo());

    expect($method->invoke($command))->toBeTrue();
});

it('falls back to the saved isolated preference in non-interactive mode', function (): void {
    $config = new Config();
    $config->setMcpIsolated(true);

    $command = makeTestInstallCommand($config);
    $method = new ReflectionMethod($command, 'selectMcpIsolation');
    $args = new Arguments([], ['no-interaction' => true], ['no-interaction']);
    new ReflectionProperty($command, 'args')->setValue($command, $args);
    $command->setIo(silentConsoleIo());

    expect($method->invoke($command))->toBeTrue();

    $config->setMcpIsolated(false);

    expect($method->invoke($command))->toBeFalse();
});
