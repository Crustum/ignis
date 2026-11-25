<?php

declare(strict_types=1);

use Crustum\Ignis\Skills\Remote\RiskEnum;

it('returns correct weight', function (RiskEnum $risk, int $expectedWeight): void {
    expect($risk->weight())->toBe($expectedWeight);
})->with([
    [RiskEnum::Critical, 5],
    [RiskEnum::High, 4],
    [RiskEnum::Medium, 3],
    [RiskEnum::Low, 2],
    [RiskEnum::Safe, 1],
]);

it('returns correct label', function (RiskEnum $risk, string $expectedLabel): void {
    expect($risk->label())->toBe($expectedLabel);
})->with([
    [RiskEnum::Critical, 'Critical Risk'],
    [RiskEnum::High, 'High Risk'],
    [RiskEnum::Medium, 'Med Risk'],
    [RiskEnum::Low, 'Low Risk'],
    [RiskEnum::Safe, 'Safe'],
]);

it('returns correct color', function (RiskEnum $risk, string $expectedColor): void {
    expect($risk->color())->toBe($expectedColor);
})->with([
    [RiskEnum::Critical, 'red'],
    [RiskEnum::High, 'red'],
    [RiskEnum::Medium, 'yellow'],
    [RiskEnum::Low, 'green'],
    [RiskEnum::Safe, 'green'],
]);

it('can be created from valid string values', function (string $value, RiskEnum $expected): void {
    expect(RiskEnum::tryFrom($value))->toBe($expected);
})->with([
    ['critical', RiskEnum::Critical],
    ['high', RiskEnum::High],
    ['medium', RiskEnum::Medium],
    ['low', RiskEnum::Low],
    ['safe', RiskEnum::Safe],
]);

it('returns null for unknown string values', function (string $value): void {
    expect(RiskEnum::tryFrom($value))->toBeNull();
})->with([
    'unknown',
    'something-else',
    '',
]);
