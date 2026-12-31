<?php

declare(strict_types=1);
/**
 * @author    Luis Arturo Rodríguez
 * @copyright Copyright (c) 2022-2025 Luis Arturo Rodríguez <rguezque@gmail.com>
 * @link      https://github.com/rguezque
 * @license   https://opensource.org/licenses/MIT    MIT License
 */

namespace rguezque;

use Closure;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use rguezque\Exception\{
    DuplicityException,
    HaltException,
    RouteNotFoundException,
    UnsupportedRequestMethodException
};
use rguezque\MiddlewareTrait;
use UnexpectedValueException;
use function rguezque\functions\remove_trailing_slash;
use function rguezque\functions\str_path;

/**
 * Router engine
 *
 * This class provides a simple and flexible way to define routes and handle HTTP requests.
 * It allows you to define routes with different HTTP methods (GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS)
 * and associate them with controllers (callable functions).
 * You can also group routes under a common prefix, set CORS configurations, and manage services
 * and variables to be used in controllers. See the documentation for more details.
 *
 * @see https://github.com/rguezque/katya-router
 * @method Route route(string $verb, string $path, callable|array $controller) Add a route to router.
 * @method Route get(string $path, callable|array $controller) Shortcut to add route with GET method.
 * @method Route head(string $path, callable|array $controller) Shortcut to add route with HEAD method.
 * @method Route post(string $path, callable|array $controller) Shortcut to add route with POST method.
 * @method Route put(string $path, callable|array $controller) Shortcut to add route with PUT method.
 * @method Route patch(string $path, callable|array $controller) Shortcut to add route with PATCH method.
 * @method Route delete(string $path, callable|array $controller) Shortcut to add route with DELETE method.
 * @method Route options(string $path, callable|array $controller) Shortcut to add route with OPTIONS method.
 * @method Group group(string $prefix, Closure $closure) Routes group definition under a common prefix.
 * @method Katya setServices(Services $services) Set services to use into controllers.
 * @method Katya setContainerResolver(Closure $container_resolver) Set the container resolver closure.
 * @method ?Response run(Request $request) Start the router and return the response.
 * @method static never halt(Response $response) Stop the router and send a response. Throw a special exception containing a Response object.
 */
class Katya
{
    use MiddlewareTrait;

    /** @var string[] Supported HTTP request methods */
    private const SUPPORTED_VERBS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'];

    /** @var string "GET" http method */
    const GET = 'GET';

    /** @var string "HEAD" http method */
    const HEAD = 'HEAD';

    /** @var string "POST" http method */
    const POST = 'POST';

    /** @var string "PUT" http method */
    const PUT = 'PUT';

    /** @var string "PATCH" http method */
    const PATCH = 'PATCH';

    /** @var string "DELETE" http method */
    const DELETE = 'DELETE';

    /** @var string "OPTIONS" http method */
    const OPTIONS = 'OPTIONS';

    /** @var array<string, array<string, Route>> Routes collection */
    private array $routes = [];

    /** @var Group[] Route groups collection */
    private array $groups = [];

    /** @var int Number of route groups already processed */
    private int $processed_groups = 0;

    /** @var array<int, string> Compiled route patterns keyed by route object ID */
    private array $route_patterns = [];

    /** @var array<string, array<string, Route>> Literal routes indexed by method and path */
    private array $literal_routes = [];

    /** @var array<string, list<Route>> Parameterized routes in registration order */
    private array $dynamic_routes = [];

    /** @var array<string, array<string, list<int>>> Dynamic route positions indexed by their first static segment */
    private array $dynamic_routes_by_first_segment = [];

    /** @var array<string, list<int>> Dynamic route positions without a static first segment */
    private array $dynamic_routes_without_static_first_segment = [];

    /**
     * @var array<int, array{
     *     router_version: int,
     *     route_version: int,
     *     pipeline: ?Closure
     * }>
     */
    private array $middleware_pipeline_cache = [];

