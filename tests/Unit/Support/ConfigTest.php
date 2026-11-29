<?php

declare(strict_types=1);

use Crustum\Ignis\Support\Config;
use Crustum\Ignis\Support\ProjectRoot;
it('may store and retrieve guidelines status', function (): void {
    $config = new Config;

    expect($config->getGuidelines())->toBeFalse();

    $config->setGuidelines(true);

    expect($config->getGuidelines())->toBeTrue();

    $config->setGuidelines(false);

    expect($config->getGuidelines())->toBeFalse();
});

it('may store and retrieve agents', function (): void {
    $config = new Config;

    expect($config->getAgents())->toBeEmpty();

    $agents = [
        'agent_1',
        'agent_2',
    ];

    $config->setAgents($agents);

    expect($config->getAgents())->toEqual($agents);
});

it('may store and retrieve skills as an array', function (): void {
    $config = new Config;

    expect($config->getSkills())->toBeEmpty()
        ->and($config->hasSkills())->toBeFalse();

    $skills = [
        'skill-one',
        'skill-two',
    ];

    $config->setSkills($skills);

    expect($config->getSkills())->toEqual($skills)
        ->and($config->hasSkills())->toBeTrue();

    $config->setSkills([]);

    expect($config->getSkills())->toBeEmpty()
        ->and($config->hasSkills())->toBeFalse();
});

it('may store and retrieve mcp status', function (): void {
    $config = new Config;

    expect($config->getMcp())->toBeFalse();

    $config->setMcp(true);

    expect($config->getMcp())->toBeTrue();

    $config->setMcp(false);

    expect($config->getMcp())->toBeFalse();
});

it('may store and retrieve isolated mcp entries status', function (): void {
    $config = new Config;

    expect($config->getMcpIsolated())->toBeFalse();

    $config->setMcpIsolated(true);

    expect($config->getMcpIsolated())->toBeTrue();

    $config->setMcpIsolated(false);

    expect($config->getMcpIsolated())->toBeFalse();
});

it('may store and retrieve packages', function (): void {
    $config = new Config;

    expect($config->getPackages())->toBeEmpty();

    $packages = [
        'cakephp/authentication',
        'crustum/mcp',
    ];

    $config->setPackages($packages);

    expect($config->getPackages())->toEqual($packages);
});

it('rejects non-object configuration', function (string $contents): void {
    file_put_contents(ProjectRoot::path() . DS . 'ignis.json', $contents);

    $config = new Config();

    expect($config->isValid())->toBeFalse()
        ->and($config->getGuidelines())->toBeFalse()
        ->and($config->getPackages())->toBeEmpty();
})->with([
    'list' => ['["guidelines"]'],
    'scalar' => ['"guidelines"'],
    'number' => ['42'],
    'invalid JSON' => ['{guidelines: true}'],
]);

it('writes ignis.json with LF line endings on every platform', function (): void {
    $config = new Config;

    $config->setGuidelines(true);
    $config->setAgents(['agent_1', 'agent_2']);

    $contents = file_get_contents(ProjectRoot::path() . DS . 'ignis.json');

    expect($contents)->not->toContain("\r\n")
        ->and($contents)->toEndWith("}\n")
        ->and(json_decode($contents, true))->toBe([
            'agents' => ['agent_1', 'agent_2'],
            'guidelines' => true,
        ]);
});
