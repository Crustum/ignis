<?php
declare(strict_types=1);

namespace Crustum\Ignis\Support;

/**
 * Skill name validation shared by install writers and remote providers.
 */
class SkillName
{
    /**
     * Validate a skill name against path traversal and reserved names.
     *
     * @param string $name Skill name
     * @return bool
     */
    public static function isValid(string $name): bool
    {
        if (str_contains($name, '..') || str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, "\0")) {
            return false;
        }

        return trim($name, ". \t\n\r\0\x0B") !== '';
    }
}