    /** @var bool Whether duplicate route validation is current */
    private bool $routes_validated = false;

    /** @var Services Services collection */
    private ?Services $services = null;

    /** @var Closure|null Container resolver closure */
    private ?Closure $container_resolver = null;

    /** @var string Global prefix */
    private string $basepath = '';

    /**
     * Initialize a router instance
     *
     * @param ?string $basepath Assigns a global prefix to routes.
     * If not defined, the router will automatically detect if it
     * is nested in a subdirectory and use that as the prefix.
     * @param (Closure(string): object)|null $container_resolver Resolves controller classes.
     */
    public function __construct(?string $basepath = null, ?Services $services = null, ?Closure $container_resolver = null)
    {
        // Default router basepath
        $this->basepath = isset($basepath)
            ? str_path($basepath)
            : rtrim(str_replace('\\', '/', rawurldecode(dirname($_SERVER['SCRIPT_NAME'] ?? '/'))), '/\\');
        
        $this->services = $services;
        $this->container_resolver = $container_resolver;
    }

    /**
     * Set services to use into controllers.
     *
     * @param Services $services Service object
     * @return Katya
     */
    public function setServices(Services $services): Katya
    {
        $this->services = $services;
        return $this;
    }

    /**
     * Set the container resolver closure.
     *
     * @param Closure $container_resolver The container resolver closure
     * @return Katya
     */
    public function setContainerResolver(Closure $container_resolver): Katya
    {
        $this->container_resolver = $container_resolver;
        return $this;
    }

    /**
     * Shortcut to add route with GET method.
     *
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http request method isn't supported
     * @throws InvalidArgumentException When a route pattern is invalid
     */
    public function get(string $path, callable|array $controller): Route
    {
        return $this->route(self::GET, $path, $controller);
    }

    /**
     * Shortcut to add route with HEAD method.
     *
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http request method isn't supported
     */
    public function head(string $path, callable|array $controller): Route
    {
        return $this->route(self::HEAD, $path, $controller);
    }

    /**
     * Shortcut to add route with POST method.
     *
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http request method isn't supported
     */
    public function post(string $path, callable|array $controller): Route
    {
        return $this->route(self::POST, $path, $controller);
    }

    /**
     * Shortcut to add route with PUT method.
     *
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http request method isn't supported
     */
    public function put(string $path, callable|array $controller): Route
    {
        return $this->route(self::PUT, $path, $controller);
    }

    /**
     * Shortcut to add route with PATCH method.
     *
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http request method isn't supported
     */
    public function patch(string $path, callable|array $controller): Route
    {
        return $this->route(self::PATCH, $path, $controller);
    }

    /**
     * Shortcut to add route with DELETE method.
     *
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http request method isn't supported
     */
    public function delete(string $path, callable|array $controller): Route
    {
        return $this->route(self::DELETE, $path, $controller);
    }

    /**
     * Shortcut to add route with OPTIONS method.
     *
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http request method isn't supported
     */
    public function options(string $path, callable|array $controller): Route
    {
        return $this->route(self::OPTIONS, $path, $controller);
    }

    /**
     * Add a route to router.
     *
     * @param string $verb The allowed route http method
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http request method isn't supported
     * @throws InvalidArgumentException When a route pattern is invalid
     */
    public function route(string $verb, string $path, callable|array $controller): Route
    {
        $verb = strtoupper(trim($verb));
        $path = str_path($path);
        if (!in_array($verb, self::SUPPORTED_VERBS)) {
            throw new UnsupportedRequestMethodException(sprintf('The HTTP method %s isn\'t allowed in route definition "%s".', $verb, $path));
        }
        $route = new Route($verb, $path, $controller);
        $full_path = str_path($this->basepath . $route->getPath());
        [$pattern, $has_wildcards, $first_segment] = $this->getPattern($full_path);
        $this->routes[$verb][] = $route;
        if ($has_wildcards) {
            $this->route_patterns[spl_object_id($route)] = $pattern;
            $position = count($this->dynamic_routes[$verb] ?? []);
            $this->dynamic_routes[$verb][] = $route;
            if ($first_segment === null) {
                $this->dynamic_routes_without_static_first_segment[$verb][] = $position;
            } else {
                $this->dynamic_routes_by_first_segment[$verb][$first_segment][] = $position;
            }
        } else {
            $literal_path = str_replace('%', '%25', $full_path);
            $this->literal_routes[$verb][$literal_path] ??= $route;
        }
        $this->routes_validated = false;
        return $route;
    }

