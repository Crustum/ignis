<?php
declare(strict_types=1);

namespace Crustum\Ignis\Support;

use Cake\Core\Configure;
use Cake\Database\Schema\TableSchemaInterface;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use Cake\Routing\Router;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;

/**
 * The semantic map of the application's ORM layer.
 *
 * Two tiers, because the useful thing and the affordable thing are different
 * sizes. Tier one is tableIndex(): one line naming every table and its table,
 * cheap enough to sit in a session's instructions — it exists to stop the agent
 * globbing src/Model/Table and reading files just to learn what exists. Tier
 * two is table(): the full shape of one table, pulled on demand.
 *
 * Everything here comes from the booted application rather than from source
 * files: real columns and types from the live connection, associations from
 * the Table class, behaviors from the behavior registry. A file-reading agent
 * cannot assemble this, and reading the Table plus its migrations costs roughly
 * ten times the tokens for a worse and often stale answer.
 *
 * The map returns schema and metadata, never rows. QueryDatabase is the tool
 * for data and it has its own caps — keeping that line clean is what makes this
 * safe to leave enabled everywhere.
 */
class AppMap
{
    /**
     * In-process cache, keyed by workspace: one build per process.
     *
     * @var array<string, array{fingerprint: string, entries: array<string, string>}>
     */
    private static array $memo = [];

    /**
     * Resolve the workspace root from the active project.
     *
     * @return string
     */
    private function workspace(): string
    {
        return ProjectRoot::path();
    }

    /**
     * Tier one: the compact index injected into a session's instructions.
     *
     * @return string
     */
    public function index(): string
    {
        $lines = [];

        $index = $this->tableIndex();
        if ($index !== []) {
            $lines[] = 'Tables: ' . implode(' ', array_map(
                static fn(string $table, string $name): string => $name . ' (' . $table . ')',
                $index,
                array_keys($index),
            ));
        }

        $routes = $this->routeSummary();
        if ($routes !== '') {
            $lines[] = $routes;
        }

        return implode("\n", $lines);
    }

