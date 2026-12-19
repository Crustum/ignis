<?php
declare(strict_types=1);

namespace TestApp\Model\Table;

use Cake\ORM\Table;
use TestApp\Model\Entity\MapAuthor;

/**
 * Fixture table backing the AppMap feature tests.
 */
class MapAuthorTable extends Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('map_authors');
        $this->setEntityClass(MapAuthor::class);
        $this->setDisplayField('name');

        $this->hasMany('Articles', [
            'className' => MapArticleTable::class,
            'foreignKey' => 'map_author_id',
        ]);
    }
}
