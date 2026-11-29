<?php
declare(strict_types=1);

namespace TestApp\Model\Table;

use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use TestApp\Model\Entity\MapArticle;

/**
 * Fixture table backing the AppMap feature tests.
 *
 * Exercises the semantic map against a real table: typed columns, a unique
 * index, a foreign key, a timestamp behaviour, and typed associations/finders.
 */
class MapArticleTable extends Table
{
    /**
     * @inheritDoc
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('map_articles');
        $this->setEntityClass(MapArticle::class);
        $this->setDisplayField('title');

        $this->addBehavior('Timestamp');

        $this->belongsTo('Author', [
            'className' => MapAuthorTable::class,
            'foreignKey' => 'map_author_id',
            'joinType' => 'INNER',
        ]);

        $this->hasMany('Revisions', [
            'className' => MapArticleTable::class,
            'foreignKey' => 'parent_id',
        ]);
    }

    /**
     * Only published articles.
     *
     * @param \Cake\ORM\Query\SelectQuery $query The query to find with.
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findPublished(SelectQuery $query): SelectQuery
    {
        return $query->where(['published_at IS NOT' => null]);
    }

    /**
     * Articles with a given status.
     *
     * @param \Cake\ORM\Query\SelectQuery $query The query to find with.
     * @param string $status The status to filter by.
     * @return \Cake\ORM\Query\SelectQuery
     */
    public function findForStatus(SelectQuery $query, string $status): SelectQuery
    {
        return $query->where(['status' => $status]);
    }
}
