<?php
declare(strict_types=1);

namespace Crustum\Ignis\Support;

use Cake\Core\Configure;
use Cake\Event\Event;
use Cake\Event\EventManager;
use Cake\Http\BaseApplication;
use Cake\Http\MiddlewareQueue;
use Cake\Routing\Route\Route;
use Cake\Routing\Router;
use Cake\Utility\Inflector;
use Throwable;

/**
 * The resolved shape of a route: the middleware that actually runs and the
 * handler it dispatches to.
 *
 * `bin/cake routes` lists a URI and a handler name. What decides whether a
 * request succeeds is the expanded middleware stack, which an agent otherwise
 * reconstructs by reading a kernel and still gets wrong. This reads the booted
 * router directly — the same data the framework command renders — so the facts
 * are exact and there is no command output to parse.
 *
 * Cake has no FormRequest or route-model binding by default, so validation and
 * bindings are reported only when the route template carries `{model}` style
 * placeholders; the controller/action and middleware are always reported.
 *
 * Resolution is two-pass and Cake-native:
 *  1. A URI query (`/articles/5`, `/blog/foo/bar`) is matched by parsing each
 *     route's compiled pattern forward, exactly as the dispatcher does — so a
 *     request that lands on a `{controller}/{action}` fallback still resolves to
 *     its concrete controller and action.
 *  2. A name or action fragment is matched against a normalized haystack that
 *     includes `options['_name']` (what `bin/cake routes` prints), the route
 *     name, the template, and the plugin/prefix-aware handler, with separators
 *     (`/`, `.`, `:`, `::`) treated as equivalent.
 */
class RouteMap
{
    /**
     * Memoized application middleware list, built once per process.
     *
     * The booted `Application` is not globally reachable, so reading the global
     * middleware stack requires constructing one. That is costly, so the result
     * is cached for the lifetime of the process.
     *
     * @var list<string>|null
     */
    private static ?array $appMiddlewareCache = null;

    /**
     * The renderer used for the text view produced by `describe()`.
     *
     * @var \Crustum\Ignis\Support\RouteMapFormatter
     */
    private RouteMapFormatter $formatter;

    /**
     * @param \Crustum\Ignis\Support\RouteMapFormatter|null $formatter The text/JSON renderer.
     */
    public function __construct(?RouteMapFormatter $formatter = null)
    {
        $this->formatter = $formatter ?? new RouteMapFormatter();
    }

    /**
     * Forget the memoized middleware list, used by tests and long-lived processes.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::$appMiddlewareCache = null;
    }

    /**
     * Describe every registered route as structured data, in registration order.
     *
     * @return list<array<string, mixed>> The structured route descriptions
     */
    public function all(): array
    {
        $matches = [];

        foreach ($this->routes() as $route) {
            $matches[] = ['route' => $route, 'params' => [], 'via' => ''];
        }

        return array_map($this->toData(...), $matches);
    }

    /**
     * Describe the routes matching a URI, name, or action fragment.
     *
     * @param string $query A route URI, name, or `Controller@action` fragment.
     * @return string The rendered route description.
     */
    public function describe(string $query): string
    {
        $query = trim($query);

        if ($query === '') {
            return 'Pass a route URI, name, or action fragment (for example "articles:view", "/articles/{id}", or "Articles::view").';
        }

        $matches = $this->resolve($query);

        if ($matches === []) {
            return "No route matches '{$query}'. Use ListRoutes to see what is registered.";
        }

        if (count($matches) > 1) {
            $exact = array_values(array_filter(
                $matches,
                static fn(array $match): bool => self::isExact($match['route'], $query),
            ));

            if (count($exact) === 1) {
                $matches = $exact;
            }
        }

        if (count($matches) > 6) {
            $preview = implode("\n", array_map(
                fn(array $match): string => '  ' . $this->formatter->text([$this->toData($match)]),
                array_slice($matches, 0, 6),
            ));

            return "'{$query}' matches " . count($matches) . " routes. Narrow it down — the first few are:\n" . $preview;
        }

        return $this->formatter->text(array_map($this->toData(...), $matches));
    }

    /**
     * Resolve a query to its matched routes as structured data.
     *
     * Unlike `describe()` (which returns a formatted string for humans/agents in
     * text form), this returns the resolved facts as arrays so a caller can render
     * them as JSON, build a typed response, or inspect them programmatically.
     *
     * @param string $query A route URI, name, or `Controller@action` fragment.
     * @return list<array<string, mixed>> The structured route descriptions.
     */
    public function describeData(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $matches = $this->resolve($query);

        if ($matches === []) {
            return [];
        }

        if (count($matches) > 1) {
            $exact = array_values(array_filter(
                $matches,
                static fn(array $match): bool => self::isExact($match['route'], $query),
            ));

            if (count($exact) === 1) {
                $matches = $exact;
            }
        }

        return array_map($this->toData(...), $matches);
    }

