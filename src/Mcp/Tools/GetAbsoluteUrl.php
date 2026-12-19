<?php
declare(strict_types=1);

namespace Crustum\Ignis\Mcp\Tools;

use Cake\Routing\Router;
use Crustum\JsonSchema\Contracts\JsonSchema;
use Crustum\Mcp\Request;
use Crustum\Mcp\Response;
use Crustum\Mcp\Server\Tool;
use Crustum\Mcp\Server\Tools\Annotations\IsReadOnly;
use Override;

/**
 * Resolves relative paths or named routes to absolute URLs.
 */
#[IsReadOnly]
class GetAbsoluteUrl extends Tool
{
    /**
     * Tool description.
     *
     * @var string
     */
    #[Override]
    protected string $description = 'Get the absolute URL for a relative path or named route. Pass route parameters (for example for "orders.show") in "parameters". If no arguments are provided, returns the absolute URL for /.';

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
            'path' => $schema->string()
                ->description('Relative URL path to convert (for example /dashboard).'),
            'route' => $schema->string()
                ->description('Named CakePHP route to generate a URL for.'),
            'parameters' => $schema->object()
                ->description('Parameters for the named route (for example {"order": 42}). Extra values become query string parameters.'),
        ];
    }

    /**
     * Handle the tool request.
     *
     * @param \Crustum\Mcp\Request $request MCP request
     * @return \Crustum\Mcp\Response Absolute URL
     */
    public function handle(Request $request): Response
    {
        $path = $request->get('path');
        $route = $request->get('route');

        if (is_string($path) && $path !== '') {
            return Response::text(Router::url($path, true));
        }

        if (is_string($route) && $route !== '') {
            $parameters = $request->get('parameters');
            /** @var array<string, mixed> $parameters */
            $parameters = is_array($parameters) ? $parameters : [];

            return Response::text($this->buildNamedRouteUrl($route, $parameters));
        }

        return Response::text(Router::url('/', true));
    }

    /**
     * Build the absolute URL for a named route, appending parameters the
     * route template does not consume as a query string.
     *
     * @param string $route Named route
     * @param array<string, mixed> $parameters Route parameters
     * @return string Absolute URL
     */
    protected function buildNamedRouteUrl(string $route, array $parameters): string
    {
        $url = Router::url(array_merge(['_name' => $route], $parameters), true);

        $leftover = array_diff_key($parameters, array_flip($this->routePlaceholderNames($route)));
        if ($leftover !== []) {
            /** @var array<string, scalar|null> $leftover */
            $url .= '?' . http_build_query($leftover);
        }

        return $url;
    }

    /**
     * Placeholder names declared by the named route template.
     *
     * @param string $route Named route
     * @return array<int, string>
     */
    protected function routePlaceholderNames(string $route): array
    {
        foreach (Router::getRouteCollection()->routes() as $namedRoute) {
            $options = $namedRoute->options;
            if (($options['_name'] ?? null) !== $route) {
                continue;
            }

            preg_match_all('/\{([A-Za-z0-9_]+)/', $namedRoute->template, $matches);

            return $matches[1];
        }

        return [];
    }
}
