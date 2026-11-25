<?php

declare(strict_types=1);

use Crustum\Ignis\Skills\Remote\AuditResult;
use Crustum\Ignis\Skills\Remote\RiskEnum;

it('stores optional alerts and analyzedAt', function (): void {
    $result = new AuditResult(
        partner: 'socket',
        risk: RiskEnum::Low,
        alerts: 5,
        analyzedAt: '2025-01-01T00:00:00Z',
    );

    expect($result->alerts)->toBe(5)
        ->and($result->analyzedAt)->toBe('2025-01-01T00:00:00Z');
});

it('defaults optional fields to null', function (): void {
    $result = new AuditResult(partner: 'ath', risk: RiskEnum::Safe);

    expect($result->alerts)->toBeNull()
        ->and($result->analyzedAt)->toBeNull();
});
