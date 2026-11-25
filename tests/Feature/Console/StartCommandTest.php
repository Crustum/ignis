<?php

declare(strict_types=1);

use Cake\Command\Command;
use Cake\Console\CommandInterface;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleIoInterface;
use Cake\Console\ConsoleOutput;
use Crustum\Ignis\Command\StartCommand;
use Crustum\Mcp\Command\McpStartCommand;

it('invokes mcp start with cake-ignis as the server name', function (): void {
    $command = new class extends StartCommand {
        public ?string $executeCommandClass = null;

        public array $executeCommandArgs = [];

        public function executeCommand(
            CommandInterface|string $command,
            array $args = [],
            ?ConsoleIoInterface $io = null,
        ): int {
            $this->executeCommandClass = is_string($command) ? $command : $command::class;
            $this->executeCommandArgs = $args;

            return Command::CODE_SUCCESS;
        }
    };

    expect($command->run([], new ConsoleIo(new ConsoleOutput(), new ConsoleOutput())))->toBe(Command::CODE_SUCCESS)
        ->and($command->executeCommandClass)->toBe(McpStartCommand::class)
        ->and($command->executeCommandArgs)->toBe(['cake-ignis']);
});

it('returns the same exit code that mcp start returns', function (): void {
    $command = new class extends StartCommand {
        public function executeCommand(
            CommandInterface|string $command,
            array $args = [],
            ?ConsoleIoInterface $io = null,
        ): int {
            return Command::CODE_ERROR;
        }
    };

    expect($command->run([], new ConsoleIo(new ConsoleOutput(), new ConsoleOutput())))->toBe(Command::CODE_ERROR);
});
