<?php

declare(strict_types=1);
/**
 * @author    Luis Arturo Rodríguez
 * @copyright Copyright (c) 2022-2025 Luis Arturo Rodríguez <rguezque@gmail.com>
 * @link      https://github.com/rguezque
 * @license   https://opensource.org/licenses/MIT    MIT License
 */

namespace rguezque;

use InvalidArgumentException;
use RuntimeException;

/**
 * Represent a server request
 * 
 * @static Request fromGlobals() Create a Request object from default global params
 * @method Parameters getQuery() Return the `$_GET` params array
 * @method Parameters getParsedBody() Return the `$_POST` params array
 * @method Stream getBody() This method returns a Stream object with the content of `php://input`.
 * @method Parameters getServer() Return the `$_SERVER` params array
 * @method Parameters getCookies() Return the `$_COOKIE` params array
 * @method Parameters getFiles() Return the `$_FILES` params array
 * @method mixed getAttribute(string $name, mixed $default = null) Get a named attribute from the route
 * @method Parameters|array getAttributes(int $type = Request::PARAMS_ASSOC) Get named parameters from the route
 * @method Parameters getAllHeaders() Fetches all HTTP headers from the current request
 * @method string getHeaderLine(string $name, ?string $default = null) Returns the content of a specific HTTP header
 * @method Uri getUri() Returns the URI object representing the current request URL
 * @method string getRequestMethod() Returns the HTTP request method safely.
 * @method string getRequestUri() Returns the current request URI (path + query string) safely.
 * @method Request withAddedHeader(string $name, string $value) Returns a cloned Request with the specified header appended
 * @method Request withQuery(array $query) Returns a cloned Request with the new `$_GET` values
 * @method Request withBody(array $body) Returns a cloned Request with the new `$_POST` values
 * @method Request withServer(array $server) Returns a cloned Request with the new `$_SERVER` values
 * @method Request withCookies(array $cookies) Returns a cloned Request with the new `$_COOKIE` values
 * @method Request withFiles(array $files) Returns a cloned Request with the new `$_FILES` values
 * @method Request withAttribute(array $attributes) Returns a cloned Request with the new named attribute values
 * @method Request withAddedAttributes(array $attributes) Returns a cloned Request with attributes added to the existing named attributes
 * @method static string buildQuery(string $uri, array $params) Generate URL-encoded query string
 */
final class Request
{
    /**
     * Route parameters are returned into the array having the fieldname as the array index and encapsulated into a Parameter object.
     * 
     * @var int
     */
    const PARAMS_ASSOC = 1;

    /**
     * Route parameters are returned into the array having an enumerated index.
     */
    const PARAMS_NUM = 2;

    /**
     * Route parameters are returned into the array having both a numerical index and the fieldname as the associative index and encapsulated into a Parameter object.
     * 
     * @var int
     */
    const PARAMS_BOTH = 3;

    /**
     * $_GET params
     * 
     * @var array
     */
    private array $query;

    /**
     * $_POST params
     * 
     * @var array
     */
    private array $body;

    /**
     * $_SERVER params
     * 
     * @var array
     */
    private array $server;

    /**
     * $_COOKIE params
     * 
     * @var array
     */
    private array $cookies;

    /**
     * $_FILES params
     * 
     * @var array
     */
    private array $files;

    /**
     * Named params
     * 
     * @var array
     */
    private array $attributes;

    // Cache properties for lazy loading
    private ?Parameters $query_object = null;
    private ?Parameters $body_object = null;
    private ?Parameters $server_object = null;
    private ?Parameters $cookies_object = null;
    private ?Parameters $files_object = null;
    private ?Parameters $headers_object = null;
    private ?Uri $uri_object = null;
    private ?Stream $body_stream = null;

    /**
     * This constructor initializes the Request object with the provided parameters.
     * 
     * @param array $query `$_GET` params
     * @param array $body `$_POST` params
     * @param array $server `$_SERVER` params
     * @param array $cookies `$_COOKIE` params
     * @param array $files `$_FILES` params
     * @param array $attributes Route attributes
     */
    public function __construct(
        array $query,
        array $body,
        array $server,
        array $cookies,
        array $files,
        array $attributes
    ) {
        $this->query = $query;
        $this->body = $body;
        $this->server = $server;
        $this->cookies = $cookies;
        $this->files = $files;
        $this->attributes = $attributes;
    }

    /**
     * This method initializes a Request object using the global PHP arrays: $_GET, $_POST, $_SERVER, $_COOKIE, and $_FILES.
     * 
     * @return Request
     */
    public static function fromGlobals()
    {
        return new Request(
            $_GET,
            $_POST,
            $_SERVER,
            $_COOKIE,
            $_FILES,
            []
        );
    }

    /**
     * This method returns the `$_GET` params encapsulated into a Parameters object.
     * 
     * @return Parameters
     */
    public function getQuery(): Parameters
    {
        return $this->query_object ??= new Parameters($this->query);
    }

