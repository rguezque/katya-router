<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use JsonException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use rguezque\HtmlResponse;
use rguezque\HttpHeaders;
use rguezque\HttpStatus;
use rguezque\JsonResponse;
use rguezque\Parameters;
use rguezque\RedirectResponse;
use rguezque\Request;
use rguezque\Response;
use rguezque\Stream;
use rguezque\Uri;

final class HttpComponentsTest extends TestCase
{
    public function testParametersSupportsNestedValuesAndBagOperations(): void
    {
        $parameters = new Parameters(['name' => ' Ada ', 'nested' => ['enabled' => true], 'empty' => null]);

        self::assertSame(' Ada ', $parameters->get(' name '));
        self::assertTrue($parameters->get('nested')->get('enabled'));
        self::assertSame('fallback', $parameters->get('missing', 'fallback'));
        self::assertTrue($parameters->has('name'));
        self::assertFalse($parameters->valid('empty'));
        self::assertSame('string', $parameters->gettype('name'));
        self::assertSame(['name', 'nested', 'empty'], $parameters->keys());
        self::assertSame(3, $parameters->count());
        self::assertSame(['name' => ' Ada ', 'nested' => ['enabled' => true], 'empty' => null], $parameters->jsonSerialize());

        $parameters->set(' new ', 5);
        $parameters->remove('new');
        self::assertFalse($parameters->has('new'));
        $parameters->clear();
        self::assertSame([], $parameters->all());
    }

    public function testRequestProvidesParametersCloningAndSafeMethodAndUri(): void
    {
        $request = new Request(
            ['page' => 2],
            ['title' => 'post'],
            ['REQUEST_METHOD' => 'post', 'REQUEST_URI' => "items/7?x=1\x00"],
            ['session' => 'abc'],
            ['upload' => ['name' => 'file.txt']],
            ['id' => '7', 0 => 'first']
        );
        $withQuery = $request->withQuery(['page' => 3])
            ->withBody(['title' => 'updated'])
            ->withCookies(['session' => 'new'])
            ->withFiles([])
            ->withAddedAttributes(['extra' => 'yes']);

        self::assertSame(2, $request->getQuery()->get('page'));
        self::assertSame(3, $withQuery->getQuery()->get('page'));
        self::assertSame('post', $request->getParsedBody()->get('title'));
        self::assertSame('updated', $withQuery->getParsedBody()->get('title'));
        self::assertSame('abc', $request->getCookies()->get('session'));
        self::assertSame('new', $withQuery->getCookies()->get('session'));
        self::assertSame([], $withQuery->getFiles()->all());
        self::assertSame('POST', $request->getRequestMethod());
        self::assertSame('/items/7?x=1', $request->getRequestUri());
        self::assertSame(['id' => '7'], $request->getAttributes()->all());
        self::assertSame(['first'], $request->getAttributes(Request::PARAMS_NUM));
        self::assertSame(['id' => '7', 0 => 'first'], $request->getAttributes(Request::PARAMS_BOTH));
        self::assertSame('7', $request->getAttribute('id'));
        self::assertSame('fallback', $request->getAttribute('missing', 'fallback'));
        self::assertSame('items?a=1', Request::buildQuery(' items ', ['a' => 1]));
    }

    public function testGetAttributePreservesNullValuesAndNamedAttributeSemantics(): void
    {
        $request = new Request([], [], [], [], [], [
            'id' => null,
            'name' => 'Ada',
            12 => 'numeric',
        ]);

        self::assertNull($request->getAttribute('id', 'fallback'));
        self::assertSame('Ada', $request->getAttribute(' name '));
        self::assertSame('fallback', $request->getAttribute('12', 'fallback'));
    }

    public function testRequestPreservesUnknownMethodsAndSupportsMethodOverride(): void
    {
        $request = new Request([], [], ['REQUEST_METHOD' => 'TRACE'], [], [], []);
        self::assertSame('TRACE', $request->getRequestMethod());

        $overridden = $request->withServer(['REQUEST_METHOD' => 'POST'])
            ->withAddedHeader('X-HTTP-Method-Override', ' patch ');
        self::assertSame('PATCH', $overridden->getRequestMethod());
        self::assertSame('TRACE', $request->getServer()->get('REQUEST_METHOD'));
        $this->expectException(InvalidArgumentException::class);
        $request->getAttributes(999);
    }

    public function testRequestHeaderCloningAndQueryStringWithoutParams(): void
    {
        $request = new Request([], [], ['REQUEST_METHOD' => 'GET'], [], [], []);
        $request->getAllHeaders();
        $first = $request->withAddedHeader('x-test', 'one');
        $changed = $first->withAddedHeader('X-Test', 'two');

        self::assertSame('one', $first->getHeaderLine('X-TEST'));
        self::assertSame('one, two', $changed->getHeaderLine('X-Test'));
        self::assertSame('', $request->getHeaderLine('X-Test'));
        self::assertSame('/path', Request::buildQuery('/path', []));
        $this->expectException(InvalidArgumentException::class);
        $request->withAddedHeader('', 'value');
    }

