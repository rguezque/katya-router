<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use rguezque\Contract\MiddlewareInterface;
use rguezque\Exception\DuplicityException;
use rguezque\Exception\HaltException;
use rguezque\Exception\RouteNotFoundException;
use rguezque\Exception\UnsupportedRequestMethodException;
use rguezque\Group;
use rguezque\Katya;
use rguezque\Request;
use rguezque\Response;
use rguezque\Route;
use rguezque\Services;
use RuntimeException;
use UnexpectedValueException;

final class RouteTest extends TestCase
{
    public function testRouteStoresDefinitionAndSupportsMiddleware(): void
    {
        $controller = static fn(): Response => new Response('ok');
        $route = new Route('get', '/items', $controller);
        $middleware = new class implements MiddlewareInterface {
            public function process(Request $request, callable $next): Response
            {
                return $next($request);
            }
        };

        self::assertSame('/items', $route->getPath());
        self::assertSame('get', $route->getMethod());
        self::assertSame($controller, $route->getController());
        self::assertFalse($route->hasMiddlewares());
        self::assertSame($route, $route->middleware($middleware));
        self::assertSame([$middleware], $route->getMiddlewares());
        self::assertTrue($route->hasMiddlewares());
    }

    public function testRouterMatchesParameterizedRouteAndRunsMiddlewareInOrder(): void
    {
        $router = new Katya('/');
        $events = [];
        $routeMiddleware = new class($events) implements MiddlewareInterface {
            public function __construct(private array &$events) {}

            public function process(Request $request, callable $next): Response
            {
                $this->events[] = 'route-before';
                $response = $next($request);
                $this->events[] = 'route-after';
                return $response;
            }
        };
        $globalMiddleware = new class($events) implements MiddlewareInterface {
            public function __construct(private array &$events) {}

            public function process(Request $request, callable $next): Response
            {
                $this->events[] = 'global-before';
                $response = $next($request);
                $this->events[] = 'global-after';
                return $response;
            }
        };

        $router->middleware($globalMiddleware);
        $router->get('/users/{id:\\d+}', static function (Request $request): Response {
            return new Response($request->getAttribute('id'));
        })->middleware($routeMiddleware);

        $response = $router->run(self::request('GET', '/users/42/'));

        self::assertSame('42', self::responseBody($response));
        self::assertSame(['global-before', 'route-before', 'route-after', 'global-after'], $events);
    }

    public function testMiddlewareRunsInRegistrationOrderAcrossRouterGroupAndRoute(): void
    {
        $router = new Katya('/');
        $events = [];
        $middleware = static function (string $name) use (&$events): MiddlewareInterface {
            return new class($name, $events) implements MiddlewareInterface {
                public function __construct(private string $name, private array &$events) {}

                public function process(Request $request, callable $next): Response
                {
                    $this->events[] = $this->name . '-before';
                    $response = $next($request);
                    $this->events[] = $this->name . '-after';
                    return $response;
                }
            };
        };

        $router->middleware($middleware('global-1'))->middleware($middleware('global-2'));
        $router->group('/api', static function (Group $group) use ($middleware, &$events): void {
            $group->get('/items', static function () use (&$events): Response {
                $events[] = 'controller';
                return new Response('ok');
            })->middleware($middleware('route-1'))->middleware($middleware('route-2'));
        })->middleware($middleware('group-1'))->middleware($middleware('group-2'));

        $response = $router->run(self::request('GET', '/api/items'));

        self::assertSame('ok', self::responseBody($response));
        self::assertSame([
            'global-1-before', 'global-2-before',
            'group-1-before', 'group-2-before',
            'route-1-before', 'route-2-before', 'controller',
            'route-2-after', 'route-1-after',
            'group-2-after', 'group-1-after',
            'global-2-after', 'global-1-after',
        ], $events);
    }