    /**
     * This method returns the `$_POST` params encapsulated into a Parameters object.
     * 
     * @return Parameters
     */
    public function getParsedBody(): Parameters
    {
        return $this->body_object ??= new Parameters($this->body);
    }

    /**
     * This method returns a Stream object with the content of `php://input`.
     *
     * @return Stream
     */
    public function getBody(): Stream
    {
        if (null !== $this->body_stream) {
            return $this->body_stream;
        }

        $input = fopen('php://input', 'rb');
        if (false === $input) {
            throw new RuntimeException('Unable to open the request body.');
        }

        $stream = fopen('php://temp', 'r+');
        if (false === $stream) {
            fclose($input);
            throw new RuntimeException('Unable to create a stream for the request body.');
        }

        $copiedBytes = stream_copy_to_stream($input, $stream);
        fclose($input);
        if (false === $copiedBytes) {
            fclose($stream);
            throw new RuntimeException('Unable to copy the request body into its stream.');
        }

        if (!rewind($stream)) {
            fclose($stream);
            throw new RuntimeException('Unable to rewind the request body stream.');
        }

        return $this->body_stream = new Stream($stream);
    }

    /**
     * This method returns the `$_SERVER` params encapsulated into a Parameters object.
     * 
     * @return Parameters
     */
    public function getServer(): Parameters
    {
        return $this->server_object ??= new Parameters($this->server);
    }

    /**
     * This method returns the `$_COOKIE` params encapsulated into a Parameters object.
     * 
     * @return Parameters
     */
    public function getCookies(): Parameters
    {
        return $this->cookies_object ??= new Parameters($this->cookies);
    }

    /**
     * This method returns the `$_FILES` params encapsulated into a Parameters object.
     * 
     * @return Parameters
     */
    public function getFiles(): Parameters
    {
        return $this->files_object ??= new Parameters($this->files);
    }

    /**
     * Returns a named attribute from the route, or the default if it does not exist.
     *
     * @param string $name Attribute name
     * @param mixed $default Default value
     * @return mixed
     */
    public function getAttribute(string $name, mixed $default = null): mixed
    {
        $name = trim($name);
        if (is_numeric($name) || !array_key_exists($name, $this->attributes)) {
            return $default;
        }

        return $this->attributes[$name];
    }

    /**
     * This method allows you to retrieve the named attributes from the route.
     *
     * @param int $type Specifies attributes array type: PARAMS_ASSOC (default), PARAMS_NUM or PARAMS_BOTH
     * @return Parameters|array
     * @throws InvalidArgumentException When the argument is not a valid array type to return
     */
    public function getAttributes(int $type = Request::PARAMS_ASSOC): Parameters|array
    {
        return match ($type) {
            self::PARAMS_ASSOC => new Parameters(array_filter($this->attributes, fn($key) => !is_numeric($key), ARRAY_FILTER_USE_KEY)),
            self::PARAMS_NUM => array_values(array_filter($this->attributes, fn($key) => is_int($key), ARRAY_FILTER_USE_KEY)),
            self::PARAMS_BOTH => $this->attributes,
            default => throw new InvalidArgumentException('Invalid argument type: ' . $type . '. Use Request::PARAMS_ASSOC, Request::PARAMS_NUM or Request::PARAMS_BOTH.')
        };
    }

    /**
     * Fetches all HTTP headers from the current request
     * 
     * @return Parameters
     */
    public function getAllHeaders(): Parameters
    {
        return $this->headers_object ??= new Parameters(getallheaders());
    }

    /**
     * Returns the content of a specific HTTP header.
     *
     * @param string $name The name of the header.
     * @param string $default The default value to return if the header does not exist.
     * @return string
     */
    public function getHeaderLine(string $name, string $default = ''): string
    {
        $headers = $this->getAllHeaders()->all();
        $key = $this->findHeaderKey($headers, $name);

        return null === $key ? $default : $headers[$key];
    }

    /**
     * Returns the URI object representing the current request URL
     */
    public function getUri(): Uri
    {
        return $this->uri_object ??= new Uri($this->server);
    }

    /**
     * Returns the current request URI (path + query string) safely.
     *
     * Sanitizes the value from `$_SERVER['REQUEST_URI']` to prevent
     * header injection or malformed URI attacks.
     *
     * @return string The sanitized request URI.
     */
    public function getRequestUri(): string
    {
        $uri = $this->getServer()->get('REQUEST_URI', '/');

        // Strip any null bytes or control characters
        $uri = preg_replace('/[\x00-\x1f\x7f]/', '', $uri);

        // Ensure it starts with a slash
        if ($uri === '' || $uri[0] !== '/') {
            $uri = '/' . ltrim($uri, '/');
        }

        // Parse and rebuild to validate structure (prevents injection)
        $parts = parse_url($uri);
        if ($parts === false) {
            return '/';
        }

        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? '?' . $parts['query'] : '';

        return $path . $query;
    }

