<?php declare(strict_types = 1);

namespace rguezque\Contract;

use rguezque\Request;
use rguezque\Response;

/**
 * This contract define the required methods and arguments for a middleware definition
 */
interface MiddlewareInterface {
    /**
     * Process the incoming request and return a response.
     *
     * @param Request $request The incoming HTTP request.
     * @param callable $next The next middleware to call.
     * @return Response The HTTP response.
     */
    public function process(Request $request, callable $next): Response;
}