    /**
     * Build the structured description for one matched route.
     *
     * This is the source of truth consumed by the renderer (`RouteMapFormatter`);
     * keeping it separate from formatting lets the same data feed text, JSON, or a
     * typed agent response.
     *
     * @param array{route: \Cake\Routing\Route\Route, params: array<string, mixed>, via: string} $match The matched route.
     * @return array<string, mixed>
     */
    private function toData(array $match): array
    {
        $route = $match['route'];
        $params = $match['params'];

        return [
            'methods' => $this->methods($route),
            'uri' => '/' . ltrim($route->template, '/'),
            'name' => $route->getName() !== '' ? $route->getName() : $this->handler($route, $params),
            'handler' => $this->handler($route, $params),
            'routeMiddleware' => $route->getMiddleware(),
            'appMiddleware' => $this->appMiddleware(),
            'bindings' => $this->bindings($route),
            'resolved' => $this->resolvedParams($route, $params),
            'pass' => $params['pass'] ?? [],
        ];
    }

    /**
     * Resolve a query to the routes that match it, with the parsed request
     * parameters for any URL-based match.
     *
     * URI queries are parsed forward against each route's compiled pattern
     * (this is what makes `{controller}/{action}` fallbacks resolve to a real
     * controller/action). Name and action fragments are matched against a
     * normalized haystack. A URI-shaped query that is really a template fragment
     * (e.g. `/articles/{id}`) falls back to the text match when no URL parses.
     *
     * @param string $query The normalized search term.
     * @return list<array{route: \Cake\Routing\Route\Route, params: array<string, mixed>, via: string}>
     */
    private function resolve(string $query): array
    {
        if ($this->looksLikeUrl($query)) {
            $urlMatches = $this->resolveUrl($query);
            if ($urlMatches !== []) {
                return $urlMatches;
            }
        }

        $textMatches = $this->matchText($query);

        if ($textMatches === [] && $this->isPathLike($query)) {
            return $this->resolveUrl($query);
        }

        return array_map(
            static fn(Route $route): array => ['route' => $route, 'params' => [], 'via' => ''],
            $textMatches,
        );
    }

    /**
     * Match a URI against every route's compiled pattern, exactly as the
     * dispatcher would, returning the route plus the parsed parameters.
     *
     * @param string $url The URI path.
     * @return list<array{route: \Cake\Routing\Route\Route, params: array<string, mixed>, via: string}>
     */
    private function resolveUrl(string $url): array
    {
        $path = '/' . ltrim($url, '/');
        $methods = ['GET', 'POST', 'PUT', 'DELETE', 'PATCH', 'OPTIONS', 'HEAD'];

        foreach ($this->routes() as $route) {
            foreach ($methods as $method) {
                $params = $route->parse($path, $method);
                if ($params !== null) {
                    return [['route' => $route, 'params' => $params, 'via' => $method]];
                }
            }
        }

        return [];
    }

    /**
     * Find every registered route whose URI, name, handler, or plugin/prefix
     * contains the normalized query.
     *
     * @param string $query The normalized search term.
     * @return list<\Cake\Routing\Route\Route>
     */
    private function matchText(string $query): array
    {
        $needle = $this->normalize($query);
        $matches = [];

        foreach ($this->routes() as $route) {
            $haystack = $this->normalize(implode(' ', [
                $route->template,
                $route->getName(),
                $route->options['_name'] ?? '',
                $this->handler($route, []),
                $this->actionName($route),
            ]));

            if (str_contains($haystack, $needle)) {
                $matches[] = $route;
            }
        }

        return $matches;
    }

    /**
     * Whether the query is shaped like a concrete URL rather than a name.
     *
     * @param string $query The query to test.
     * @return bool
     */
    private function looksLikeUrl(string $query): bool
    {
        if (str_contains($query, '{') || str_contains($query, '}')) {
            return false;
        }

        return str_starts_with($query, '/')
            || str_starts_with($query, 'http')
            || str_contains($query, '://');
    }

    /**
     * Whether the query looks like a path despite no leading slash, so a failed
     * text match can be retried as a URL.
     *
     * @param string $query The query to test.
     * @return bool
     */
    private function isPathLike(string $query): bool
    {
        return str_contains($query, '/') && !str_contains($query, '::');
    }

