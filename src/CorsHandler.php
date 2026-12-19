<?php

declare(strict_types=1);
/**
 * @author    Luis Arturo Rodríguez
 * @copyright Copyright (c) 2022-2025 Luis Arturo Rodríguez <rguezque@gmail.com>
 * @link      https://github.com/rguezque
 * @license   https://opensource.org/licenses/MIT    MIT License
 */

namespace rguezque;

use rguezque\Contract\MiddlewareInterface;

/**
 * Handles CORS preflight requests and adds CORS headers to responses
 */
class CorsHandler implements MiddlewareInterface
{
    /** @var ?HttpHeaders */
    private ?HttpHeaders $cors_headers = null;

    /**
     * Set CORS configuration.
     * 
     * @param CorsConfig $cors_config The CORS configuration object.
     * @param bool $enabled Whether CORS handling is enabled.
     */
    public function __construct(private readonly CorsConfig $cors_config, private bool $enabled = true) {}

    /**
     * Process the incoming request and apply CORS handling.
     * @param Request $request The incoming HTTP request.
     * @param callable $next The next middleware to call.
     * @return Response The HTTP response after applying CORS handling.
     */
    public function process(Request $request, callable $next): Response
    {
        // If CORS is disabled, just pass the request to the next middleware
        if (!$this->enabled) {
            return $next($request);
        }

        // Manejar preflight requests
        if ($this->isPreflight($request)) {
            $cors_headers = $this->cors_config->handlePreflight($request) ?: null;
            return $this->createPreflightResponse($cors_headers);
        }

        $cors_headers = $this->cors_config->handle($request) ?: null;
        $response = $next($request);

        return $this->applyResolvedHeaders($response, $cors_headers);
    }

    /**
     * Check if request is a CORS preflight request.
     * @param Request $request The incoming HTTP request.
     * @return bool True if the request is a CORS preflight request, false otherwise.
     */
    public function isPreflight(Request $request): bool
    {
        $server = $request->getServer();
        $origin = $server->get('HTTP_ORIGIN');
        $request_method = $server->get('HTTP_ACCESS_CONTROL_REQUEST_METHOD');
        return 'OPTIONS' === $request->getRequestMethod()
            && is_string($origin)
            && '' !== $origin
            && is_string($request_method)
            && '' !== trim($request_method);
    }

    /**
     * Handle preflight request and return response.
     *
     * @param Request $request The incoming HTTP request.
     * @return Response The HTTP response for the preflight request.
     */
    public function handlePreflight(Request $request): Response
    {
        $this->resolvePreflightHeaders($request);
        return $this->createPreflightResponse($this->cors_headers);
    }

    /**
     * Create a preflight response with the given CORS headers.
     *
     * @param HttpHeaders|null $cors_headers The resolved CORS headers.
     * @return Response The HTTP response for the preflight request.
     */
    private function createPreflightResponse(?HttpHeaders $cors_headers): Response
    {
        $response = new Response();
        $response->setStatusCode(HttpStatus::HTTP_NO_CONTENT);
        return $this->applyResolvedHeaders($response, $cors_headers);
    }

    /**
     * Resolve CORS headers from config.
     *
     * @param Request $request Current request.
     */
    public function resolveHeaders(Request $request): void
    {
        $this->cors_headers = $this->cors_config->handle($request) ?: null;
    }

    /**
     * Resolve CORS headers for preflight request.
     *
     * @param Request $request The incoming HTTP request.
     */
    public function resolvePreflightHeaders(Request $request): void
    {
        $this->cors_headers = $this->cors_config->handlePreflight($request) ?: null;
    }

    /**
     * Apply CORS headers to response
     *
     * When a `Vary` header already exists on the response, the CORS-related
     * values are merged into it. If either the existing value or the new one
     * is `*`, the result is collapsed to `*` (per RFC 7231 §7.1.4).
     *
     * @param Response $response Response object to add CORS headers
     * @return Response
     */
    public function applyCorsHeaders(Response $response): Response
    {
        return $this->applyResolvedHeaders($response, $this->cors_headers);
    }

    /**
     * Apply resolved CORS headers to the response.
     *
     * @param Response $response The HTTP response object.
     * @param HttpHeaders|null $cors_headers The resolved CORS headers.
     * @return Response The HTTP response with applied CORS headers.
     */
    private function applyResolvedHeaders(Response $response, ?HttpHeaders $cors_headers): Response
    {
        if (null === $cors_headers) {
            return $response;
        }
        foreach ($cors_headers as $key => $value) {
            if ('vary' !== strtolower($key)) {
                $response->headers->set($key, $value);
                continue;
            }
            $existing_vary = $response->headers->get('Vary');
            if (null === $existing_vary) {
                $response->headers->set($key, $value);
                continue;
            }
            if ('*' === trim($existing_vary) || '*' === trim($value)) {
                $response->headers->set($key, '*');
                continue;
            }
            $vary_values = [];
            foreach (explode(',', $existing_vary . ', ' . $value) as $vary_value) {
                $vary_value = trim($vary_value);
                if ('' !== $vary_value) {
                    // Preserve original casing but deduplicate case-insensitively
                    $vary_values[strtolower($vary_value)] = $vary_value;
                }
            }
            $response->headers->set($key, implode(', ', $vary_values));
        }
        return $response;
    }

    /**
     * Get CORS headers collection.
     *
     * @return HttpHeaders|null The resolved CORS headers, or null if none are set.
     */
    public function getHeaders(): ?HttpHeaders
    {
        return $this->cors_headers;
    }

    /**
     * Enable or disable CORS handling
     * 
     * @param bool $enabled Whether to enable or disable CORS handling
     * @return self
     */
    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;
        return $this;
    }

    /**
     * Check if CORS is enabled.

     * @return bool True if CORS is enabled, false otherwise.
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }
}
