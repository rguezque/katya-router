<?php declare(strict_types = 1);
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
 * Represent an HTTP response
 * 
 * This class is used to create an HTTP response that can be sent back to the client.
 * It contains the HTTP status code, headers, and body of the response.
 * The response body is a Stream object that allows reading and writing data.
 * The headers are stored in an HttpHeaders object, and the status code is set to
 * the provided value or defaults to 200 (HTTP OK).
 * 
 * @method void setStatusCode(int $code) Set the HTTP status code
 * @method int getStatusCode() Get the HTTP status code
 * @method void clear() Reset the initial values for response
 */
class Response {
    private const BODY_WRITE_CHUNK_SIZE = 8192;

    /**
     * HTTP status code
     * 
     * @var int
     */
    protected int $status_code;

    /**
     * HTTP headers container
     * 
     * @var HttpHeaders
     */
    public readonly HttpHeaders $headers;

    /**
     * HTTP response body
     * 
     * @var Stream
     */
    public readonly Stream $body;

    /**
     * This class represents an HTTP response that can be sent back to the client.
     * 
     * The response body is a Stream object that allows reading and writing data.
     * The headers are stored in an HttpHeaders object, and the status code is set to
     * the provided value or defaults to 200 (HTTP OK).
     * 
     * @param string $content The content of http response
     * @param int $status_code The HTTP status code of response
     * @param array $headers HTTP headers for response
     * @throws InvalidArgumentException When the status code is outside the valid HTTP range
     * @throws RuntimeException When the response body stream cannot be created or written
     */
    public function __construct(string $content = '', int $status_code = HttpStatus::HTTP_OK, array $headers = []) {
        $this->setStatusCode($status_code);
        $this->headers = new HttpHeaders($headers);
        $resource = fopen('php://temp/maxmemory:2097152', 'r+b');
        if (false === $resource) {
            throw new RuntimeException('Unable to create the response body stream.');
        }

        $length = strlen($content);
        $written = 0;
        while ($written < $length) {
            $chunk = substr($content, $written, self::BODY_WRITE_CHUNK_SIZE);
            $bytes_written = fwrite($resource, $chunk);
            if (false === $bytes_written || 0 === $bytes_written) {
                fclose($resource);
                throw new RuntimeException('Unable to write the complete response body.');
            }

            $written += $bytes_written;
        }

        if (!rewind($resource)) {
            fclose($resource);
            throw new RuntimeException('Unable to rewind the response body stream.');
        }

        $this->body = new Stream($resource);
    }

    /**
     * This method allows you to set the HTTP status code for the response.
     * 
     * @param int $code HTTP status code
     * @return void
     * @throws InvalidArgumentException When the status code is outside the valid HTTP range
     */
    public function setStatusCode(int $code): void {
        if ($code < 100 || $code > 599) {
            throw new InvalidArgumentException(sprintf('Invalid HTTP status code: %d', $code));
        }

        $this->status_code = $code;
    }

    /**
     * This method retrieves the current HTTP status code of the response.
     * 
     * @return int
     */
    public function getStatusCode(): int {
        return $this->status_code;
    }

    /**
     * This method clears the status code, headers, and body of the response.
     * 
     * @return void
     */
    public function clear(): void {
        $this->status_code = HttpStatus::HTTP_OK;
        $this->headers->clear();
        $this->body->rewind();
        $this->body->truncate(0);
    }

}