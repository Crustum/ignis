<?php
declare(strict_types=1);

namespace Crustum\Ignis\Support;

/**
 * Renders RouteMap structured descriptions into a presentation format.
 *
 * Rendering lives outside RouteMap so the same resolved route data can feed the
 * console (text, optionally colourised), an agent's JSON response, or any other
 * view without the resolver knowing about formatting. The source of truth is the
 * array produced by `RouteMap::describeData()`.
 */
class RouteMapFormatter
{
    /**
     * Render the matched route descriptions as plain text.
     *
     * @param list<array<string, mixed>> $routes The structured route data.
     * @return string
     */
    public function text(array $routes): string
    {
        return implode("\n\n", array_map($this->textRoute(...), $routes));
    }

    /**
     * Render the matched route descriptions as JSON.
     *
     * @param list<array<string, mixed>> $routes The structured route data.
     * @return string
     */
    public function json(array $routes): string
    {
        return (string)json_encode($routes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Render a single route as plain text.
     *
     * @param array<string, mixed> $route The structured route data.
     * @return string
     */
    private function textRoute(array $route): string
    {
        $out = [];
        $out[] = 'Method    ' . implode('|', (array)$route['methods']);
        $out[] = 'URI       ' . $route['uri'];
        $out[] = 'Name      ' . $route['name'];

        $handler = (string)$route['handler'];
        if ($handler !== '') {
            $out[] = 'Handler   ' . $handler;
        }

        $routeMiddleware = (array)$route['routeMiddleware'];
        if ($routeMiddleware === []) {
            $out[] = 'Middleware    (none)';
        } else {
            $out[] = 'Middleware';
            foreach ($routeMiddleware as $mw) {
                $out[] = '    ' . $mw;
            }
        }

        $appMiddleware = (array)$route['appMiddleware'];
        if ($appMiddleware !== []) {
            $out[] = 'App middleware';
            foreach ($appMiddleware as $mw) {
                $out[] = '    ' . $mw;
            }
        }

        $bindings = (array)$route['bindings'];
        if ($bindings !== []) {
            $out[] = 'Bindings     ' . implode('  ', $bindings);
        }

        $resolved = (array)$route['resolved'];
        if ($resolved !== []) {
            $out[] = 'Resolved';
            foreach ($resolved as $key => $value) {
                $out[] = '    ' . str_pad((string)$key, 12) . $value;
            }
        }

        $pass = (array)$route['pass'];
        if ($pass !== []) {
            $out[] = 'Pass         ' . implode('  ', $pass);
        }

        return implode("\n", $out);
    }
}