    /**
     * Routes group definition under a common prefix.
     *
     * @param string $prefix Prefix for routes group
     * @param Closure $closure The routes definition
     * @return Group
     */
    public function group(string $prefix, Closure $closure): Group
    {
        $group = new Group(str_path($prefix), $closure, $this);
        $this->groups[] = $group;
        return $group;
    }

    /**
     * Process the route groups before routing.
     *
     * @return void
     */
    private function processGroups(): void
    {
        while (isset($this->groups[$this->processed_groups])) {
            $previous = [
                $this->routes,
                $this->route_patterns,
                $this->literal_routes,
                $this->dynamic_routes,
                $this->dynamic_routes_by_first_segment,
                $this->dynamic_routes_without_static_first_segment,
                $this->groups,
                $this->routes_validated,
            ];
            try {
                $this->groups[$this->processed_groups]();
            } catch (Throwable $exception) {
                [
                    $this->routes,
                    $this->route_patterns,
                    $this->literal_routes,
                    $this->dynamic_routes,
                    $this->dynamic_routes_by_first_segment,
                    $this->dynamic_routes_without_static_first_segment,
                    $this->groups,
                    $this->routes_validated,
                ] = $previous;
                $this->middleware_pipeline_cache = [];
                throw $exception;
            }
            $this->processed_groups++;
        }
    }

    /**
     * Start the router.
     *
     * @param Request $request The Request object with global params
     * @return ?Response The response from the controller, or null if the router has already been executed
     * @throws UnsupportedRequestMethodException When request method isn't supported
     * @throws UnexpectedValueException When the controller return an invalid result
     * @throws RouteNotFoundException When request uri don't match any route
     */
    public function run(Request $request): ?Response
    {
        $this->processGroups();
        if (!$this->routes_validated) {
            $this->checkDuplicity();
            $this->routes_validated = true;
        }
        return $this->handleRequest($request);
    }

