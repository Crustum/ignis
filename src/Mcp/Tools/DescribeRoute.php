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
 * Describes a single route as the framework resolved it.
 */
#[IsReadOnly]
class DescribeRoute extends Tool
{
    /**
     * Tool description.
     *
     * @var string
     */
    #[Override]
    protected string $description = 'Describe a single route as the framework resolved it: the URI template, the controller/action handler, '
        . 'the HTTP methods, the middleware stack, and any {model} binding placeholders. Accepts a route name, URI, or '
        . 'Controller@action fragment. Use this before editing a controller, middleware, or route.';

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
            'route' => $schema->string()
                ->description('Route name, URI, or Controller::action fragment — for example "articles:view", "/articles/{id}", or "Articles::view".')
                ->required(),
        ];
    }

    /**
     * Handle the tool request.
     *
     * @param \Crustum\Mcp\Request $request MCP request
     * @return \Crustum\Mcp\Response Route description
     */
    public function handle(Request $request): Response
    {
        $query = $request->get('route', '');

        if (!is_string($query) || trim($query) === '') {
            return Response::error('The "route" argument is required: a route name, URI, or Controller::action fragment.');
        }

        return Response::text(new RouteMap()->describe($query));
    }
}