    public function testGroupMiddlewareCanShortCircuitBeforeRouteMiddleware(): void
    {
        $router = new Katya('/');
        $events = [];
        $router->middleware(new class($events) implements MiddlewareInterface {
            public function __construct(private array &$events) {}

            public function process(Request $request, callable $next): Response
            {
                $this->events[] = 'global';
                return $next($request);
            }
        });
        $router->group('/api', static function (Group $group) use (&$events): void {
            $group->get('/items', static function () use (&$events): Response {
                $events[] = 'controller';
                return new Response('controller');
            })->middleware(new class($events) implements MiddlewareInterface {
                public function __construct(private array &$events) {}

                public function process(Request $request, callable $next): Response
                {
                    $this->events[] = 'route';
                    return $next($request);
                }
            });
        })->middleware(new class($events) implements MiddlewareInterface {
            public function __construct(private array &$events) {}

            public function process(Request $request, callable $next): Response
            {
                $this->events[] = 'group';
                return new Response('blocked', 403);
            }
        });

        $response = $router->run(self::request('GET', '/api/items'));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('blocked', self::responseBody($response));
        self::assertSame(['global', 'group'], $events);
    }

    public function testMiddlewareCanReturnWithoutCallingTheNextHandler(): void
    {
        $router = new Katya('/');
        $controllerCalled = false;
        $router->get('/protected', static function () use (&$controllerCalled): Response {
            $controllerCalled = true;
            return new Response('controller');
        })->middleware(new class implements MiddlewareInterface {
            public function process(Request $request, callable $next): Response
            {
                return new Response('blocked', 403);
            }
        });

        $response = $router->run(self::request('GET', '/protected'));

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('blocked', self::responseBody($response));
        self::assertFalse($controllerCalled);
    }

    public function testContainerResolvesGroupedControllerLazilyWithServicesAndRouteAttributes(): void
    {
        $calls = [];
        $instance = new ResolverTestController('container');
        $router = new Katya('/', container_resolver: static function (string $class) use (&$calls, $instance): object {
            $calls[] = $class;
            return $instance;
        });
        $router->setServices(new Services(['value' => static fn(): string => 'service']));
        $router->group('/api', static function (Group $group): void {
            $group->get('/items/{id}', [ResolverTestController::class, 'show']);
        });

        self::assertSame([], $calls);
        self::assertSame('container:42:service', self::responseBody($router->run(self::request('GET', '/api/items/42'))));
        self::assertSame([ResolverTestController::class], $calls);
    }

    public function testMiddlewareCanShortCircuitWithoutResolvingController(): void
    {
        $calls = 0;
        $router = new Katya('/', container_resolver: static function (string $class) use (&$calls): object {
            $calls++;
            return new $class();
        });
        $router->get('/blocked', [ResolverTestController::class, 'show'])
            ->middleware(new class implements MiddlewareInterface {
                public function process(Request $request, callable $next): Response
                {
                    return new Response('blocked');
                }
            });

        self::assertSame('blocked', self::responseBody($router->run(self::request('GET', '/blocked'))));
        self::assertSame(0, $calls);
    }

    public function testClassControllerIsConstructedWithoutResolverAndExistingCallablesStillWork(): void
    {
        $router = new Katya('/');
        $router->get('/instance/{id}', [ResolverTestController::class, 'show']);
        $router->get('/static', [ResolverTestController::class, 'staticAction']);
        $router->get('/object/{id}', [new ResolverTestController('existing'), 'show']);

        self::assertSame('default:123:none', self::responseBody($router->run(self::request('GET', '/instance/123'))));
        self::assertSame('static', self::responseBody($router->run(self::request('GET', '/static'))));
        self::assertSame('existing:456:none', self::responseBody($router->run(self::request('GET', '/object/456'))));
    }

    public function testResolverIsNotUsedForClosuresOrExistingObjects(): void
    {
        $router = new Katya('/', container_resolver: static function (string $class): object {
            throw new RuntimeException('Unexpected resolution');
        });
        $router->get('/closure', static fn(): Response => new Response('closure'));
        $router->get('/object/{id}', [new ResolverTestController('existing'), 'show']);

        self::assertSame('closure', self::responseBody($router->run(self::request('GET', '/closure'))));
        self::assertSame('existing:1:none', self::responseBody($router->run(self::request('GET', '/object/1'))));
    }