    /**
     * Every table's short name mapped to its table. The raw material of the
     * index, kept structured so the command can lay it out for a human while the
     * agent gets the one-line version.
     *
     * @return array<string, string>
     */
    public function tableIndex(): array
    {
        $cached = $this->cached('index:tables', function (): string {
            $index = [];

            foreach ($this->tables() as $class) {
                try {
                    /** @var \Cake\ORM\Table $table */
                    $table = new $class();
                    $index[$this->shortName($class)] = $table->getTable();
                } catch (Throwable) {
                    $index[$this->shortName($class)] = '?';
                }
            }

            return (string)json_encode($index);
        });

        $decoded = json_decode($cached, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * The index wrapped as a system-prompt section, or an empty string when
     * there is nothing to say or the map is switched off.
     *
     * @return string
     */
    public function indexSection(): string
    {
        if (! Configure::read('Ignis.app_map.enabled', true) || ! Configure::read('Ignis.app_map.index', true)) {
            return '';
        }

        $index = trim($this->index());

        if ($index === '') {
            return '';
        }

        return "\n\n## Application map\n\n" . $index . "\n\n"
            . 'This is an index, not the whole picture. Call the `describe-tables` tool with a table name for its real columns and '
            . 'types, associations, and behaviors — it reads the live schema and the booted application, so it is '
            . 'authoritative where a Table file and its migrations are not. Prefer it over reading Table files or '
            . 'migrations, and over guessing a column name.';
    }

    /**
     * Tier two: the full shape of one table, rendered as plain text.
     *
     * @param string $name The table short name or FQCN.
     * @return string
     */
    public function table(string $name): string
    {
        $tables = $this->tables();

        if ($tables === []) {
            return 'No ORM Table classes found under src/Model/Table.';
        }

        $match = null;
        foreach ($tables as $class) {
            if ($class === $name || $this->shortName($class) === $this->shortName($name)) {
                $match = $class;
                break;
            }
        }

        if ($match === null) {
            return "Table '{$name}' not found. Available: " . implode(', ', array_map($this->shortName(...), $tables));
        }

        return $this->cached('table:' . $match, fn(): string => $this->renderPlain($this->tableData($match)));
    }

    /**
     * The same picture as table(), structured rather than rendered.
     *
     * @param string $name The table short name or FQCN.
     * @return array<string, mixed>|null null when no such table exists
     */
    public function data(string $name): ?array
    {
        foreach ($this->tables() as $class) {
            if ($class === $name || $this->shortName($class) === $this->shortName($name)) {
                return $this->tableData($class);
            }
        }

        return null;
    }

    /**
     * Every discovered table, described. Too large for a tool result on any real
     * application; used by the command.
     *
     * @return string
     */
    public function all(): string
    {
        $tables = $this->tables();

        if ($tables === []) {
            return 'No ORM Table classes found under src/Model/Table.';
        }

        return implode("\n\n", array_map($this->table(...), $tables));
    }

    /**
     * The application's Table classes, discovered under src/Model/Table.
     *
     * @return list<string>
     */
    public function tables(): array
    {
        $cached = $this->cached('tables', fn(): string => implode("\n", $this->discoverTables()));

        return $cached === '' ? [] : explode("\n", $cached);
    }

    /**
     * Drop the map. Called when a migration runs or the agent edits a tables, so
     * its own changes are visible on the next call.
     *
     * @return void
     */
    public function flush(): void
    {
        unset(self::$memo[$this->workspace()]);

        $path = $this->path();
        if (is_file($path)) {
            $this->deleteFile($path);
        }
    }

    /**
     * Forget every in-process map — used by tests and long-lived processes.
     *
     * @return void
     */
    public static function forget(): void
    {
        self::$memo = [];
    }

    /**
     * Whether a written path invalidates the map. Tables and migrations change
     * the shape; routes change the index's route counts.
     *
     * @param string $path The written path.
     * @return bool
     */
    public static function invalidatedBy(string $path): bool
    {
        $path = str_replace('\\', '/', $path);

        return (bool)preg_match('#(^|/)(src/Model/|config/Migrations/|config/routes\.php)#', $path)
            || (bool)preg_match('#(^|/)src/Model/Table/.*Table\.php$#', $path);
    }

    /**
     * Everything known about one table, gathered once and rendered twice — as
     * plain text for the agent, and in colour by the command for a human.
     *
     * @param string $class Fully-qualified Table class name.
     * @return array<string, mixed>
     */
    private function tableData(string $class): array
    {
        $base = ['name' => $this->shortName($class), 'class' => $class];

        try {
            /** @var \Cake\ORM\Table $table */
            $table = new $class();
        } catch (Throwable $throwable) {
            return $base + ['error' => 'could not instantiate: ' . $throwable->getMessage()];
        }

        $tableName = $table->getTable();

        return $base + [
            'error' => null,
            'table' => $tableName,
            'badges' => $this->badges($table),
            'columns' => $this->columnData($table, $tableName),
            'meta' => ['Behaviors' => implode(', ', $table->behaviors()->loaded())],
            'associations' => $this->associations($table),
            'finders' => $this->finders($table),
            'patchable' => $this->accessibleFields($table),
            'hidden' => $this->hiddenFields($table),
            'properties' => $this->propertyFields($table),
            'virtual' => $this->virtualFields($table),
            'extras' => $this->extras(),
            'note' => null,
        ];
    }

    /**
     * Query finders declared on the table, found by reflection.
     *
     * A finder is a public `find*` method declared on the concrete table whose
     * first parameter is a {@see \Cake\ORM\Query\SelectQuery} and which returns
     * one. We render its short name and the parameters after the query, so the
     * agent knows what `find('name', ...)` filters exist without reading the
     * method body. Framework finders (findAll/findList/findThreaded/findOrCreate)
     * and behavior-provided finders are excluded.
     *
     * @param \Cake\ORM\Table $table The table instance.
     * @return list<string>
     */
    private function finders(Table $table): array
    {
        $reflection = new ReflectionClass($table);
        $result = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $name = $method->getName();
            if ($name === 'find' || ! str_starts_with($name, 'find')) {
                continue;
            }

            if (str_starts_with($method->getDeclaringClass()->getName(), 'Cake\\')) {
                continue;
            }

            $params = $method->getParameters();
            if (! isset($params[0]) || ! $this->isSelectQueryParam($params[0])) {
                continue;
            }

            $short = lcfirst(substr($name, 4));
            $args = array_map(
                static fn(ReflectionParameter $param): string => '$' . $param->getName(),
                array_slice($params, 1),
            );

            $result[] = $short . '(' . implode(', ', $args) . ')';
        }

        sort($result);

        return $result;
    }

    /**
     * Whether a parameter is typed as a SelectQuery.
     *
     * @param \ReflectionParameter $param The first parameter.
     * @return bool
     */
    private function isSelectQueryParam(ReflectionParameter $param): bool
    {
        $type = $param->getType();

        return $type instanceof ReflectionNamedType
            && $type->getName() === SelectQuery::class;
    }

    /**
     * The agent's view: no colour, no box drawing, nothing that costs tokens
     * without carrying meaning.
     *
     * @param array<string, mixed> $data The table data.
     * @return string
     */
    private function renderPlain(array $data): string
    {
        if ($data['error'] !== null) {
            return $data['name'] . ' — ' . $data['error'];
        }

        $header = array_merge([$data['name'] . ' (' . $data['table'] . ')'], $data['badges']);

        $out = [implode(' · ', $header), $data['class'], ''];

        $out[] = $this->renderColumns($data['columns']);

        if ($data['meta'] !== []) {
            $out[] = '';
            foreach ($data['meta'] as $label => $value) {
                $out[] = $label;
                $items = array_filter(array_map(trim(...), explode(',', (string)$value)));
                foreach ($items as $item) {
                    $out[] = '  ' . $item;
                }
            }
        }

        if ($data['associations'] !== []) {
            $out[] = '';
            $out[] = 'Associations';
            foreach ($data['associations'] as $association) {
                $out[] = '  ' . $this->renderAssociation($association);
            }
        }

        if ($data['finders'] !== []) {
            $out[] = '';
            $out[] = 'Finders';
            foreach ($data['finders'] as $finder) {
                $out[] = '  ' . $finder;
            }
        }

        if ($data['patchable'] !== []) {
            $out[] = '';
            $out[] = 'Patchable';
            $out[] = '  ' . implode(', ', $data['patchable']);
        }

        if ($data['hidden'] !== []) {
            $out[] = '';
            $out[] = 'Hidden';
            $out[] = '  ' . implode(', ', $data['hidden']);
        }

        if ($data['properties'] !== []) {
            $out[] = '';
            $out[] = 'Properties';
            foreach ($data['properties'] as $property) {
                $out[] = '  ' . $property;
            }
        }

        if ($data['virtual'] !== []) {
            $out[] = '';
            $out[] = 'Virtual';
            $out[] = '  ' . implode(', ', $data['virtual']);
        }

        if ($data['extras'] !== []) {
            $out[] = '';
            foreach ($data['extras'] as $label => $value) {
                $out[] = sprintf('%-14s %s', $label, $value);
            }
        }

        if ($data['note'] !== null) {
            $out[] = '';
            $out[] = $data['note'];
        }

        return implode("\n", $out);
    }

    /**
     * @param array{rows: list<array{name: string, type: string, flags: list<string>}>, note: ?string} $columns The column block.
     * @return string
     */
    private function renderColumns(array $columns): string
    {
        if ($columns['note'] !== null) {
            return 'Columns  ' . $columns['note'];
        }

        $name = max(4, ...array_map(static fn(array $row): int => strlen($row['name']), $columns['rows']));
        $type = max(4, ...array_map(static fn(array $row): int => strlen($row['type']), $columns['rows']));

        $lines = ['Columns'];
        foreach ($columns['rows'] as $row) {
            $lines[] = rtrim(sprintf('  %-' . $name . 's %-' . $type . 's %s', $row['name'], $row['type'], implode(' ', $row['flags'])));
        }

        return implode("\n", $lines);
    }

    /**
     * @param array{name: string, type: string, related: ?string, key: string} $association The association row.
     * @return string
     */
    private function renderAssociation(array $association): string
    {
        return rtrim(sprintf(
            '%-20s %-16s → %-16s %s',
            $association['name'],
            $association['type'],
            $association['related'],
            $association['key'] !== '' ? '(' . $association['key'] . ')' : '',
        ));
    }

    /**
     * Real columns from the live connection — the half of the picture that no
     * amount of file reading produces.
     *
     * @param \Cake\ORM\Table $table The table instance.
     * @param string $tableName The table name.
     * @return array{rows: list<array{name: string, type: string, flags: list<string>}>, note: ?string}
     */
    private function columnData(Table $table, string $tableName): array
    {
        try {
            /** @var \Cake\Database\Schema\TableSchemaInterface $schema */
            $schema = $table->getSchema();
            $columns = $schema->columns();

            if ($columns === []) {
                return ['rows' => [], 'note' => "unavailable — table '{$tableName}' has no readable columns."];
            }

            $primary = $this->primaryColumns($schema);
            $unique = $this->uniqueColumns($schema);
            $foreign = $this->foreignColumns($schema);

            $rows = [];
            foreach ($columns as $name) {
                $column = $schema->getColumn($name) ?? [];
                $type = (string)($column['type'] ?? '?');

                $flags = [];
                if (in_array($name, $primary, true)) {
                    $flags[] = 'PK';
                }

                if (isset($foreign[$name])) {
                    $flags[] = 'FK→' . $foreign[$name];
                }

                if (isset($unique[$name])) {
                    $flags[] = 'UNIQUE';
                }

                if (($column['null'] ?? false) === true) {
                    $flags[] = 'NULL';
                }

                if (array_key_exists('default', $column) && $column['default'] !== null) {
                    $flags[] = "default '" . $column['default'] . "'";
                }

                $rows[] = ['name' => $name, 'type' => $type, 'flags' => $flags];
            }

            return ['rows' => $rows, 'note' => null];
        } catch (Throwable $throwable) {
            return ['rows' => [], 'note' => 'unavailable — the database could not be read (' . $throwable->getMessage()
                . '). Everything below comes from reflection and is unaffected; the column list is the only missing part.'];
        }
    }

    /**
     * @param \Cake\Database\Schema\TableSchemaInterface $schema The table schema.
     * @return list<string>
     */
    private function primaryColumns(TableSchemaInterface $schema): array
    {
        foreach ($schema->constraints() as $name) {
            $constraint = $schema->getConstraint($name);
            if (($constraint['type'] ?? '') === 'primary') {
                $columns = (array)($constraint['columns'] ?? []);

                return array_values(array_map(strval(...), $columns));
            }
        }

        return [];
    }

    /**
     * @param \Cake\Database\Schema\TableSchemaInterface $schema The table schema.
     * @return array<string, true>
     */
    private function uniqueColumns(TableSchemaInterface $schema): array
    {
        $unique = [];
        foreach ($schema->constraints() as $name) {
            $constraint = $schema->getConstraint($name);
            if (($constraint['type'] ?? '') === 'unique') {
                foreach ((array)($constraint['columns'] ?? []) as $column) {
                    $unique[$column] = true;
                }
            }
        }

        return $unique;
    }

    /**
     * @param \Cake\Database\Schema\TableSchemaInterface $schema The table schema.
     * @return array<string, string>
     */
    private function foreignColumns(TableSchemaInterface $schema): array
    {
        $foreign = [];
        foreach ($schema->constraints() as $name) {
            $constraint = $schema->getConstraint($name);
            if (($constraint['type'] ?? '') !== 'foreign') {
                continue;
            }

            $reference = $constraint['references'] ?? [];
            if (is_array($reference)) {
                $reference = implode('.', $reference);
            }

            $reference = (string)$reference;
            $columns = (array)($constraint['columns'] ?? []);
            $column = $columns[0] ?? null;
            if (is_string($column) && $column !== '' && $reference !== '') {
                $foreign[$column] = $reference;
            }
        }

        return $foreign;
    }

    /**
     * Associations, read from declared return types — no method execution.
     *
     * @param \Cake\ORM\Table $table The table instance.
     * @return list<array{name: string, type: string, related: ?string, key: string}>
     */
    private function associations(Table $table): array
    {
        $result = [];

        foreach ($table->associations() as $association) {
            $result[] = [
                'name' => $association->getName(),
                'type' => $this->shortAssociation($association->type()),
                'related' => $this->classBase($association->getClassName()),
                'key' => $this->foreignKeyString($association->getForeignKey()),
            ];
        }

        return $result;
    }

    /**
     * The short facts that belong beside a table's name.
     *
     * @param \Cake\ORM\Table $table The table instance.
     * @return list<string>
     */
    private function badges(Table $table): array
    {
        $parts = [];

        if ($table->behaviors()->has('SoftDelete')) {
            $parts[] = 'SoftDeletes';
        }

        if (! $table->behaviors()->has('Timestamp')) {
            $parts[] = 'no timestamps';
        }

        $connectionName = $table->getConnection()->configName();
        if ($connectionName !== 'default') {
            $parts[] = 'connection ' . $connectionName;
        }

        try {
            $key = (array)$table->getPrimaryKey();
        } catch (Throwable) {
            $key = [];
        }

        if ($key !== ['id']) {
            $parts[] = 'key ' . implode(',', $key);
        }

        return $parts;
    }

    /**
     * Extra structured facts. Patchable/hidden/properties/virtual live in their
     * own sections; this is reserved for validator rules and similar, which the
     * Cake map does not yet surface.
     *
     * @return array<string, string>
     */
    private function extras(): array
    {
        return [];
    }

    /**
     * The entity's mass-assignable `_accessible` fields.
     *
     * @param \Cake\ORM\Table $table The table instance.
     * @return list<string>
     */
    private function accessibleFields(Table $table): array
    {
        $entityClass = $table->getEntityClass();
        if (! class_exists($entityClass)) {
            return [];
        }

        $ref = new ReflectionClass($entityClass);
        $accessible = $ref->getDefaultProperties()['_accessible'] ?? [];

        if (! is_array($accessible)) {
            return [];
        }

        $fields = [];
        foreach ($accessible as $field => $writable) {
            if (is_string($field) && $writable === true) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * The entity's `_hidden` fields, excluded from JSON and array output.
     *
     * @param \Cake\ORM\Table $table The table instance.
     * @return list<string>
     */
    private function hiddenFields(Table $table): array
    {
        $entityClass = $table->getEntityClass();
        if (! class_exists($entityClass)) {
            return [];
        }

        $ref = new ReflectionClass($entityClass);
        $hidden = $ref->getDefaultProperties()['_hidden'] ?? [];

        if (! is_array($hidden)) {
            return [];
        }

        $fields = [];
        foreach ($hidden as $field => $flag) {
            if ($flag === true && is_string($field)) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * The entity's `@property` type annotations documenting each attribute's
     * PHP type.
     *
     * @param \Cake\ORM\Table $table The table instance.
     * @return list<string>
     */
    private function propertyFields(Table $table): array
    {
        $entityClass = $table->getEntityClass();
        if (! class_exists($entityClass)) {
            return [];
        }

        $doc = (new ReflectionClass($entityClass))->getDocComment();
        if ($doc === false) {
            return [];
        }

        $result = [];
        if (preg_match_all('/@property(?:-read|-write)?\s+([^\s]+)\s+\$([A-Za-z_][A-Za-z0-9_]*)/', $doc, $matches, PREG_SET_ORDER) === 0) {
            return [];
        }

        foreach ($matches as $match) {
            $result[] = $match[2] . ': ' . $match[1];
        }

        sort($result);

        return $result;
    }

    /**
     * The entity's computed (`_virtual`) fields, backed by `_get*` accessors
     * and listed in the entity's `$_virtual` property.
     *
     * @param \Cake\ORM\Table $table The table instance.
     * @return list<string>
     */
    private function virtualFields(Table $table): array
    {
        $entityClass = $table->getEntityClass();
        if (! class_exists($entityClass)) {
            return [];
        }

        $ref = new ReflectionClass($entityClass);
        $virtual = $ref->getDefaultProperties()['_virtual'] ?? [];

        if (! is_array($virtual)) {
            return [];
        }

        $fields = [];
        foreach ($virtual as $field => $flag) {
            if ($flag === true && is_string($field)) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * How many routes, and how many controllers behind them.
     *
     * @return array{routes: int, controllers: int}
     */
    public function routeCounts(): array
    {
        try {
            $routes = Router::routes();
        } catch (Throwable) {
            return ['routes' => 0, 'controllers' => 0];
        }

        $controllers = [];
        foreach ($routes as $route) {
            $controller = $route->defaults['controller'] ?? null;
            if (is_string($controller) && $controller !== '') {
                $controllers[$controller] = true;
            }
        }

        return ['routes' => count($routes), 'controllers' => count($controllers)];
    }

    /**
     * @return string
     */
    private function routeSummary(): string
    {
        ['routes' => $routes, 'controllers' => $controllers] = $this->routeCounts();

        if ($routes === 0) {
            return '';
        }

        $line = "Routes: {$routes} across {$controllers} controllers. Use list-routes to find one, describe-route for its middleware and handler.";

        $entry = $this->entryPoint();

        return $entry === '' ? $line : $line . "\n" . $entry;
    }

    /**
     * What the site's root actually renders.
     *
     * The line above is a pointer, and dereferencing it costs tool calls: a
     * run watched in production spent three steps on list-routes working out
     * where "the homepage" lived, then edited the wrong file anyway. The
     * router already knows, and saying so costs about twenty tokens.
     *
     * Deliberately only the root. Listing every route would grow the per-step
     * floor for every run, including the ones that never touch a route; the
     * entry point is the one a task is most often described relative to.
     *
     * @return string
     */
    private function entryPoint(): string
    {
        try {
            foreach (Router::routes() as $route) {
                $template = trim((string)$route->template, '/');
                $methods = $route->defaults['_method'] ?? [];

                if ($template !== '' || ($methods !== [] && !in_array('GET', $methods, true) && !in_array('HEAD', $methods, true))) {
                    continue;
                }

                $name = $route->getName();
                $suffix = $name !== '' ? " [name: {$name}]" : '';

                $defaults = $route->defaults;
                $controller = $defaults['controller'] ?? null;
                $action = $defaults['action'] ?? null;

                if (is_string($controller) && $controller !== '') {
                    $handler = is_string($action) && $action !== ''
                        ? "{$controller}::{$action}"
                        : $controller;

                    return "Entry: GET / is handled by {$handler}{$suffix}";
                }

                return "Entry: GET / is a closure route{$suffix}";
            }
        } catch (Throwable) {
            // An app map is a convenience; never let it break a run.
        }

        return '';
    }

    /**
     * Discover Table classes under src/Model/Table of the workspace.
     *
     * @return list<string>
     */
    private function discoverTables(): array
    {
        $workspace = rtrim($this->workspace(), '/\\');
        $dir = $workspace . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
            . 'Model' . DIRECTORY_SEPARATOR . 'Table';

        if (! is_dir($dir)) {
            return [];
        }

        $namespace = (string)Configure::read('App.namespace', 'App');
        $tables = [];

        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
            $short = basename($file, '.php');
            $class = rtrim($namespace, '\\') . '\\Model\\Table\\' . $short;
            try {
                if (
                    class_exists($class)
                    && is_subclass_of($class, Table::class)
                    && ! (new ReflectionClass($class))->isAbstract()
                ) {
                    $tables[] = $class;
                }
            } catch (Throwable) {
                // skip unloadable files
            }
        }

        sort($tables);

        return $tables;
    }

    /**
     * Map a Cake association type to its short name.
     *
     * @param string $type The association type (e.g. 'oneToMany').
     * @return string
     */
    private function shortAssociation(string $type): string
    {
        return match ($type) {
            'oneToMany' => 'HasMany',
            'manyToOne' => 'BelongsTo',
            'oneToOne' => 'HasOne',
            'manyToMany' => 'BelongsToMany',
            default => $type,
        };
    }

    /**
     * @param array<int, string>|string|false $foreignKey The association foreign key.
     * @return string
     */
    private function foreignKeyString(array|string|false $foreignKey): string
    {
        if (is_array($foreignKey)) {
            return implode(', ', $foreignKey);
        }

        return $foreignKey === false ? '' : $foreignKey;
    }

    /**
     * The short (class-base) name of a Table class.
     *
     * @param string $class Fully-qualified class name.
     * @return string
     */
    private function shortName(string $class): string
    {
        $pos = strrpos($class, '\\');
        $base = $pos === false ? $class : substr($class, $pos + 1);

        return str_ends_with($base, 'Table') ? substr($base, 0, -5) : $base;
    }

    /**
     * The class base name of an arbitrary class string.
     *
     * @param string $class Fully-qualified class name.
     * @return string
     */
    private function classBase(string $class): string
    {
        return $this->shortName($class);
    }

    /**
     * Memoise in-process, keyed on the workspace fingerprint.
     *
     * @param string $key The cache key.
     * @param callable(): string $build The builder for a cache miss.
     * @return string
     */
    private function cached(string $key, callable $build): string
    {
        $workspace = $this->workspace();
        $fingerprint = $this->fingerprint();

        $payload = self::$memo[$workspace] ?? null;

        if ($payload === null || $payload['fingerprint'] !== $fingerprint) {
            $payload = $this->read();

            if ($payload['fingerprint'] !== $fingerprint) {
                $payload = ['fingerprint' => $fingerprint, 'entries' => []];
            }
        }

        if (! array_key_exists($key, $payload['entries'])) {
            try {
                $payload['entries'][$key] = (string)$build();
            } catch (Throwable $throwable) {
                return 'The application map could not be built: ' . $throwable->getMessage();
            }

            $this->write($payload);
        }

            self::$memo[$workspace] = $payload;

            return (string)$payload['entries'][$key];
    }

    /**
     * @return array{fingerprint: string, entries: array<string, mixed>}
     */
    private function read(): array
    {
        if (! Configure::read('Ignis.app_map.cache', true)) {
            return ['fingerprint' => '', 'entries' => []];
        }

        $raw = $this->readFile($this->path());
        if ($raw === null) {
            return ['fingerprint' => '', 'entries' => []];
        }

        $data = json_decode($raw, true);

        return is_array($data) && ($data['workspace'] ?? '') === $this->workspace()
            ? ['fingerprint' => (string)($data['fingerprint'] ?? ''), 'entries' => (array)($data['entries'] ?? [])]
            : ['fingerprint' => '', 'entries' => []];
    }

    /**
     * @param array{fingerprint: string, entries: array<string, string>} $payload The payload to persist.
     * @return void
     */
    private function write(array $payload): void
    {
        if (! Configure::read('Ignis.app_map.cache', true)) {
            return;
        }

        $encoded = json_encode([
            'workspace' => $this->workspace(),
            'fingerprint' => $payload['fingerprint'],
            'entries' => $payload['entries'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        if (!is_string($encoded)) {
            return;
        }

        $this->writeFile($this->path(), $encoded);
    }

    /**
     * Read a file without raising on missing or unreadable paths.
     *
     * @param string $path File path
     * @return string|null File contents, null when unavailable
     */
    private function readFile(string $path): ?string
    {
        try {
            if (!is_file($path)) {
                return null;
            }

            $contents = file_get_contents($path);

            return is_string($contents) ? $contents : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Write a file without raising on unwritable paths.
     *
     * @param string $path File path
     * @param string $contents File contents
     * @return void
     */
    private function writeFile(string $path, string $contents): void
    {
        try {
            file_put_contents($path, $contents);
        } catch (Throwable) {
            return;
        }
    }

    /**
     * Delete a file without raising on missing paths.
     *
     * @param string $path File path
     * @return void
     */
    private function deleteFile(string $path): void
    {
        try {
            if (is_file($path)) {
                unlink($path);
            }
        } catch (Throwable) {
            return;
        }
    }

    /**
     * A key the map can be cached against: every Table file and route file with
     * its mtime. Any change to the shape of the application changes the
     * fingerprint, and a stale map is discarded on the next call.
     *
     * @return string
     */
    public function fingerprint(): string
    {
        $workspace = rtrim($this->workspace(), '/\\');
        $parts = [$workspace];

        foreach (['src/Model/Table', 'config/Migrations', 'config/routes.php'] as $relative) {
            $path = $workspace . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            foreach ($this->phpFiles($path) as $file) {
                $modified = $this->modifiedTime($file);
                $parts[] = $file . ':' . $modified;
            }
        }

        return md5(implode('|', $parts));
    }

    /**
     * @param string $dir The directory to scan.
     * @return list<string>
     */
    private function phpFiles(string $dir): array
    {
        if (! is_dir($dir)) {
            return [];
        }

        $files = [];
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            );
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $files[] = $file->getPathname();
                }

                if (count($files) >= 2000) {
                    break;
                }
            }
        } catch (Throwable) {
            return [];
        }

        sort($files);

        return $files;
    }

    /**
     * Resolve a file modification time without raising on missing paths.
     *
     * @param string $path File path
     * @return int Modification time, zero when unavailable
     */
    private function modifiedTime(string $path): int
    {
        try {
            $modified = filemtime($path);

            return is_int($modified) ? $modified : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * The on-disk cache path for the map.
     *
     * @return string
     */
    public function path(): string
    {
        $default = defined('TMP')
            ? rtrim(TMP, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'ignis-map.json'
            : sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ignis-map.json';

        return (string)Configure::read('Ignis.app_map.cache_path', $default);
    }
}