    /**
     * Normalize a string for forgiving comparison: lowercase, collapse routing
     * separators (`/`, `.`, `:`, `::`) to spaces, and drop the `Controller`
     * suffix so `Webhooks::gitlab`, `webhooks:gitlab`, and `WebhooksController::gitlab`
     * all collapse to the same token.
     *
     * @param string $value The value to normalize.
     * @return string
     */
    private function normalize(string $value): string
    {
        $value = strtolower($value);
        $value = (string)preg_replace('#[\\\\/:.,]+#', ' ', $value);
        $value = (string)preg_replace('#\bcontroller\b#', '', $value);

        return trim($value);
    }

    /**
     * The request parameters a route resolves to, as a key/value table.
     *
     * Mirrors `bin/cake routes check`, surfacing the plugin, prefix, controller,
     * action, route name, and HTTP method the route dispatches with. Dashed URL
     * segments (a normal Cake routing convention) are normalised to the camelised
     * controller class name.
     *
     * @param \Cake\Routing\Route\Route $route The route.
     * @param array<string, mixed> $params Parsed request params, when the match was by URL.
     * @return array<string, string>
     */
    private function resolvedParams(Route $route, array $params): array
    {
        $data = [];

        $plugin = $params['plugin'] ?? $route->defaults['plugin'] ?? null;
        if (is_string($plugin) && $plugin !== '') {
            $data['plugin'] = $plugin;
        }

        $prefix = $params['prefix'] ?? $route->defaults['prefix'] ?? null;
        if (is_string($prefix) && $prefix !== '') {
            $data['prefix'] = $prefix;
        }

        $controller = $params['controller'] ?? $route->defaults['controller'] ?? '';
        if ($controller !== '' && $controller !== '_controller') {
            $data['controller'] = Inflector::camelize(str_replace('-', '_', (string)$controller));
        }

        $action = $params['action'] ?? $route->defaults['action'] ?? '';
        if ($action !== '') {
            $data['action'] = $action;
        }

        $name = $route->options['_name'] ?? $params['_name'] ?? '';
        if (is_string($name) && $name !== '') {
            $data['_name'] = $name;
        }

        $method = $params['_method']
            ?? $route->defaults['_method']
            ?? $route->options['_method']
            ?? null;
        if (is_array($method)) {
            $data['_method'] = implode(',', array_diff($method, ['HEAD']));
        } elseif (is_string($method) && $method !== '') {
            $data['_method'] = strtoupper($method);
        }

        $pass = $params['pass'] ?? [];
        $data['pass'] = $pass === [] ? '(none)' : implode(', ', $pass);

        return $data;
    }

    /**
     * The route's HTTP methods, or an empty marker when none are constrained.
     *
     * @param \Cake\Routing\Route\Route $route The route.
     * @return list<string>
     */
    private function methods(Route $route): array
    {
        $method = $route->defaults['_method'] ?? $route->options['_method'] ?? null;

        if (is_array($method)) {
            return array_values(array_diff($method, ['HEAD']));
        }

        if (is_string($method) && $method !== '') {
            return array_values(array_diff(explode(',', $method), ['HEAD']));
        }

        return ['ANY'];
    }

    /**
     * The `Controller::action` handler string, plugin- and prefix-aware.
     *
     * When a URL was parsed, the resolved controller/action (and plugin/prefix)
     * come from the request params, so a `{controller}/{action}` fallback reports
     * the concrete handler it would dispatch to. Otherwise the route defaults are
     * used. The Cake form is `prefix:Plugin.Controller:action` (single colon, no
     * `Controller` suffix) — the same shape `bin/cake routes` prints.
     *
     * @param \Cake\Routing\Route\Route $route The route.
     * @param array<string, mixed> $params Parsed request params, when the match was by URL.
     * @return string
     */
    private function handler(Route $route, array $params): string
    {
        $controller = $params['controller'] ?? $route->defaults['controller'] ?? '';
        $action = $params['action'] ?? $route->defaults['action'] ?? '';
        $plugin = $params['plugin'] ?? $route->defaults['plugin'] ?? null;
        $prefix = $params['prefix'] ?? $route->defaults['prefix'] ?? null;

        if ($controller === '' && $action === '') {
            return '';
        }

        $parts = [];
        if (is_string($prefix) && $prefix !== '') {
            $parts[] = $prefix . ':';
        }

        if (is_string($plugin) && $plugin !== '') {
            $parts[] = $plugin . '.';
        }

        $parts[] = Inflector::camelize(str_replace('-', '_', (string)$controller)) . ':' . $action;

        return implode('', $parts);
    }

