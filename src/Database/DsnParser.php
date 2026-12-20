<?php

declare(strict_types=1);
/**
 * @author    Luis Arturo Rodríguez
 * @copyright Copyright (c) 2022-2025 Luis Arturo Rodríguez <rguezque@gmail.com>
 * @link      https://github.com/rguezque
 * @license   https://opensource.org/licenses/MIT    MIT License
 */

namespace rguezque\Database;

use function rguezque\functions\decode_component;
use function rguezque\functions\normalize_host;
use function rguezque\functions\normalize_path;
use function rguezque\functions\normalize_port;
use function rguezque\functions\trimmed_string_or_default;
use function rguezque\functions\trimmed_string_or_null;
use InvalidArgumentException;
use Throwable;

/**
 * Parses a database URL (DSN) and retains its normalized parameters.
 */
final class DsnParser
{
    /** @var array<string, string> Aliases for database schemes */
    private const SCHEME_ALIASES = [
        'pdomysql'  => 'pdomysql',
        'pdo_mysql' => 'pdomysql',
        'mysql'     => 'pdomysql',
        'mysqli'    => 'mysqli',
    ];

    /** @var array<string, mixed> The parsed connection parameters */
    private array $params = [];

    /** @var bool Indicates whether the URL has already been parsed */
    private bool $already_parsed = false;

    /**
     * @param array<string, mixed>|null $options The connection options
     */
    public function __construct(private readonly ?array $options = null)
    {
    }

    /**
     * Parse a database URL into an associative array.
     *
     * @param string $url The database URL to parse
     * @return array{
     *     driver: string,
     *     host: string,
     *     port: int,
     *     db_name: string,
     *     charset: string,
     *     user: string,
     *     password: string,
     *     unix_socket: string|null,
     *     options?: array<string, mixed>
     * } The normalized connection parameters
     *
     * @throws InvalidArgumentException If the URL is empty, malformed, or has an unsupported scheme
     */
    public function parse(string $url): array
    {
        if ($this->already_parsed) {
            return $this->params;
        }

        $url = trim($url);
        if ($url === '') {
            throw new InvalidArgumentException('Database URL cannot be empty.', 400);
        }

        $scheme_separator = strpos($url, '://');
        if ($scheme_separator !== false) {
            $scheme = strtolower(substr($url, 0, $scheme_separator));
            if (isset(self::SCHEME_ALIASES[$scheme])) {
                $url = self::SCHEME_ALIASES[$scheme] . substr($url, $scheme_separator);
            }
        }

        $dsn = $this->parseDsn($url);
        if ($dsn === false) {
            throw new InvalidArgumentException('Malformed database URL.', 400);
        }

        $scheme = strtolower(trim($dsn['scheme'] ?? 'pdomysql'));
        if (!isset(self::SCHEME_ALIASES[$scheme])) {
            throw new InvalidArgumentException(
                sprintf(
                    'Invalid "scheme" in database URL, must be one of: %s.',
                    implode(', ', array_keys(self::SCHEME_ALIASES))
                ),
                400
            );
        }

        $segments = [];
        if (isset($dsn['query'])) {
            parse_str($dsn['query'], $segments);
        }

        $host = normalize_host($dsn['host'] ?? null, Connection::DEFAULT_HOST);
        if (preg_match('/[;\x00-\x20\x7f]/', $host)) {
            throw new InvalidArgumentException('Invalid database host in URL.', 400);
        }

        $params = [
            'driver'      => self::SCHEME_ALIASES[$scheme],
            'host'        => $host,
            'port'        => normalize_port($dsn['port'] ?? null, Connection::DEFAULT_PORT),
            'db_name'     => normalize_path($dsn['path'] ?? null),
            'charset'     => trimmed_string_or_default($segments['charset'] ?? null, Connection::DEFAULT_CHARSET),
            'user'        => decode_component($dsn['user'] ?? ''),
            'password'    => decode_component($dsn['pass'] ?? ''), // Do NOT trim passwords
            'unix_socket' => trimmed_string_or_null($segments['unix_socket'] ?? null),
        ];

        if ($this->options !== null) {
            $params['options'] = $this->options;
        }

        $this->already_parsed = true;
        $this->params = $params;

        return $this->params;
    }

    /**
     * Gets the cached connection parameters.
     *
     * @return array<string, mixed> The connection parameters
     */
    public function getParams(): array
    {
        return $this->params;
    }

    /**
     * Parses the URL using `\Uri\Rfc3986\Uri` when available.
     *
     * If the class does not exist, does not expose the expected API, or fails
     * to parse the URL, it falls back to PHP's native `parse_url()`.
     *
     * @param string $url The URL to parse
     * @return array<string, int|string>|false The parsed URL components, or false if parsing fails
     */
    private function parseDsn(string $url): array|false
    {
        $uri_class = \Uri\Rfc3986\Uri::class;
        if (class_exists($uri_class)) {
            $required_methods = [
                'getScheme',
                'getHost',
                'getPort',
                'getPath',
                'getQuery',
                'getUserInfo',
            ];
            $is_supported = true;
            foreach ($required_methods as $method) {
                if (!method_exists($uri_class, $method)) {
                    $is_supported = false;
                    break;
                }
            }

            if ($is_supported) {
                try {
                    /** @var object $uri */
                    $uri = new $uri_class($url);
                    $dsn = [];

                    $scheme = (string) $uri->getScheme();
                    if ('' !== $scheme) {
                        $dsn['scheme'] = $scheme;
                    }

                    $host = (string) $uri->getHost();
                    if ('' !== $host) {
                        $dsn['host'] = $host;
                    }

                    $port = $uri->getPort();
                    if (null !== $port) {
                        $dsn['port'] = (int) $port;
                    }

                    $path = (string) $uri->getPath();
                    if ('' !== $path) {
                        $dsn['path'] = $path;
                    }

                    $query = (string) $uri->getQuery();
                    if ('' !== $query) {
                        $dsn['query'] = $query;
                    }

                    $user_info = (string) $uri->getUserInfo();
                    if ('' !== $user_info) {
                        $parts = explode(':', $user_info, 2);
                        $user = $parts[0];
                        $pass = $parts[1] ?? '';
                        if ('' !== $user) {
                            $dsn['user'] = $user;
                        }
                        if ('' !== $pass || false !== strpos($user_info, ':')) {
                            $dsn['pass'] = $pass;
                        }
                    }

                    return $dsn;
                } catch (Throwable $exception) {
                    // If parsing with \Uri\Rfc3986\Uri fails, fallback to parse_url().
                }
            }
        }

        return parse_url($url);
    }
}
