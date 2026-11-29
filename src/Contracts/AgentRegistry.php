<?php
declare(strict_types=1);

namespace Crustum\Ignis\Contracts;

/**
 * Registry of available agent installers.
 */
interface AgentRegistry
{
    /**
     * Return registered agent installers keyed by name.
     *
     * @return array<string, class-string<\Crustum\Ignis\Install\Agents\Agent>>
     */
    public function getAgents(): array;
}