    public function testNamedResolverRetainsAutomaticBasePathDetection(): void
    {
        $oldScriptName = $_SERVER['SCRIPT_NAME'] ?? null;
        try {
            $_SERVER['SCRIPT_NAME'] = '/app/index.php';
            $router = new Katya(container_resolver: static fn(string $class): object => new $class('resolved'));
            $router->get('/{id}', [ResolverTestController::class, 'show']);

            self::assertSame('resolved:1:none', self::responseBody($router->run(self::request('GET', '/app/1'))));
        } finally {
            if ($oldScriptName === null) {
                unset($_SERVER['SCRIPT_NAME']);
            } else {
                $_SERVER['SCRIPT_NAME'] = $oldScriptName;
            }
        }
    }

    public function testResolverMustReturnAnObject(): void
    {
        $router = new Katya('/', container_resolver: static fn(string $class): string => $class);
        $router->get('/', [ResolverTestController::class, 'staticAction']);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Container resolver must return an object, got type string');
        $router->run(self::request('GET', '/'));
    }

    public function testResolverExceptionsArePropagated(): void
    {
        $router = new Katya('/', container_resolver: static function (string $class): object {
            throw new RuntimeException('Resolution failed');
        });
        $router->get('/', [ResolverTestController::class, 'show']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Resolution failed');
        $router->run(self::request('GET', '/'));
    }

    public function testMalformedControllerArrayIsRejectedAtRegistration(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new Katya('/'))->get('/', ['missing-method']);
    }

    public function testRouterAppliesBasePathAndEscapesLiteralRouteCharacters(): void
    {
        $router = new Katya('/app/');
        $router->get('/files/a.b', static fn(): Response => new Response('matched'));

        $response = $router->run(self::request('GET', '/app/files/a.b'));

        self::assertSame('matched', self::responseBody($response));
    }