    /**
     * Returns the normalized HTTP request method.
     *
     * Defaults to 'GET' if the method is missing. Other methods are preserved
     * so the router can explicitly reject methods it does not support.
     *
     * @return string The uppercase HTTP method.
     */
    public function getRequestMethod(): string
    {
        $allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS'];

        $method = strtoupper(
            trim($this->getServer()->get('REQUEST_METHOD', 'GET'))
        );

        // Support method override via header (common in HTML forms)
        if ($method === 'POST') {
            $override = $this->getHeaderLine('X-HTTP-Method-Override', '');
            if ($override !== '') {
                $override = strtoupper(trim($override));
                if (in_array($override, $allowedMethods, true)) {
                    $method = $override;
                }
            }
        }

        return $method;
    }

    /**
     * Returns a cloned `Request` with the specified header appended to any existing values.
     *
     * If the header already exists, the new value is concatenated to the existing one
     * using a comma separator (as per HTTP specification for multi-value headers).
     *
     * @param string $name The name of the header.
     * @param string $value The value to append to the header.
     * @return self A cloned instance of the `Request` with the modified header.
     * @throws InvalidArgumentException If the header name is empty.
     */
    public function withAddedHeader(string $name, string $value): self
    {
        if ($name === '') {
            throw new InvalidArgumentException('Header name must be a non-empty string.');
        }

        $clone = clone $this;

        $headerValues = $clone->getAllHeaders()->all();
        $existingKey = $this->findHeaderKey($headerValues, $name);

        if (null !== $existingKey) {
            $value = $headerValues[$existingKey] . ', ' . $value;
            $name = (string) $existingKey;
        }

        $clone->headers_object = new Parameters($headerValues);
        $clone->headers_object->set($name, $value);

        return $clone;
    }

    /**
     * Find a header key without regard to its capitalization.
     *
     * @param array $headers
     * @param string $name
     * @return int|string|null
     */
    private function findHeaderKey(array $headers, string $name): int|string|null
    {
        foreach ($headers as $key => $_) {
            if (strcasecmp((string) $key, trim($name)) === 0) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Returns a cloned Request with the new `$_GET` values.
     *
     * @param array $query Array values
     * @return self
     */
    public function withQuery(array $query): self
    {
        $clone = clone $this;
        $clone->query = $query;
        $clone->query_object = null;
        return $clone;
    }

    /**
     * Returns a cloned Request with the new `$_POST` values.
     *
     * @param array $body Array values
     * @return self
     */
    public function withBody(array $body): self
    {
        $clone = clone $this;
        $clone->body = $body;
        $clone->body_object = null;
        return $clone;
    }

    /**
     * Returns a cloned Request with the new `$_SERVER` values.
     *
     * @param array $server Array values
     * @return self
     */
    public function withServer(array $server): self
    {
        $clone = clone $this;
        $clone->server = $server;
        $clone->server_object = null;
        $clone->uri_object = null;
        return $clone;
    }

    /**
     * Returns a cloned Request with the new `$_COOKIE` values.
     *
     * @param array $cookies Array values
     * @return self
     */
    public function withCookies(array $cookies): self
    {
        $clone = clone $this;
        $clone->cookies = $cookies;
        $clone->cookies_object = null;
        return $clone;
    }

    /**
     * Returns a cloned Request with the new `$_FILES` values.
     *
     * @param array $files Array values
     * @return self
     */
    public function withFiles(array $files): self
    {
        $clone = clone $this;
        $clone->files = $files;
        $clone->files_object = null;
        return $clone;
    }

    /**
     * Returns a cloned Request with the new named attribute values.
     *
     * @param array $attributes Array values
     * @return self
     */
    public function withAttribute(array $attributes): self
    {
        $clone = clone $this;
        $clone->attributes = $attributes;
        return $clone;
    }

    /**
     * Returns a cloned Request with attributes added to the existing named attributes.
     *
     * @param array $attributes Array of attributes to add
     * @return self
     */
    public function withAddedAttributes(array $attributes): self
    {
        $clone = clone $this;
        $clone->attributes = array_merge($clone->attributes, $attributes);
        return $clone;
    }

    /**
     * This method constructs a query string from the given URI and parameters.
     * 
     * @param string $uri URI to construct query
     * @param array $params Params to construct query
     * @return string
     */
    public static function buildQuery(string $uri, array $params): string
    {
        $uri = trim($uri);

        if (empty($params)) {
            return $uri;
        }

        $query_data = http_build_query($params, '', '&', PHP_QUERY_RFC3986);

        // If the URI contains a fragment (#hash), the parameters must come before the fragment
        $fragment = '';
        if (($fragment_pos = strpos($uri, '#')) !== false) {
            $fragment = substr($uri, $fragment_pos);
            $uri = substr($uri, 0, $fragment_pos);
        }

        // Determine if we should use '?' or '&' depending on whether parameters already exist in the URI
        $delimiter = strpos($uri, '?') !== false ? '&' : '?';

        return $uri . $delimiter . $query_data . $fragment;
    }
}
