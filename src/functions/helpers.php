<?php

declare(strict_types=1);

namespace rguezque\functions;

/**
 * @author    Luis Arturo Rodríguez
 * @copyright Copyright (c) 2022-2025 Luis Arturo Rodríguez <rguezque@gmail.com>
 * @link      https://github.com/rguezque
 * @license   https://opensource.org/licenses/MIT    MIT License
 */

if (!function_exists(__NAMESPACE__ . '\\env')) {
    /**
     * Get an environment variable from `$_ENV` or the process environment.
     * 
     * @param string $key The name of the environment variable
     * @param mixed $default The value to return if the variable is not set
     * @return mixed The environment value or the default value
     */
    function env(string $key, mixed $default = null): mixed
    {
        if (isset($_ENV) && array_key_exists($key, $_ENV)) {
            return $_ENV[$key];
        }

        if (isset($_SERVER) && array_key_exists($key, $_SERVER)) {
            return $_SERVER[$key];
        }

        $value = getenv($key);

        return $value !== false ? $value : $default;
    }
}

if (!function_exists(__NAMESPACE__ . '\\add_trailing_slash')) {
    /**
     * Add a trailing slash
     * * This function adds a trailing slash to a string, ensuring that the string ends with a slash.
     * 
     * @param string $str A string
     * @return string
     */
    function add_trailing_slash(string $str): string
    {
        return sprintf('%s/', remove_trailing_slash($str));
    }
}

if (!function_exists(__NAMESPACE__ . '\\remove_trailing_slash')) {
    /**
     * Remove trailing slashes
     * * This function removes trailing slashes from a string, ensuring that the string does not end with a slash or backslash.
     * 
     * @param string $str A string
     * @return string
     */
    function remove_trailing_slash(string $str): string
    {
        return rtrim($str, '/\\');
    }
}

if (!function_exists(__NAMESPACE__ . '\\add_leading_slash')) {
    /**
     * Add a leading slash
     * * This function adds a leading slash to a string, ensuring that the string starts with a slash.
     * 
     * @param string $str A string
     * @return string
     */
    function add_leading_slash(string $str): string
    {
        return sprintf('/%s', remove_leading_slash($str));
    }
}

if (!function_exists(__NAMESPACE__ . '\\remove_leading_slash')) {
    /**
     * Remove leading slashes
     * * * This function removes leading slashes from a string, ensuring that the string does not start with a slash or backslash.
     * 
     * @param string $str A string
     * @return string
     */
    function remove_leading_slash(string $str): string
    {
        return ltrim($str, '/\\');
    }
}

if (!function_exists(__NAMESPACE__ . '\\namespace_format')) {
    /**
     * Return a string like namespace format slashes
     * * This function ensures that the namespace string is properly formatted with a trailing backslash.
     * 
     * @param string $namespace String namespace
     * @return string
     */
    function namespace_format(string $namespace): string
    {
        return trim($namespace, '\\') . '\\';
    }
}

if (!function_exists(__NAMESPACE__ . '\\str_prepend')) {
    /**
     * Prepend strings to subject string
     * * This function prepends one or more strings to the beginning of a subject string.
     * 
     * @param string $subject String subject
     * @param string ...$prepend Strings to prepend (first declared, first prepended)
     */
    function str_prepend(string $subject, string ...$prepend): string
    {
        return implode('', array_reverse($prepend)) . $subject;
    }
}

if (!function_exists(__NAMESPACE__ . '\\str_append')) {
    /**
     * Append strings to subject string
     * * This function appends one or more strings to the end of a subject string.
     * 
     * @param string $subject String subject
     * @param string $append String to append
     */
    function str_append(string $subject, string ...$append): string
    {
        return $subject . implode('', $append);
    }
}

if (!function_exists(__NAMESPACE__ . '\\str_path')) {
    /**
     * Clean and prepare a string path
     * * This function ensures that the path starts with a leading slash and does not end with a trailing slash.
     * 
     * @param string $path String path
     * @return string
     */
    function str_path(string $path): string
    {
        return add_leading_slash(remove_trailing_slash($path));
    }
}

if (!function_exists(__NAMESPACE__ . '\\set_secure_cookie')) {
    /**
     * Create a cookie with advanced security options.
     *
     * @param string $name Cookie name
     * @param string $value Value to be stored
     * @param int $expiration_seconds Seconds until expiration (default: 86400 = 1 day)
     * @param string $path Path (default: '/')
     * @param string $domain Available domain
     * @param string $same_site CSRF restriction: 'Strict', 'Lax', or 'None'
     * @return bool `true` if the header was sent successfully
     */
    function set_secure_cookie(
        string $name,
        string $value,
        int $expiration_seconds = 86400,
        string $path = '/',
        string $domain = '',
        string $same_site = 'Lax'
    ): bool {
        return setcookie($name, $value, [
            'expires'  => time() + $expiration_seconds,
            'path'     => $path,
            'domain'   => $domain,
            'secure'   => true, // It is only transmitted over HTTPS
            'httponly' => true, // Inaccessible from JavaScript (XSS mitigation)
            'samesite' => $same_site // Mitigates CSRF attacks
        ]);
    }
}