    public function testRouterSupportsQuantifiersAndRejectsInvalidPatternsAtRegistration(): void
    {
        $router = new Katya('/');
        $router->get('/users/{id:\\d{2,4}}', static fn(Request $request): Response => new Response($request->getAttribute('id')));
        $router->get('/codes/{code:[^}]+}', static fn(Request $request): Response => new Response($request->getAttribute('code')));
        self::assertSame('42', self::responseBody($router->run(self::request('GET', '/users/42'))));
        self::assertSame('1234', self::responseBody($router->run(self::request('GET', '/users/1234'))));
        self::assertSame('abc', self::responseBody($router->run(self::request('GET', '/codes/abc'))));
        try {
            $router->run(self::request('GET', '/users/4'));
            self::fail('The quantifier must be enforced.');
        } catch (RouteNotFoundException) {
            self::assertTrue(true);
        }

        foreach (['/users/{user-id}', '/users/{id:(}', '/{id}/{id}'] as $path) {
            try {
                $router->get($path, static fn(): Response => new Response());
                self::fail('Invalid route patterns must be rejected during registration.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        self::assertSame('42', self::responseBody($router->run(self::request('GET', '/users/42'))));
    }

    public function testRouterReportsRegexMatchingErrors(): void
    {
        $oldLimit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.backtrack_limit', '100');
        try {
            $router = new Katya('/');
            $router->get('/test/{value:(a+)+}', static fn(): Response => new Response());

            $this->expectException(RuntimeException::class);
            $router->run(self::request('GET', '/test/' . str_repeat('a', 50) . 'c'));
        } finally {
            ini_set('pcre.backtrack_limit', $oldLimit);
        }
    }

    public function testRouterDecodesParametersWithoutChangingPathSegments(): void
    {
        $router = new Katya('/');
        $router->get('/files/{name}', static fn(Request $request): Response => new Response($request->getAttribute('name')));
        $router->get('/files/a/b', static fn(): Response => new Response('different route'));
        $router->get('/literal/100%', static fn(): Response => new Response('literal percent'));

        foreach ([
            '/files/a%2Fb' => 'a/b',
            '/files/a%2fb' => 'a/b',
            '/files/a%252Fb' => 'a%2Fb',
            '/files/100%25' => '100%',
            '/files/hello%20world' => 'hello world',
        ] as $uri => $expected) {
            self::assertSame($expected, self::responseBody($router->run(self::request('GET', $uri))));
        }
        self::assertSame('different route', self::responseBody($router->run(self::request('GET', '/files/a/b'))));
        self::assertSame('literal percent', self::responseBody($router->run(self::request('GET', '/literal/100%25'))));
    }

    public function testRouterDecodesAutomaticallyDetectedBasePath(): void
    {
        $oldScriptName = $_SERVER['SCRIPT_NAME'] ?? null;
        try {
            foreach (['/my app/index.php', '/my%20app/index.php'] as $scriptName) {
                $_SERVER['SCRIPT_NAME'] = $scriptName;
                $router = new Katya();
                $router->get('/home', static fn(): Response => new Response('matched'));
                self::assertSame('matched', self::responseBody($router->run(self::request('GET', '/my%20app/home'))));
            }
        } finally {
            if ($oldScriptName === null) {
                unset($_SERVER['SCRIPT_NAME']);
            } else {
                $_SERVER['SCRIPT_NAME'] = $oldScriptName;
            }
        }
    }

    public function testLiteralRoutesTakePriorityAndDynamicRoutesKeepRegistrationOrder(): void
    {
        $router = new Katya('/');
        $router->get('/users/{id}', static fn(): Response => new Response('first dynamic'));
        $router->get('/users/{name}', static fn(): Response => new Response('second dynamic'));
        $router->get('/users/new', static fn(): Response => new Response('literal'));

        self::assertSame('literal', self::responseBody($router->run(self::request('GET', '/users/new'))));
        self::assertSame('first dynamic', self::responseBody($router->run(self::request('GET', '/users/123'))));
    }

    public function testDynamicRouteBucketsPreserveOrderWithFallbackPatterns(): void
    {
        $fallbackFirst = new Katya('/');
        $fallbackFirst->get('/{slug}/fixed', static fn(): Response => new Response('fallback'));
        $fallbackFirst->get('/users/{id}', static fn(): Response => new Response('static segment'));

        self::assertSame(
            'fallback',
            self::responseBody($fallbackFirst->run(self::request('GET', '/users/fixed')))
        );

        $staticSegmentFirst = new Katya('/');
        $staticSegmentFirst->get('/users/{id}', static fn(): Response => new Response('static segment'));
        $staticSegmentFirst->get('/{slug}/fixed', static fn(): Response => new Response('fallback'));

        self::assertSame(
            'static segment',
            self::responseBody($staticSegmentFirst->run(self::request('GET', '/users/fixed')))
        );

        $regexWithSlash = new Katya('/');
        $regexWithSlash->get('/{path:.+}/fixed', static fn(): Response => new Response('regex fallback'));
        $regexWithSlash->get('/users/{id}', static fn(): Response => new Response('static segment'));

        self::assertSame(
            'regex fallback',
            self::responseBody($regexWithSlash->run(self::request('GET', '/users/fixed')))
        );

        $percentPrefix = new Katya('/');
        $percentPrefix->get('/literal%/{id}', static fn(Request $request): Response => new Response($request->getAttribute('id')));

        self::assertSame(
            '42',
            self::responseBody($percentPrefix->run(self::request('GET', '/literal%25/42')))
        );
    }

    public function testCachedMiddlewareStackInvalidatesAfterMiddlewareIsAdded(): void
    {
        $router = new Katya('/');
        $events = [];
        $route = $router->get('/cached', static fn(): Response => new Response('ok'));

        self::assertSame('ok', self::responseBody($router->run(self::request('GET', '/cached'))));

        $router->middleware(new class($events) implements MiddlewareInterface {
            public function __construct(private array &$events) {}

            public function process(Request $request, callable $next): Response
            {
                $this->events[] = 'global';
                return $next($request);
            }
        });
        self::assertSame('ok', self::responseBody($router->run(self::request('GET', '/cached'))));

        $route->middleware(new class($events) implements MiddlewareInterface {
            public function __construct(private array &$events) {}

            public function process(Request $request, callable $next): Response
            {
                $this->events[] = 'route';
                return $next($request);
            }
        });
        self::assertSame('ok', self::responseBody($router->run(self::request('GET', '/cached'))));
        self::assertSame(['global', 'global', 'route'], $events);
    }

    public function testRouteShortcutsAndMethodNormalization(): void
    {
        $router = new Katya('/');
        $routes = [
            $router->get('/get', static fn(): Response => new Response('get')),
            $router->head('/head', static fn(): Response => new Response('head')),
            $router->post('/post', static fn(): Response => new Response('post')),
            $router->put('/put', static fn(): Response => new Response('put')),
            $router->patch('/patch', static fn(): Response => new Response('patch')),
            $router->delete('/delete', static fn(): Response => new Response('delete')),
            $router->options('/options', static fn(): Response => new Response('options')),
        ];

        self::assertSame(['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'], array_map(
            static fn(Route $route): string => $route->getMethod(),
            $routes
        ));
        $customController = $router->route(' get ', '/custom', static fn(): Response => new Response('ok'))
            ->getController();
        self::assertSame('ok', self::responseBody($customController()));
    }

    public function testRouterRejectsUnsupportedMethodsAndDuplicateRoutes(): void
    {
        $router = new Katya('/');
        $this->expectException(UnsupportedRequestMethodException::class);
        $router->route('TRACE', '/', static fn(): Response => new Response());
    }

    public function testRouterRejectsDuplicateRoutesAtExecutionTime(): void
    {
        $router = new Katya('/');
        $controller = static fn(): Response => new Response();
        $router->get('/duplicate', $controller);
        $router->get('/duplicate', $controller);

        $this->expectException(DuplicityException::class);
        $router->run(self::request('GET', '/duplicate'));
    }

    public function testRouterMatchesHeadAndOptionsRoutes(): void
    {
        $router = new Katya('/');
        $router->head('/head', static fn(): Response => new Response('head'));
        $router->options('/options', static fn(): Response => new Response('options'));

        try {
            $router->run(self::request('GET', '/unknown'));
            self::fail('Expected an unmatched route to throw.');
        } catch (RouteNotFoundException) {
            self::assertTrue(true);
        }

        self::assertSame('head', self::responseBody($router->run(self::request('HEAD', '/head'))));
        self::assertSame('options', self::responseBody($router->run(self::request('OPTIONS', '/options'))));
    }

    public function testRouterRequiresControllersToReturnAResponse(): void
    {
        $router = new Katya('/');
        $router->get('/', static fn(): string => 'not a response');

        $this->expectException(UnexpectedValueException::class);
        $router->run(self::request('GET', '/'));
    }

    public function testRouterReturnsWelcomeResponseWhenNoRoutesAreRegistered(): void
    {
        $response = (new Katya('/'))->run(self::request('GET', '/'));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('No routes registered', self::responseBody($response));
    }

    public function testRouterProcessesEachGroupOnceAndAcceptsGroupsAddedLater(): void
    {
        $router = new Katya('/');
        $firstGroupRuns = 0;
        $router->group('/first', static function (Group $group) use (&$firstGroupRuns): void {
            $firstGroupRuns++;
            $group->get('/route', static fn(): Response => new Response('first'));
        });

        self::assertSame('first', self::responseBody($router->run(self::request('GET', '/first/route'))));
        self::assertSame('first', self::responseBody($router->run(self::request('GET', '/first/route'))));
        self::assertSame(1, $firstGroupRuns);

        $secondGroupRuns = 0;
        $router->group('/second', static function (Group $group) use (&$secondGroupRuns): void {
            $secondGroupRuns++;
            $group->get('/route', static fn(): Response => new Response('second'));
        });

        self::assertSame('second', self::responseBody($router->run(self::request('GET', '/second/route'))));
        self::assertSame(1, $secondGroupRuns);
    }

    public function testFailedGroupRegistrationCanBeRetriedWithoutDuplicateRoutes(): void
    {
        $router = new Katya('/');
        $attempt = 0;
        $router->group('/api', static function (Group $group) use (&$attempt, $router): void {
            $group->get('/ok', static fn(): Response => new Response('ok'));
            $group->get('/{id}', static fn(Request $request): Response => new Response($request->getAttribute('id')));
            $router->group('/nested', static function (Group $nested): void {
                $nested->get('/ok', static fn(): Response => new Response('nested'));
            });
            if (++$attempt === 1) {
                throw new RuntimeException('Transient setup error');
            }
        });

        try {
            $router->run(self::request('GET', '/api/ok'));
            self::fail('The group error must be propagated.');
        } catch (RuntimeException $exception) {
            self::assertSame('Transient setup error', $exception->getMessage());
        }

        self::assertSame('ok', self::responseBody($router->run(self::request('GET', '/api/ok'))));
        self::assertSame('123', self::responseBody($router->run(self::request('GET', '/api/123'))));
        self::assertSame('nested', self::responseBody($router->run(self::request('GET', '/nested/ok'))));
        self::assertSame(2, $attempt);
    }

    public function testRouterRechecksDuplicatesAfterRoutesAreAdded(): void
    {
        $router = new Katya('/');
        $router->get('/route', static fn(): Response => new Response('first'));
        $router->run(self::request('GET', '/route'));
        $router->get('/route', static fn(): Response => new Response('duplicate'));

        $this->expectException(DuplicityException::class);
        $router->run(self::request('GET', '/route'));
    }

    public function testGroupsApplyPrefixMiddlewareAndServices(): void
    {
        $router = new Katya('/');
        $services = new Services(['db' => static fn(): string => 'database']);
        $router->setServices($services);
        $middleware = new class implements MiddlewareInterface {
            public function process(Request $request, callable $next): Response
            {
                return $next($request->withAddedAttributes(['middleware' => 'ran']));
            }
        };
        $group = $router->group('/api', static function (Group $group): void {
            $group->get('/items', static function (Request $request, Services $services): Response {
                return new Response($request->getAttribute('middleware') . ':' . $services->db());
            });
        });
        $group->middleware($middleware);

        $response = $router->run(self::request('GET', '/api/items'));

        self::assertSame('ran:database', self::responseBody($response));
    }

    public function testGroupsExposeHeadAndOptionsShortcuts(): void
    {
        $router = new Katya('/');
        $router->group('/api', static function (Group $group): void {
            $group->head('/head', static fn(): Response => new Response('head'));
            $group->options('/options', static fn(): Response => new Response('options'));
        });

        self::assertSame('head', self::responseBody($router->run(self::request('HEAD', '/api/head'))));
        self::assertSame('options', self::responseBody($router->run(self::request('OPTIONS', '/api/options'))));
    }

    public function testGroupedRoutesReceiveAllServicesWithoutResolvingThem(): void
    {
        $router = new Katya('/');
        $calls = 0;
        $services = new Services([
            'first' => static function () use (&$calls): string {
                $calls++;
                return 'first';
            },
            'second' => static function () use (&$calls): string {
                $calls++;
                return 'second';
            },
        ]);
        $router->setServices($services);
        $router->group('/api', static function (Group $group) use ($services): void {
            $group->get('/items', static function (Request $request, Services $provided) use ($services): Response {
                self::assertSame($services, $provided);
                return new Response(implode(',', $provided->names()));
            });
        });

        $response = $router->run(self::request('GET', '/api/items'));

        self::assertSame('first,second', self::responseBody($response));
        self::assertSame(0, $calls);
    }

    public function testHaltCarriesItsResponse(): void
    {
        $response = new Response('halted');

        try {
            Katya::halt($response);
            self::fail('Expected the router to halt.');
        } catch (HaltException $exception) {
            self::assertSame($response, $exception->getResponse());
        }
    }

    private static function request(string $method, string $uri): Request
    {
        return new Request([], [], [
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $uri,
        ], [], [], []);
    }

    private static function responseBody(Response $response): string
    {
        $response->body->rewind();
        return $response->body->getContents();
    }
}

final class ResolverTestController
{
    public function __construct(private string $source = 'default') {}

    public function show(Request $request, ?Services $services = null): Response
    {
        return new Response($this->source . ':' . $request->getAttribute('id') . ':' . ($services?->value() ?? 'none'));
    }

    public static function staticAction(): Response
    {
        return new Response('static');
    }
}
