<?php declare(strict_types=1);

namespace rguezque;

use rguezque\Contract\MiddlewareInterface;

/**
 * @method self middleware(MiddlewareInterface $middleware) Add a middleware to exec before the route controller.
 * @method array getMiddlewares() Return the middlewares array.
 * @method int getMiddlewareVersion() Return the middleware configuration version.
 * @method bool hasMiddlewares() Return true if the router, group or route has at least one middleware.
 */
trait MiddlewareTrait {
    /**
     * Store the middlewares
     * 
     * @var array
     */
    private array $before = [];

    private int $middleware_version = 0;

    /**
     * Add a middleware to exec before the route controller.
     * 
     * @param MiddlewareInterface $middleware Middleware object.
     * @return self
     */
    public function middleware(MiddlewareInterface $middleware): self
    {
        $this->before[] = $middleware;
        $this->middleware_version++;
        return $this;
    }

    /**
     * Returns the middlewares array.
     * 
     * @return array
     */
    public function getMiddlewares(): array {
        return $this->before;
    }

    public function getMiddlewareVersion(): int
    {
        return $this->middleware_version;
    }

    /**
     * Returns true if the route has at least one middleware.
     * 
     * @return bool
     */
    public function hasMiddlewares(): bool {
        return [] !== $this->before;
    }
}