    /**
     * Handle the request uri and start router.
     *
     * @param Request $request The Request object with global params
     * @return Response The controller response
     * @throws UnsupportedRequestMethodException When the http method isn't allowed by router
     * @throws UnexpectedValueException When the controller return an invalid result
     * @throws RouteNotFoundException When the request uri don't match any route
     */
    private function handleRequest(Request $request): Response
    {
        // Check if no routes are registered
        if (empty($this->routes)) {
            return new JsonResponse([
                'message' => 'Welcome to PHP Katya Router!',
                'status' => 'No routes registered',
                'documentation' => 'https://github.com/rguezque/katya-router',
                'hints' => [
                    'Add routes using Katya::route() or shortcuts: Katya::get(), Katya::post(), Katya::put(), Katya::patch(), Katya::delete()',
                    'Check your route configuration',
                    'Ensure controllers are properly set up'
                ]
            ]);
        }
        // Keep encoded slashes inside their original segment and avoid double-decoding percent signs.
        $request_uri = implode('/', array_map(
            static fn(string $segment): string => str_replace(
                ['%', '/'],
                ['%25', '%2F'],
                rawurldecode($segment)
            ),
            explode('/', strtok($request->getRequestUri(), '?'))
        ));
        $request_method = $request->getRequestMethod();
        if (!in_array($request_method, self::SUPPORTED_VERBS)) {
            throw new UnsupportedRequestMethodException(sprintf('The HTTP method %s isn\'t supported by router.', $request_method));
        }
        // Trailing slash no matters
        $request_uri = '/' !== $request_uri ? remove_trailing_slash($request_uri) : $request_uri;
        $route = $this->literal_routes[$request_method][$request_uri] ?? null;
        $arguments = [];
        if ($route === null) {
            $dynamic_routes = $this->dynamic_routes[$request_method] ?? [];
            $segment_end = strpos($request_uri, '/', 1);
            $first_segment = false === $segment_end
                ? $request_uri
                : substr($request_uri, 0, $segment_end);
            $matching_positions = $this->dynamic_routes_by_first_segment[$request_method][$first_segment] ?? [];
            $fallback_positions = $this->dynamic_routes_without_static_first_segment[$request_method] ?? [];
            $matching_count = count($matching_positions);
            $fallback_count = count($fallback_positions);
            $matching_index = 0;
            $fallback_index = 0;

            while ($matching_index < $matching_count || $fallback_index < $fallback_count) {
                if (
                    $fallback_index >= $fallback_count
                    || (
                        $matching_index < $matching_count
                        && $matching_positions[$matching_index] < $fallback_positions[$fallback_index]
                    )
                ) {
                    $position = $matching_positions[$matching_index++];
                } else {
                    $position = $fallback_positions[$fallback_index++];
                }

                $candidate = $dynamic_routes[$position];
                $matched = preg_match($this->route_patterns[spl_object_id($candidate)], $request_uri, $arguments);
                if ($matched === false) {
                    throw new RuntimeException(sprintf('Unable to match route "%s": %s', $candidate->getPath(), preg_last_error_msg()));
                }
                if ($matched === 1) {
                    $route = $candidate;
                    array_shift($arguments);
                    $arguments = array_map('rawurldecode', $arguments);
                    break;
                }
            }
        }

        if ($route === null) {
            throw new RouteNotFoundException(sprintf('The request URI "%s" don\'t match any route.', $request_uri));
        }

        $request = $request->withAddedAttributes($arguments);
        $services = $this->services;

        $terminal = function ($request) use ($route, $services) {
            $controller = $route->getController();
            if (is_array($controller) && is_string($controller[0])) {
                if ($this->container_resolver !== null) {
                    $instance = ($this->container_resolver)($controller[0]);
                    if (!is_object($instance)) {
                        throw new UnexpectedValueException(sprintf('Container resolver must return an object, got type %s', get_debug_type($instance)));
                    }
                    $controller = [$instance, $controller[1]];
                } elseif (!is_callable($controller)) {
                    $class = $controller[0];
                    $controller = [new $class(), $controller[1]];
                }
            }

            return $services !== null
                ? call_user_func($controller, $request, $services)
                : call_user_func($controller, $request);
        };

        $pipeline = $this->getMiddlewarePipeline($route);
        $result = $pipeline === null
            ? $terminal($request)
            : $pipeline($request, $terminal);
        if (!$result instanceof Response) {
            throw new UnexpectedValueException(sprintf('Controller must return a Response object, got type %s', get_debug_type($result)));
        }

        return $result;
    }

