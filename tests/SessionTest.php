<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use rguezque\Session;
use RuntimeException;

final class SessionTest extends TestCase
{
    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public function testSessionNamespacesAndSessionDataOperations(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        Session::configure('KatyaPhpUnit', ['use_cookies' => 0]);
        $session = Session::withNamespace(' phpunit ');
        self::assertSame($session, Session::withNamespace('phpunit'));
        self::assertSame('phpunit', $session->getNamespace());
        self::assertTrue(Session::hasInstance('phpunit'));
        self::assertSame(Session::withDefault(), Session::withNamespace(Session::DEFAULT_NAMESPACE));

        $session->start();
        self::assertTrue($session->started());
        self::assertFalse($session->disabled());
        self::assertSame('1', ini_get('session.use_strict_mode'));
        $cookieParams = session_get_cookie_params();
        self::assertTrue($cookieParams['httponly']);
        self::assertSame('Strict', $cookieParams['samesite']);
        $session->set('name', 'Ada');
        $session->set('nullable', null);
        self::assertSame('Ada', $session->get('name'));
        self::assertSame('fallback', $session->get('missing', 'fallback'));
        self::assertTrue($session->has('nullable'));
        self::assertFalse($session->valid('nullable'));
        self::assertSame(['name' => 'Ada', 'nullable' => null], $session->all());
        self::assertSame(2, count($session));

        $session->name = 'Grace';
        self::assertSame('Grace', $session->name);
        self::assertTrue(isset($session->name));
        unset($session->name);
        self::assertFalse(isset($session->name));

        $session->remove('nullable');
        self::assertSame([], $session->all());
        $session->clear();
        self::assertSame([], $session->all());
        $session->save();
        self::assertFalse($session->started());
        self::assertFalse($session->destroy());
    }

    public function testValidRejectsEmptyValues(): void
    {
        Session::configure('KatyaValidTest', ['use_cookies' => 0]);
        $session = Session::withNamespace('valid-test');

        foreach ([
            'empty-string' => '',
            'zero' => 0,
            'false' => false,
            'zero-string' => '0',
            'null' => null,
        ] as $key => $value) {
            $session->set($key, $value);
            self::assertFalse($session->valid($key));
        }

        $session->set('non-empty', 'value');
        self::assertTrue($session->valid('non-empty'));
        $session->destroy();
    }

    public function testSessionRejectsInvalidNamespaceAndSessionName(): void
    {
        try {
            Session::withNamespace(' ');
            self::fail('An empty namespace must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        Session::configure('invalid-name');
    }

    public function testHasInstanceChecksForRegisteredNamespaces(): void
    {
        self::assertFalse(Session::hasInstance('exists-test'));

        Session::withNamespace('exists-test');

        self::assertTrue(Session::hasInstance('exists-test'));
        self::assertTrue(Session::exists('exists-test'));
    }

    public function testConfiguringAnActiveSessionIsRejected(): void
    {
        Session::configure('KatyaActiveTest', ['use_cookies' => 0]);
        $session = Session::withNamespace('active-test');
        $session->start();

        try {
            Session::configure('AnotherName');
            self::fail('Active sessions cannot be reconfigured.');
        } catch (RuntimeException) {
            self::assertTrue(true);
        } finally {
            self::assertTrue($session->destroy());
        }
    }

    public function testReadAndCloseCannotBeEnabledForWritableSessions(): void
    {
        Session::configure('KatyaWritable', ['use_cookies' => 0, 'read_and_close' => false]);

        try {
            Session::configure('OtherSession', ['read_and_close' => true]);
            self::fail('read_and_close must not be enabled.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('read_and_close', $exception->getMessage());
        }

        $session = Session::withNamespace('writable');
        $session->set('key', 'value');
        self::assertSame('KatyaWritable', session_name());
        $session->save();
        self::assertSame('value', $session->get('key'));
        $session->destroy();
    }

    public function testRegenerationRequiresAnActiveSession(): void
    {
        Session::configure('KatyaRegenerate', ['use_cookies' => 0]);
        $session = Session::withNamespace('regenerate');

        try {
            $session->regenerateId();
            self::fail('An inactive session cannot be regenerated.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('inactive session', $exception->getMessage());
        }

        $session->set('key', 'value');
        $oldId = session_id();
        $session->regenerateId();
        self::assertNotSame($oldId, session_id());
        self::assertSame('value', $session->get('key'));
        $session->destroy();
    }

    public function testSecureCookieCanBeExplicitlyConfigured(): void
    {
        Session::configure('KatyaSecure', ['use_cookies' => 0, 'cookie_secure' => true]);
        $session = Session::withNamespace('secure');
        $session->start();

        self::assertTrue(session_get_cookie_params()['secure']);
        $session->destroy();
    }

    public function testInvalidNamespaceDataIsRejectedByAllOperations(): void
    {
        Session::configure('KatyaInvalidData', ['use_cookies' => 0]);
        $session = Session::withNamespace('invalid-data');
        $session->start();

        $operations = [
            fn() => $session->set('key', 'value'),
            fn() => $session->get('key', 'fallback'),
            fn() => $session->all(),
            fn() => $session->has('key'),
            fn() => $session->valid('key'),
            fn() => $session->count(),
            fn() => $session->remove('key'),
            fn() => $session->clear(),
        ];

        foreach ([null, 'invalid', 42] as $invalidData) {
            $_SESSION['invalid-data'] = $invalidData;
            foreach ($operations as $operation) {
                try {
                    $operation();
                    self::fail('Invalid namespace data must be rejected.');
                } catch (RuntimeException $exception) {
                    self::assertStringContainsString('must contain an array', $exception->getMessage());
                    self::assertSame($invalidData, $_SESSION['invalid-data']);
                }
            }
        }

        $session->destroy();
    }
}
