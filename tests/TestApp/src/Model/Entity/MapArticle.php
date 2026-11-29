<?php
declare(strict_types=1);

namespace TestApp\Model\Entity;

use Cake\ORM\Entity;

/**
 * Fixture entity backing the AppMap feature tests.
 *
 * @property int $id
 * @property string $title
 * @property string $status
 * @property string $slug
 * @property string|null $secret
 * @property \Cake\I18n\DateTime|null $publishedAt
 * @property string $excerpt
 */
class MapArticle extends Entity
{
    /**
     * Fields that can be mass assigned using newEntity() or patchEntity().
     *
     * @var array<int, string>
     */
    protected array $_accessible = [
        'map_author_id' => true,
        'parent_id' => true,
        'title' => true,
        'slug' => true,
        'status' => true,
        'meta' => true,
        'published_at' => true,
        'author' => true,
        'revisions' => true,
    ];

    /**
     * Fields that are excluded from JSON/array serialization.
     *
     * @var array<int, string>
     */
    protected array $_hidden = [
        'secret' => true,
    ];

    /**
     * Computed fields exposed in JSON/array serialization.
     *
     * @var array<int, string>
     */
    protected array $_virtual = [
        'excerpt' => true,
    ];

    /**
     * The article excerpt — a computed (virtual) attribute, the Cake analogue
     * of an appended field. Backed by the `_getExcerpt` accessor.
     *
     * @return string
     */
    protected function _getExcerpt(): string
    {
        return 'excerpt';
    }
}
