<?php
declare(strict_types=1);

namespace Crustum\Ignis\Mcp\Tools;

use Crustum\Ignis\Support\AppMap;
use Crustum\JsonSchema\Contracts\JsonSchema;
use Crustum\Mcp\Request;
use Crustum\Mcp\Response;
use Crustum\Mcp\Server\Tool;
use Crustum\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

/**
 * Describes the ORM table layer from the booted application.
 */
#[IsReadOnly]
class DescribeTables extends Tool
{
    /**
     * Tool description.
     *
     * @var string
     */
    #[Override]
    protected string $description = "Describe the application's ORM Table classes from the running app: real columns and types from the "
        . 'live database, patchable and hidden fields, property types, associations (type, related table, foreign key), finders, '
        . 'and behaviors. With no argument, lists every table and its database. With a '
        . 'table name, returns that table in full. Use this instead of reading a Table/Entity file and its '
        . 'migrations — it is cheaper and it is authoritative. Returns schema only, never rows.';

    /**
     * Define the tool input schema.
     *
     * @param \Crustum\JsonSchema\Contracts\JsonSchema $schema JSON schema builder
     * @return array<string, mixed>
     */
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'table' => $schema->string()
                ->description('Optional Table class (short name or FQCN) to describe in full. Omit to list every table.'),
        ];
    }

    /**
     * Handle the tool request.
     *
     * @param \Crustum\Mcp\Request $request MCP request
     * @return \Crustum\Mcp\Response Table map
     */
    public function handle(Request $request): Response
    {
        $map = new AppMap();
        $table = $request->get('table', '');

        if (is_string($table) && trim($table) !== '') {
            return Response::text($map->table(trim($table)));
        }

        $tables = $map->tables();

        if ($tables === []) {
            return Response::text('No ORM Table classes found under src/Model/Table.');
        }

        return Response::text(
            "Tables:\n"
            . implode("\n", array_map(static fn(string $class): string => '  ' . $class, $tables))
            . "\n\nCall again with a table name for its columns, patchable fields, associations, finders, and behaviors.",
        );
    }
}
