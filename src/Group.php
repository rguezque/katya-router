<?php declare(strict_types = 1);
/**
 * @author    Luis Arturo Rodríguez
 * @copyright Copyright (c) 2022-2025 Luis Arturo Rodríguez <rguezque@gmail.com>
 * @link      https://github.com/rguezque
 * @license   https://opensource.org/licenses/MIT    MIT License
 */

namespace rguezque;

use Closure;
use function rguezque\functions\str_path;
use rguezque\Contract\MiddlewareInterface;
use rguezque\Exception\UnsupportedRequestMethodException;
use rguezque\MiddlewareTrait;

/**
 * Routes group
 * 
 * This class allows you to define a group of routes with a common prefix.
 * You can define routes using different HTTP methods (GET, HEAD, POST, PUT, PATCH, DELETE, OPTIONS)
 * and apply middleware (hooks) that will be executed before the route controller.
 * 
 * @method Route route(string $verb, string $path, callable|array $controller)
 * @method Route get(string $path, callable|array $controller)
 * @method Route head(string $path, callable|array $controller)
 * @method Route post(string $path, callable|array $controller)
 * @method Route put(string $path, callable|array $controller)
 * @method Route patch(string $path, callable|array $controller)
 * @method Route delete(string $path, callable|array $controller)
 * @method Route options(string $path, callable|array $controller)
 * @method Group before(MiddlewareInterface $middleware)
 */
class Group {

    use MiddlewareTrait;

    /**
     * Router object
     * 
     * @var Katya
     */
    private Katya $router;

    /**
     * Prefix for route group
     * 
     * @var string
     */
    private string $prefix;

    /**
     * Closure with routes group definition
     * 
     * @var Closure
     */
    private Closure $closure;

    /**
     * Create route group
     * 
     * @param string $prefix Route group prefix
     * @param Closure $closure Group definition
     * @param Katya $router Router object
     */
    public function __construct(string $prefix, Closure $closure, Katya $router) {
        $this->prefix = str_path($prefix);
        $this->closure = $closure;
        $this->router = $router;
    }

    /**
     * Route definition
     * 
     * @param string $verb The allowed route http method
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http method isn't allowed
     */
    public function route(string $verb, string $path, callable|array $controller): Route {
        $route = $this->router->route($verb, $this->prefix.$path, $controller);
        return $this->applyGroupSettings($route);
    }

    /**
     * Shortcut to add route with GET method
     * 
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http method isn't allowed
     */
    public function get(string $path, callable|array $controller): Route {
        $route = $this->router->get($this->prefix.$path, $controller);
        return $this->applyGroupSettings($route);
    }

    /**
     * Shortcut to add route with HEAD method
     *
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http method isn't allowed
     */
    public function head(string $path, callable|array $controller): Route {
        $route = $this->router->head($this->prefix.$path, $controller);
        return $this->applyGroupSettings($route);
    }

    /**
     * Shortcut to add route with POST method
     * 
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http method isn't allowed
     */
    public function post(string $path, callable|array $controller): Route {
        $route = $this->router->post($this->prefix.$path, $controller);
        return $this->applyGroupSettings($route);
    }

    /**
     * Shortcut to add route with PUT method
     * 
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http method isn't allowed
     */
    public function put(string $path, callable|array $controller): Route {
        $route = $this->router->put($this->prefix.$path, $controller);
        return $this->applyGroupSettings($route);
    }

    /**
     * Shortcut to add route with PATCH method
     * 
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http method isn't allowed
     */
    public function patch(string $path, callable|array $controller): Route {
        $route = $this->router->patch($this->prefix.$path, $controller);
        return $this->applyGroupSettings($route);
    }

    /**
     * Shortcut to add route with DELETE method
     * 
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http method isn't allowed
     */
    public function delete(string $path, callable|array $controller): Route {
        $route = $this->router->delete($this->prefix.$path, $controller);
        return $this->applyGroupSettings($route);
    }

    /**
     * Shortcut to add route with OPTIONS method
     *
     * @param string $path The route path
     * @param callable|array{class-string, non-empty-string} $controller The route controller
     * @return Route
     * @throws UnsupportedRequestMethodException When the http method isn't allowed
     */
    public function options(string $path, callable|array $controller): Route {
        $route = $this->router->options($this->prefix.$path, $controller);
        return $this->applyGroupSettings($route);
    }

    /**
     * Allow exec the class like a function
     */
    public function __invoke() {
        ($this->closure)($this);
    }

    /**
     * Apply group middleware to a route.
     * 
     * @param Route $route The Route object
     * @return Route The processed Route object
     */
    private function applyGroupSettings(Route $route): Route {
        // Add group middlewares to routes
        if ([] !== $this->before) {
            foreach($this->before as $middleware) {
                $route->middleware($middleware);
            }
        }

        return $route;
    }
}