if (!function_exists(__NAMESPACE__ . '\\unset_secure_cookie')) {
    /**
     * Secure delete for a cookie
     *
     * @param string $name Name of the cookie to delete
     * @param string $path Path where the cookie is located
     * @param string $domain Domain of the cookie
     * @param string $same_site CSRF restriction: 'Strict', 'Lax', or 'None'
     * @return bool `true` if the header was sent successfully, false otherwise
     */
    function unset_secure_cookie(string $name, string $path = '/', string $domain = '', string $same_site = 'Lax'): bool
    {
        if (!isset($_COOKIE[$name])) {
            return false;
        }

        unset($_COOKIE[$name]);

        return setcookie($name, '', [
            'expires'  => time() - 86400, // 1 day ago (date in the past)
            'path'     => $path,
            'domain'   => $domain,
            'secure'   => true,
            'httponly' => true,
            'samesite' => $same_site
        ]);
    }
}

if (!function_exists(__NAMESPACE__ . '\\getcookie')) {
    /**
     * Get a cookie value
     * * This function retrieves the value of a cookie by its name. If the cookie does not exist, it returns a default value.
     * 
     * @param string $name Cookie name
     * @return ?string
     */
    function getcookie(string $name, $default = null): ?string
    {
        return $_COOKIE[$name] ?? $default;
    }
}

if (!function_exists(__NAMESPACE__ . '\\equals')) {
    /**
     * Returns true if two strings are equals, otherwise false
     * * This function uses `strcmp` to compare the two strings.
     * 
     * @param string $str_one First string
     * @param string $str_two Second string
     * @return bool
     */
    function equals(string $str_one, string $str_two): bool
    {
        return strcmp($str_one, $str_two) === 0;
    }
}

if (!function_exists(__NAMESPACE__ . '\\pipe')) {
    /**
     * Returns the result of executing a sequence of pipelined functions on a specific value.
     * Eg. `pipe('strtolower', 'ucwords', 'trim')('  jOHn dOE  ')` will return 'John Doe'
     * 
     * @param array<\Closure|string> $fns List of functions to execute on the value
     * @return mixed 
     */
    function pipe(...$fns)
    {
        return fn($initial_value) =>
        array_reduce($fns, function ($accumulator, $func) {
            return call_user_func($func, $accumulator);
        }, $initial_value);
    }
}

if (!function_exists(__NAMESPACE__ . '\\is_localhost')) {
    /**
     * Returns `true` if the client IP is in localhost, `false` en caso contrario.
     * 
     * @return bool
     */
    function is_localhost(): bool
    {
        // List of IPs that correspond to localhost
        $white_list = [
            '127.0.0.1', // IPv4
            '::1'        // IPv6
        ];

        // It checks if the client's IP is in the list or the server name is localhost
        if (in_array($_SERVER['REMOTE_ADDR'], $white_list) || $_SERVER['SERVER_NAME'] === 'localhost') {
            return true;
        }

        return false;
    }
}

if (!function_exists(__NAMESPACE__ . '\\foreach_or_fallback')) {
    /**
     * Execute a loop over an iterable element or perform a default action if it is empty.
     * 
     * This function emulates the behavior of the `@foreach` / `@empty` directives from template 
     * engines like Blade. If the iterable has elements, it executes the `$each` callback for each one; 
     * if it's empty, it executes the `$fallback` callback.
     *
     * @param iterable $iterable Element to iterate (array or object that implements Traversable).
     * @param callable $each Function to be executed by each element. e.g.`function($value, $key)`
     * @param callable $fallback Función a ejecutar si el iterable no tiene elementos. e.g. `function()`
     * @return void
     */
    function foreach_or_fallback(iterable $iterable, callable $each, callable $fallback): void
    {
        // If it is empty, we execute the fallback and exit immediately
        if (empty($iterable)) {
            $fallback();
            return;
        }

        // Otherwise we iterate normally
        foreach ($iterable as $key => $value) {
            $each($value, $key);
        }
    }
}

if (!function_exists(__NAMESPACE__ . '\\to_bool')) {
    /**
     * Converts a value to boolean.
     * 
     * @param mixed $value The value to convert.
     * @return bool
     */
    function to_bool(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? false;
    }
}
