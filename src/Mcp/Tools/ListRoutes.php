<?php
declare(strict_types=1);

namespace Crustum\Ignis\Mcp\Tools;

use Crustum\Ignis\Support\RouteMap;
use Crustum\JsonSchema\Contracts\JsonSchema;
use Crustum\Mcp\Request;
use Crustum\Mcp\Response;
use Crustum\Mcp\Server\Tool;
use Crustum\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

/**
 * Lists the registered application routes from the booted router.
 */
#[IsReadOnly]
class ListRoutes extends Tool
{
    /**
     * Tool description.
     *
     * @var string
     */
    #[Override]
    protected string $description = "List the application's registered routes (method, URI, name, handler). "
        . 'Use to understand routing before editing controllers or middleware. '
        . 'Pass `url` to resolve a specific path to its handler instead of listing.';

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
            'url' => $schema->string()
                ->description('Optional URL to resolve to its handler. Runs a route check '
                    . 'instead of listing. Use to find what handles a specific path like /admin.'),
            'filter' => $schema->string()
                ->description('Optional string to filter the route list by URI, name, or handler substring.'),
            'method' => $schema->string()
                ->description('Optional HTTP method to filter by (GET, POST, PUT, PATCH, DELETE).'),
        ];
    }

    /**
     * Handle the tool request.
     *
     * @param \Crustum\Mcp\Request $request MCP request
     * @return \Crustum\Mcp\Response Route list
     */
    public function handle(Request $request): Response
    {
        $routeMap = new RouteMap();
        $url = $request->get('url', '');

        if (is_string($url) && $url !== '') {
            $matches = $routeMap->describeData($url);

            if ($matches === []) {
                return Response::text('No route matched ' . $url . '.');
            }

            return Response::json($matches);
        }

        $rows = $routeMap->all();
        $filter = $request->get('filter', '');
        $method = $request->get('method', '');

        if (is_string($filter) && $filter !== '') {
            $needle = strtolower($filter);
            $rows = array_values(array_filter(
                $rows,
                static function (array $row) use ($needle): bool {
                    $haystack = strtolower(
                        $row['uri'] . "\n" . $row['name'] . "\n" . $row['handler'] . "\n"
                        . implode("\n", array_map(strval(...), (array)$row['resolved'])),
                    );

                    return str_contains($haystack, $needle);
                },
            ));
        }

        if (is_string($method) && $method !== '') {
            $wanted = strtoupper($method);
            $rows = array_values(array_filter(
                $rows,
                static fn(array $row): bool => in_array('ANY', (array)$row['methods'], true)
                    || in_array($wanted, array_map(strtoupper(...), (array)$row['methods']), true),
            ));
        }

        if ($rows === []) {
            return Response::text('No routes matched the filter.');
        }

        return Response::json($rows);
    }
}
