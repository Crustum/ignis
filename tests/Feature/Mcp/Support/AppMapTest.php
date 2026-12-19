<?php

declare(strict_types=1);

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Routing\RouteCollection;
use Cake\Routing\Router;
use Crustum\Ignis\Support\AppMap;
use Crustum\Ignis\Support\ProjectRoot;
use TestApp\Model\Table\MapArticleTable;

beforeEach(function (): void {
    Configure::write('Ignis.app_map.cache', false);
    Configure::write('Ignis.app_map.index', true);
    AppMap::forget();

    ProjectRoot::set(testDirectory('TestApp'));
    configureFeatureSchemaConnection();
    createFeatureSchemaTable(
        'CREATE TABLE map_authors (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name VARCHAR(255) NOT NULL, created TIMESTAMP NULL, modified TIMESTAMP NULL)',
    );
    createFeatureSchemaTable(
        <<<'SQL'
        CREATE TABLE map_articles (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, map_author_id INTEGER NULL, parent_id INTEGER NULL, title VARCHAR(255) NOT NULL, slug VARCHAR(255) NOT NULL, status VARCHAR(32) NOT NULL DEFAULT 'draft', meta TEXT NULL, published_at TIMESTAMP NULL, deleted TIMESTAMP NULL, created TIMESTAMP NULL, modified TIMESTAMP NULL, CONSTRAINT slug_unique UNIQUE (slug), CONSTRAINT map_author_id_fk FOREIGN KEY (map_author_id) REFERENCES map_authors (id))
        SQL,
    );

    require_once testDirectory('TestApp/src/Model/Table/MapArticleTable.php');
    require_once testDirectory('TestApp/src/Model/Table/MapAuthorTable.php');
    require_once testDirectory('TestApp/src/Model/Entity/MapArticle.php');
    require_once testDirectory('TestApp/src/Model/Entity/MapAuthor.php');
});

afterEach(function (): void {
    AppMap::forget();
    Configure::delete('Ignis.app_map.cache');
    Configure::delete('Ignis.app_map.index');

    $path = (new AppMap())->path();

    if (is_file($path)) {
        unlink($path);
    }
});

test('it indexes every model with its table in one line', function (): void {
    $index = (new AppMap())->index();

    expect($index)
        ->toContain('MapArticle (map_articles)')
        ->toContain('MapAuthor (map_authors)');
});

test('it wraps the index as a prompt section, and drops it when switched off', function (): void {
    $map = new AppMap();

    expect($map->indexSection())
        ->toContain('## Application map')
        ->toContain('MapArticle (map_articles)');

    Configure::write('Ignis.app_map.index', false);
    AppMap::forget();

    expect((new AppMap())->indexSection())->toBe('');
});

test('it describes a model from the live schema and reflection together', function (): void {
    $out = (new AppMap())->table('MapArticle');

    expect($out)
        ->toContain('MapArticle (map_articles)')
        ->toContain(MapArticleTable::class)
        ->toContain('Columns')
        ->toContain('slug')
        ->toContain('UNIQUE')
        ->toContain('map_author_id')
        ->toContain('FK→map_authors.id')
        ->toContain("default 'draft'")
        ->toContain('Behaviors')
        ->toContain('Timestamp')
        ->toContain('Associations')
        ->toContain('Author')
        ->toContain('BelongsTo')
        ->toContain('MapAuthor')
        ->toContain('(map_author_id)')
        ->toContain('Revisions')
        ->toContain('HasMany')
        ->toContain('published()')
        ->toContain('forStatus($status)')
        ->toContain('Patchable')
        ->toContain('map_author_id')
        ->toContain('Hidden')
        ->toContain('secret')
        ->toContain('Properties')
        ->toContain('id: int')
        ->toContain('excerpt: string')
        ->toContain('Virtual')
        ->toContain('excerpt');
});

test('it renders plain agent-facing text without colour codes', function (): void {
    $plain = (new AppMap())->table('MapArticle');

    expect($plain)
        ->toContain('MapArticle (map_articles)')
        ->not->toContain('<info>')
        ->not->toContain('<comment>');
});

test('it describes every model at once', function (): void {
    expect((new AppMap())->all())
        ->toContain('MapArticle (map_articles)')
        ->toContain('MapAuthor (map_authors)');
});

test('it degrades explicitly when the table has not been migrated', function (): void {
    $connection = ConnectionManager::get('default');
    $driver = $connection->getDriver();
    $driver->beginTransaction();

    $connection->execute('DROP TABLE map_articles');

    $out = (new AppMap())->table('MapArticle');

    $driver->rollbackTransaction();

    expect($out)
        ->toContain('unavailable')
        ->toContain('BelongsTo');
});

test('it names the available models when asked for one that does not exist', function (): void {
    expect((new AppMap())->table('Nope'))
        ->toContain("Table 'Nope' not found")
        ->toContain('MapArticle');
});

test('it caches the map to disk and rebuilds it when a model changes', function (): void {
    Configure::write('Ignis.app_map.cache', true);
    AppMap::forget();

    $map = new AppMap();
    $map->index();

    expect(is_file($map->path()))->toBeTrue();

    $before = $map->fingerprint();

    $file = testDirectory('TestApp/src/Model/Table/MapArticleTable.php');
    touch($file, time() + 60);

    expect((new AppMap())->fingerprint())->not->toBe($before);
});

test('it flushes both halves of the cache', function (): void {
    Configure::write('Ignis.app_map.cache', true);
    AppMap::forget();

    $map = new AppMap();
    $map->index();
    $map->flush();

    expect(is_file($map->path()))->toBeFalse();
});

test('it knows which written paths invalidate it', function (): void {
    expect(AppMap::invalidatedBy('src/Model/Table/PostTable.php'))->toBeTrue()
        ->and(AppMap::invalidatedBy('config/Migrations/2024_01_01_create_posts.php'))->toBeTrue()
        ->and(AppMap::invalidatedBy('config/routes.php'))->toBeTrue()
        ->and(AppMap::invalidatedBy('src/Controller/PostController.php'))->toBeFalse()
        ->and(AppMap::invalidatedBy('tests/Feature/PostTest.php'))->toBeFalse();
});

test('it names what the site root renders', function (): void {
    Router::setRouteCollection(new RouteCollection());
    $builder = Router::createRouteBuilder('/');
    $builder->connect('/', ['controller' => 'Articles', 'action' => 'home'], ['_name' => 'home']);

    AppMap::forget();

    expect((new AppMap())->indexSection())
        ->toContain('Entry: GET /')
        ->toContain('Articles::home')
        ->toContain('[name:');
});

test('it says nothing about an entry point when there is no root route', function (): void {
    Router::setRouteCollection(new RouteCollection());
    $builder = Router::createRouteBuilder('/');
    $builder->connect('/somewhere-else', ['controller' => 'Pages', 'action' => 'view']);

    AppMap::forget();

    expect((new AppMap())->indexSection())->not->toContain('Entry: GET /');
});