    /**
     * The `Controller::action` handler string from the route defaults alone.
     *
     * @param \Cake\Routing\Route\Route $route The route.
     * @return string
     */
    private function actionName(Route $route): string
    {
        $controller = $route->defaults['controller'] ?? '';
        $action = $route->defaults['action'] ?? '';

        if ($controller === '' && $action === '') {
            return '';
        }

        return $controller . 'Controller::' . $action;
    }

    /**
     * Whether a route is an exact match for the query — by name, `_name`, or the
     * literal template.
     *
     * @param \Cake\Routing\Route\Route $route The route.
     * @param string $query The original query.
     * @return bool
     */
    private static function isExact(Route $route, string $query): bool
    {
        $template = ltrim($route->template, '/');

        return $route->getName() === $query
            || ($route->options['_name'] ?? '') === $query
            || $template === ltrim($query, '/')
            || $query === '/' . $template;
    }

    /**
     * Route-model bindings inferred from `{model}` style template placeholders.
     *
     * Cake does not resolve these automatically, so this reports the placeholder
     * names the controller should expect rather than a resolved class.
     *
     * @param \Cake\Routing\Route\Route $route The route.
     * @return list<string>
     */
    private function bindings(Route $route): array
    {
        $bindings = [];
        $template = $route->template;
        $start = 0;

        while (($pos = strpos($template, '{', $start)) !== false) {
            $end = strpos($template, '}', $pos);
            if ($end === false) {
                break;
            }

            $token = substr($template, $pos + 1, $end - $pos - 1);
            if (str_contains($token, ':')) {
                $token = substr($token, 0, (int)strpos($token, ':'));
            }

            $bindings[] = '{' . $token . '}';
            $start = $end + 1;
        }

        return $bindings;
    }

    /**
     * How many routes are registered.
     *
     * @return int
     */
    public function total(): int
    {
        try {
            return count(Router::routes());
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * The middleware the application loads for every request, independent of
     * any route-specific stack.
     *
     * Cake has no per-route middleware groups; the truthful "what runs on this
     * route" answer is the application's global middleware queue plus the route's
     * own list. The
     * queue is resolved from the host Application so the reported set matches a
     * real request rather than just what a route file declared.
     *
     * Resolution is best-effort: a console-only or non-standard Application may
     * not be instantiable here, in which case nothing is added and only the
     * route's own middleware is reported — the honest outcome.
     *
     * @return list<string> The middleware list, or [] when unresolved.
     */
    private function appMiddleware(): array
    {
        if (self::$appMiddlewareCache !== null) {
            /** @var list<string> $cache */
            $cache = self::$appMiddlewareCache;

            return $cache;
        }

        $app = BootedApplication::get();

        $app ??= $this->fallbackApplication();

        if (!$app instanceof BaseApplication) {
            self::$appMiddlewareCache = [];

            return [];
        }

        try {
            $queue = new MiddlewareQueue([], $app->getContainer());
            $queue = $app->middleware($queue);
            $queue = $app->pluginMiddleware($queue);

            EventManager::instance()->dispatch(new Event('Server.buildMiddleware', null, ['middleware' => $queue]));

            $names = [];
            foreach ($queue as $middleware) {
                $names[] = get_debug_type($middleware);
            }
        } catch (Throwable) {
            $names = [];
        }

        self::$appMiddlewareCache = $names;

        return $names;
    }

    /**
     * Construct the host Application when the middleware queue needs it.
     *
     * Resolution is best-effort: a console-only or non-standard Application may
     * not be instantiable here, in which case null is returned and only the
     * route's own middleware is reported.
     *
     * @return \Cake\Http\BaseApplication|null
     */
    private function fallbackApplication(): ?BaseApplication
    {
        try {
            $namespace = (string)Configure::read('App.namespace', 'App');
            $class = $namespace . '\Application';

            if (!class_exists($class)) {
                return null;
            }

            $base = defined('APP') ? APP : ROOT;
            /** @var \Cake\Http\BaseApplication $app */
            $app = new $class($base . DS . 'config');

            return $app;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * The booted application's routes, best-effort.
     *
     * @return list<\Cake\Routing\Route\Route>
     */
    private function routes(): array
    {
        try {
            /** @var list<\Cake\Routing\Route\Route> $routes */
            $routes = Router::routes();

            return $routes;
        } catch (Throwable) {
            return [];
        }
    }
}
