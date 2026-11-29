<?php
declare(strict_types=1);

namespace TestApp\Model\Entity;

use Cake\ORM\Entity;

/**
 * Fixture entity backing the AppMap feature tests.
 */
class MapAuthor extends Entity
{
    /**
     * @var array<int, string>
     */
    protected array $_accessible = [
        'name' => true,
        'articles' => true,
    ];
}