    public function testWithServerInvalidatesCachedUri(): void
    {
        $request = new Request([], [], ['REQUEST_URI' => '/before'], [], [], []);
        self::assertSame('/before', $request->getUri()->getPath());

        $changed = $request->withServer(['REQUEST_URI' => '/after']);

        self::assertSame('/before', $request->getUri()->getPath());
        self::assertSame('/after', $changed->getUri()->getPath());
    }

    public function testUriParsesAuthorityPathQueryAndFragment(): void
    {
        $uri = new Uri([
            'HTTPS' => 'on',
            'HTTP_HOST' => 'example.test:8443',
            'SERVER_PORT' => '8443',
            'REQUEST_URI' => '/a/b?x=1#top',
        ]);

        self::assertSame('https', $uri->getScheme());
        self::assertSame('localhost', $uri->getHost());
        self::assertSame(8443, $uri->getPort());
        self::assertSame('/a/b', $uri->getPath());
        self::assertSame('x=1', $uri->getQuery());
        self::assertSame('top', $uri->getFragment());
        self::assertSame('localhost:8443', $uri->getAuthority());
        self::assertSame('https://localhost:8443/a/b?x=1#top', (string) $uri);
    }

    public function testUriNormalizesStandardPortsAndMissingRequestUri(): void
    {
        $uri = new Uri(['SERVER_PORT' => '80', 'SERVER_NAME' => 'example.test']);

        self::assertNull($uri->getPort());
        self::assertSame('/', $uri->getPath());
        self::assertSame('http://localhost/', (string) $uri);
    }

    public function testHeadersAreCaseInsensitiveIterableAndChainable(): void
    {
        $headers = new HttpHeaders(['Content-Type' => 'text/plain']);
        self::assertSame($headers, $headers->set(' x-test ', 'yes'));
        self::assertSame('yes', $headers->get('X-Test'));
        self::assertTrue($headers->has('X-TEST'));
        self::assertSame(['content-type' => 'text/plain', 'x-test' => 'yes'], $headers->all());
        self::assertSame(['content-type' => 'text/plain', 'x-test' => 'yes'], iterator_to_array($headers));
        self::assertSame($headers, $headers->remove('CONTENT-TYPE'));
        $headers->clear();
        self::assertSame([], $headers->all());
    }

    public function testStreamReadsWritesSeeksAndDetachesResource(): void
    {
        $stream = new Stream(fopen('php://temp', 'r+'));
        self::assertSame(5, $stream->write('hello'));
        self::assertSame(5, $stream->getSize());
        $stream->rewind();
        self::assertSame('he', $stream->read(2));
        self::assertSame(2, $stream->tell());
        self::assertSame('llo', $stream->getContents());
        $stream->rewind();
        self::assertSame('hello', (string) $stream);
        $resource = $stream->detach();
        self::assertIsResource($resource);
        fclose($resource);
    }

