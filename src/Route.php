<?php declare(strict_types = 1);
/**
 * @author    Luis Arturo Rodríguez
 * @copyright Copyright (c) 2022-2025 Luis Arturo Rodríguez <rguezque@gmail.com>
 * @link      https://github.com/rguezque
 * @license   https://opensource.org/licenses/MIT    MIT License
 */

namespace rguezque;

use rguezque\Contract\MiddlewareInterface;
use rguezque\MiddlewareTrait;

/**
 * Route
 * 
 * This class represents a route in the application.
 * It contains the HTTP method, path, controller, and optional hooks.
 * The controller can be a callable function, and the route can have a hook
 * that is executed before the controller is called.
 * 
 * @method string getPath() Return the route path
 * @method string getMethod() Return the route method
 * @method callable getController() Return controller
 * @method Route before(MiddlewareInterface $middleware) Add a middleware for the route
 */
final class Route {

    use MiddlewareTrait;

    /**
     * Route method
     * 
     * @var string
     */
    private string $verb;

    /**
     * Route path
     * 
     * @var string
     */
    private string $path;

    /**
     * Route controller
     * 
     * @var callable
     */
    private $controller;

    /**
     * Create route
     * 
     * @param string $verb Route http method
     * @param string $path Route path
     * @param callable $controller Route controller
     */
    public function __construct(string $verb, string $path, callable $controller) {
        $this->verb = $verb;
        $this->path = $path;
        $this->controller = $controller;
    }

    /**
     * Return the route path
     * 
     * @return string
     */
    public function getPath(): string {
        return $this->path;
    }

    /**
     * Return the route method
     * 
     * @return string
     */
    public function getMethod(): string {
        return $this->verb;
    }

    /**
     * Return the controller
     * 
     * @return callable
     */
    public function getController(): callable {
        return $this->controller;
    }

 }