    /**
     * Return a cached middleware pipeline for a route.
     *
     * @return Closure|null
     */
    private function getMiddlewarePipeline(Route $route): ?Closure
    {
        $route_id = spl_object_id($route);
        $router_version = $this->getMiddlewareVersion();
        $route_version = $route->getMiddlewareVersion();
        $cached = $this->middleware_pipeline_cache[$route_id] ?? null;

        if (
            $cached !== null
            && $cached['router_version'] === $router_version
            && $cached['route_version'] === $route_version
        ) {
            return $cached['pipeline'];
        }

        $middlewares = $this->getMiddlewares();
        foreach ($route->getMiddlewares() as $middleware) {
            $middlewares[] = $middleware;
        }
        $pipeline = null;
        foreach (array_reverse($middlewares) as $middleware) {
            $next = $pipeline;
            $pipeline = static function ($request, callable $terminal) use ($middleware, $next) {
                $next_handler = static function ($next_request) use ($next, $terminal) {
                    return $next === null
                        ? $terminal($next_request)
                        : $next($next_request, $terminal);
                };

                return $middleware->process($request, $next_handler);
            };
        }

        $this->middleware_pipeline_cache[$route_id] = [
            'router_version' => $router_version,
            'route_version' => $route_version,
            'pipeline' => $pipeline,
        ];

        return $pipeline;
    }

    /**
     * Stop the router and send a Response. Throw a special exception containing a Response object.
     *
     * @param Response $response Response object
     * @return never
     * @throws HaltException Exception is always thrown to stop router flow
     */
    public static function halt(Response $response): never
    {
        throw new HaltException($response);
    }

    /**
     * Return the regex pattern for a string path.
     *
     * @param string $path String path
     * @return array{string, bool, ?string}
     * @throws InvalidArgumentException When the route pattern is invalid
     */
    private function getPattern(string $path): array
    {
        // Normalize path
        $path = str_path($path);
        $original_path = $path;
        $wildcards = [];
        $path = preg_replace_callback(
            '~\{([a-zA-Z_][\w-]*)(?::((?:\\\\.|\[(?:\\\\.|[^]\\\\])*\]|[^{}\\\\]|\{[^{}]*\})+))?\}~',
            function (array $matches) use (&$wildcards, &$path): string {
                if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]{0,31}$/D', $matches[1])) {
                    throw new InvalidArgumentException(sprintf('Invalid route parameter name "%s".', $matches[1]));
                }
                $token = 'KATYAROUTEWILDCARD' . count($wildcards) . 'TOKEN';
                while (str_contains($path, $token)) {
                    $token .= 'X';
                }

                $regex = isset($matches[2]) && '' !== $matches[2] ? trim($matches[2]) : '[^/]+';
                $wildcards[$token] = '(?P<' . $matches[1] . '>' . str_replace('#', '\#', $regex) . ')';
                return $token;
            },
            $path
        );

        $first_segment = null;
        if ($wildcards !== []) {
            $segment_end = strpos($path, '/', 1);
            $first_segment = false === $segment_end
                ? $path
                : substr($path, 0, $segment_end);

            foreach ($wildcards as $token => $_) {
                if (str_contains($first_segment, $token)) {
                    $first_segment = null;
                    break;
                }
            }

            if ($first_segment !== null) {
                $first_segment = str_replace('%', '%25', $first_segment);
            }
        }

        // Escape literal path content while keeping wildcard expressions intact.
        $pattern = preg_quote(str_replace('%', '%25', $path), '#');

        foreach ($wildcards as $token => $wildcard) {
            $pattern = str_replace($token, $wildcard, $pattern);
        }

        $pattern = '#^' . $pattern . '\z#';
        if (@preg_match($pattern, '') === false) {
            throw new InvalidArgumentException(sprintf('Invalid route pattern "%s": %s', $original_path, preg_last_error_msg()));
        }

        return [$pattern, $wildcards !== [], $first_segment];
    }

    /**
     * Check for duplicate routes and throw an exception if any are found.
     *
     * @return void
     * @throws DuplicityException
     */
    private function checkDuplicity(): void
    {
        foreach ($this->routes as $method => $routes) {
            $registered_paths = [];
            foreach ($routes as $route) {
                $path = $route->getPath();
                if (isset($registered_paths[$path])) {
                    throw new DuplicityException(sprintf(
                        'The route "%s" with method "%s" already exists.',
                        $path,
                        $method
                    ));
                }
                $registered_paths[$path] = true;
            }
        }
    }
}
