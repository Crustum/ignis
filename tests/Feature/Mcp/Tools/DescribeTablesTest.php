<?php

declare(strict_types=1);

use Cake\Core\Configure;
use Crustum\Ignis\Mcp\Tools\DescribeTables;
use Crustum\Ignis\Support\AppMap;
use Crustum\Ignis\Support\ProjectRoot;
use Crustum\Mcp\Request;
use TestApp\Model\Table\MapArticleTable;

beforeEach(function (): void {
    Configure::write('Ignis.app_map.cache', false);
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
});

test('it lists every table when called with no argument', function (): void {
    $response = (new DescribeTables())->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Tables:', MapArticleTable::class, 'Call again with a table name');
});

test('it describes a single table by its short name', function (): void {
    $response = (new DescribeTables())->handle(new Request(['table' => 'MapArticle']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('MapArticle (map_articles)', 'Columns', 'Associations', 'Finders');
});

test('it describes a single table by its fully-qualified class', function (): void {
    $response = (new DescribeTables())->handle(new Request(['table' => MapArticleTable::class]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('MapArticle (map_articles)');
});

test('it reports a helpful message when nothing is found', function (): void {
    ProjectRoot::set(sys_get_temp_dir());
    AppMap::forget();

    $response = (new DescribeTables())->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('No ORM Table classes found under src/Model/Table.');
});

test('it describes one Cake Table class from an external project root', function (): void {
    $dir = testAppTmpPath('appmap_' . uniqid());
    mkdir($dir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Model' . DIRECTORY_SEPARATOR . 'Table', 0777, true);
    mkdir($dir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Model' . DIRECTORY_SEPARATOR . 'Entity', 0777, true);

    file_put_contents(
        $dir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Model' . DIRECTORY_SEPARATOR . 'Table' . DIRECTORY_SEPARATOR . 'GadgetTable.php',
        '<?php declare(strict_types=1); namespace TestApp\Model\Table;'
        . ' use Cake\ORM\Table; class GadgetTable extends Table'
        . ' { public function initialize(array $config): void'
        . ' { $this->setTable(\'gadgets\');'
        . ' $this->setEntityClass(\TestApp\Model\Entity\Gadget::class);'
        . ' $this->hasMany(\'Parts\', [\'className\' => \TestApp\Model\Entity\Gadget::class]); } }',
    );
    file_put_contents(
        $dir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Model' . DIRECTORY_SEPARATOR . 'Entity' . DIRECTORY_SEPARATOR . 'Gadget.php',
        '<?php declare(strict_types=1); namespace TestApp\Model\Entity;'
        . ' use Cake\ORM\Entity; class Gadget extends Entity'
        . ' { protected array $_accessible = [\'name\' => true, \'price_cents\' => true]; }',
    );

    require_once $dir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Model' . DIRECTORY_SEPARATOR . 'Table' . DIRECTORY_SEPARATOR . 'GadgetTable.php';
    require_once $dir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Model' . DIRECTORY_SEPARATOR . 'Entity' . DIRECTORY_SEPARATOR . 'Gadget.php';

    ProjectRoot::set($dir);
    AppMap::forget();

    $response = (new DescribeTables())->handle(new Request([]));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('GadgetTable');

    $response = (new DescribeTables())->handle(new Request(['table' => 'Gadget']));

    expect($response)->isToolResult()
        ->toolHasNoError()
        ->toolTextContains('Gadget (gadgets)', 'Patchable', 'name, price_cents', 'Parts', 'HasMany', 'Columns  unavailable');
});