    public function testStreamValidatesResourcesAndClosedState(): void
    {
        try {
            new Stream('not a stream');
            self::fail('Expected an invalid stream resource to be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $stream = new Stream(fopen('php://temp', 'r+'));
        $stream->close();

        $this->expectException(RuntimeException::class);
        $stream->read(1);
    }

    public function testStreamRejectsInvalidReadLength(): void
    {
        $stream = new Stream(fopen('php://temp', 'r+'));

        $this->expectException(InvalidArgumentException::class);
        $stream->read(0);
    }

    public function testStreamCannotBeClonedAndOriginalRemainsUsable(): void
    {
        $stream = new Stream(fopen('php://temp', 'r+'));
        $stream->write('original');

        try {
            $copy = clone $stream;
            self::fail('Cloning must not create another owner of the resource.');
        } catch (\Error) {
            $stream->rewind();
            self::assertSame('original', $stream->getContents());
        }
    }

    public function testStreamSizeIsUnknownForSockets(): void
    {
        if (!function_exists('stream_socket_pair')) {
            self::markTestSkipped('Socket pairs are not available.');
        }

        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        if ($pair === false) {
            self::markTestSkipped('A socket pair could not be created.');
        }
        [$reader, $writer] = $pair;
        $stream = new Stream($reader);
        try {
            fwrite($writer, 'data');
            self::assertNull($stream->getSize());
            self::assertSame('data', $stream->read(4));
        } finally {
            fclose($writer);
        }
    }

    public function testStreamSizeRemainsAvailableAfterTemporaryStreamSpillsToDisk(): void
    {
        $stream = new Stream(fopen('php://temp/maxmemory:1', 'r+'));
        $stream->writeAll('data');

        self::assertSame(4, $stream->getSize());
    }

    public function testWriteAllHandlesPartialWritesAndReportsNoProgress(): void
    {
        ShortWriteStream::reset();
        stream_wrapper_register('katya-short-write', ShortWriteStream::class);
        try {
            $stream = new Stream(fopen('katya-short-write://test', 'w'));
            self::assertSame(0, $stream->writeAll(''));
            self::assertSame(9, $stream->writeAll('abcdefghi'));
            self::assertSame('abcdefghi', ShortWriteStream::$contents);

            ShortWriteStream::reset();
            ShortWriteStream::$blockAfter = 3;
            try {
                $stream->writeAll('remaining');
                self::fail('A stalled write must throw.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('wrote 3 of 9 bytes', $exception->getMessage());
                self::assertSame('rem', ShortWriteStream::$contents);
            }
        } finally {
            if (isset($stream)) {
                $stream->close();
            }
            stream_wrapper_unregister('katya-short-write');
        }
    }

    public function testRequestBodyIsAReusableStream(): void
    {
        $request = new Request([], [], [], [], [], []);
        $body = $request->getBody();

        self::assertSame($body, $request->getBody());
        self::assertIsString($body->getContents());
    }

    public function testResponseCanBeResetAndTypedResponsesSetHeaders(): void
    {
        $response = new Response('body', 201, ['X-Test' => 'yes']);
        self::assertSame(201, $response->getStatusCode());
        self::assertSame('body', self::responseBody($response));
        $response->setStatusCode(202);
        $response->clear();
        self::assertSame(HttpStatus::HTTP_OK, $response->getStatusCode());
        self::assertSame('', self::responseBody($response));
        self::assertSame([], $response->headers->all());

        $html = new HtmlResponse('<p>ok</p>');
        self::assertSame('text/html;charset=utf-8', $html->headers->get('Content-Type'));
        $redirect = new RedirectResponse('/new');
        self::assertSame(HttpStatus::HTTP_SEE_OTHER, $redirect->getStatusCode());
        self::assertSame('/new', $redirect->headers->get('Location'));
        $this->expectException(InvalidArgumentException::class);
        new RedirectResponse('/new', 200);
    }

    public function testResponseBodyStartsAfterInitialContentAndCanBeReadAfterRewinding(): void
    {
        $response = new Response('Hola');
        self::assertSame(4, $response->body->tell());
        self::assertSame(6, $response->body->write(' mundo'));
        self::assertSame('', $response->body->getContents());
        $response->body->rewind();
        self::assertSame('Hola mundo', $response->body->getContents());

        self::assertSame(0, (new Response())->body->tell());
    }

    public function testResponseWritesLargeBodiesInChunks(): void
    {
        $content = str_repeat('response-body-', 1024);
        $response = new Response($content);

        self::assertSame(strlen($content), $response->body->tell());
        $response->body->rewind();
        self::assertSame($content, $response->body->getContents());
    }

    public function testResponsePreservesWhitespaceAndValidatesStatusCodes(): void
    {
        self::assertSame('  ', self::responseBody(new Response('  ')));

        try {
            new Response(status_code: 99);
            self::fail('Expected an invalid status code to be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $response = new Response();
        $this->expectException(InvalidArgumentException::class);
        $response->setStatusCode(600);
    }

    public function testJsonResponseEncodesDataAndRejectsUnsupportedValues(): void
    {
        $response = new JsonResponse(['answer' => 42], 201);
        self::assertSame(201, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->headers->get('Content-Type'));
        self::assertSame(['answer' => 42], json_decode(self::responseBody($response), true));
        self::assertSame('{"ok":true}', self::responseBody(new JsonResponse('{"ok":true}')));
        self::assertSame('"not-json"', self::responseBody(new JsonResponse('not-json')));

        $this->expectException(InvalidArgumentException::class);
        new JsonResponse(fopen('php://temp', 'r+'));
    }

    public function testJsonResponseEncodesScalarAndNullValues(): void
    {
        foreach ([
            ['text', '"text"'],
            [true, 'true'],
            [42, '42'],
            [1.5, '1.5'],
            [null, 'null'],
        ] as [$data, $expected]) {
            self::assertSame($expected, self::responseBody(new JsonResponse($data)));
        }
    }

    public function testJsonResponseSupportsJsonSerializableValuesAndEncodingFlags(): void
    {
        $serializable = new class implements \JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['serialized' => true];
            }
        };

        self::assertSame('{"serialized":true}', self::responseBody(new JsonResponse($serializable)));
        self::assertSame(
            "{\n    \"answer\": 42\n}",
            self::responseBody(new JsonResponse(['answer' => 42], json_flags: JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT))
        );
    }

    public function testJsonResponseThrowsWhenDataCannotBeEncoded(): void
    {
        $this->expectException(JsonException::class);
        new JsonResponse(INF);
    }

    public function testJsonResponseRejectsResponseObjectsAsSerializableData(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new JsonResponse(new Response());
    }

    private static function responseBody(Response $response): string
    {
        $response->body->rewind();
        return $response->body->getContents();
    }
}

final class ShortWriteStream
{
    public mixed $context;
    public static string $contents = '';
    public static ?int $blockAfter = null;
    private static int $calls = 0;

    public static function reset(): void
    {
        self::$contents = '';
        self::$blockAfter = null;
        self::$calls = 0;
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return true;
    }

    public function stream_write(string $data): int
    {
        if ((self::$blockAfter !== null && strlen(self::$contents) >= self::$blockAfter)
            || ++self::$calls % 2 === 0) {
            return 0;
        }

        $length = min(3, strlen($data));
        self::$contents .= substr($data, 0, $length);
        return $length;
    }
}
