<?php

declare(strict_types=1);

namespace Tests;

use InvalidArgumentException;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use rguezque\Contract\ConnectionInterface;
use rguezque\Contract\ModelInterface;
use rguezque\Database\Connection;
use rguezque\Database\DsnParser;
use rguezque\Database\ModelRepository;
use rguezque\Database\MysqliConnection;
use rguezque\Database\PDOConnection;
use rguezque\Database\Transaction;
use rguezque\Exception\MissingArgumentException;
use RuntimeException;
use stdClass;
use Throwable;

final class DatabaseTest extends TestCase
{
    protected function tearDown(): void
    {
        Connection::resetAutoConnection();
    }

    public function testDsnParserNormalizesDatabaseUrlAndPreservesPasswordWhitespace(): void
    {
        $params = (new DsnParser())->parse(
            'mysql://alice:p%20ass%20@db.example.test:3307/my%20database?charset=utf8&unix_socket=%2Ftmp%2Fmysql.sock'
        );

        self::assertSame([
            'driver' => 'pdomysql',
            'host' => 'db.example.test',
            'port' => 3307,
            'db_name' => 'my database',
            'charset' => 'utf8',
            'user' => 'alice',
            'password' => 'p ass ',
            'unix_socket' => '/tmp/mysql.sock',
        ], $params);
    }

    public function testDsnParserAcceptsDriverAliasesAndRejectsInvalidUrls(): void
    {
        self::assertSame('mysqli', (new DsnParser())->parse('mysqli://localhost/app')['driver']);
        $pdo_mysql = (new DsnParser())->parse('pdo_mysql://alice:secret@db.example.test:3307/app');
        self::assertSame('pdomysql', $pdo_mysql['driver']);
        self::assertSame('db.example.test', $pdo_mysql['host']);
        self::assertSame(3307, $pdo_mysql['port']);
        self::assertSame('app', $pdo_mysql['db_name']);

        foreach (['', 'postgres://localhost/app', 'mysql://bad;host/app', 'mysql://bad%20host/app'] as $url) {
            try {
                (new DsnParser())->parse($url);
                self::fail('Expected invalid DSNs to be rejected.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testDsnParserIgnoresSubsequentUrlsAndKeepsConstructorOptions(): void
    {
        $options = ['timeout' => 12];
        $parser = new DsnParser($options);

        $first = $parser->parse('mysql://first.example.test/first_app');
        $second = $parser->parse('mysqli://second.example.test/second_app');

        self::assertSame('pdomysql', $first['driver']);
        self::assertSame('first.example.test', $first['host']);
        self::assertSame('first_app', $first['db_name']);
        self::assertSame($options, $first['options']);
        self::assertSame($first, $second);
        self::assertSame($first, $parser->getParams());
    }

    public function testConnectionFactoryValidatesInputAndExposesDrivers(): void
    {
        self::assertSame(['pdomysql', 'mysqli'], Connection::getSupportedDrivers());

        try {
            Connection::create([]);
            self::fail('A driver is required.');
        } catch (MissingArgumentException) {
            self::assertTrue(true);
        }

        foreach ([
            ['driver' => 'postgres'],
            ['driver' => 'pdomysql', 'db_name' => 'bad name'],
            ['driver' => 'pdomysql', 'charset' => 'utf8;DROP'],
            ['driver' => 'pdomysql', 'host' => 'localhost;dbname=other'],
            ['driver' => 'mysqli', 'unix_socket' => '/tmp/mysql.sock', 'host' => 'db.example.test'],
            ['driver' => 'pdomysql', 'options' => 'invalid'],
        ] as $params) {
            try {
                Connection::create($params);
                self::fail('Expected invalid connection arguments to be rejected.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testConnectionCanCacheAnInjectedAutoConnection(): void
    {
        $connection = new class implements ConnectionInterface {};

        Connection::setAutoConnection($connection);

        self::assertSame($connection, Connection::autoConnect());
    }

    public function testTransactionReturnsCallbackResultAndRethrowsFailures(): void
    {
        $connection = new class implements ConnectionInterface {};
        $transaction = new Transaction($connection);

        self::assertSame('result', $transaction->transactional(
            static fn(ConnectionInterface $received): string => $received === $connection ? 'result' : 'wrong'
        ));

        $failure = new RuntimeException('transaction failed');
        try {
            $transaction->transactional(static function () use ($failure): never {
                throw $failure;
            });
            self::fail('The transaction must rethrow callback failures.');
        } catch (Throwable $exception) {
            self::assertSame($failure, $exception);
        }
    }

    public function testModelRepositoryCreatesAndSharesRegisteredModels(): void
    {
        $connection = new class implements ConnectionInterface {};
        $repository = new ModelRepository($connection, true);

        self::assertSame($repository, $repository->register(TestModel::class));
        self::assertTrue($repository->has('\\' . TestModel::class));
        self::assertSame([TestModel::class], $repository->getRegisteredModels());
        $model = $repository->get(TestModel::class);
        self::assertSame($model, $repository->get(TestModel::class));
        self::assertSame($connection, $model->connection);

        $repository->clearSharedInstances();
        self::assertNotSame($model, $repository->get(TestModel::class));
        $repository->unregister(TestModel::class);
        self::assertFalse($repository->has(TestModel::class));

        $this->expectException(RuntimeException::class);
        $repository->get(TestModel::class);
    }

    public function testModelRepositoryRejectsInvalidModelDefinitions(): void
    {
        $repository = new ModelRepository(new class implements ConnectionInterface {});
        foreach ([stdClass::class, InvalidTestModel::class, AbstractTestModel::class] as $class) {
            try {
                $repository->register($class);
                self::fail('Invalid model classes must not be registered.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testPdoAdapterValidatesIdentifiersBeforeConnecting(): void
    {
        $pdo = (new \ReflectionClass(PDOConnection::class))->newInstanceWithoutConstructor();
        try {
            $pdo->insert('invalid table', ['name' => 'test']);
            self::fail('PDO adapter must reject invalid table identifiers.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    public function testPdoSelectRejectsInvalidIdentifiersAndTypes(): void
    {
        $pdo = (new \ReflectionClass(PDOConnection::class))->newInstanceWithoutConstructor();
        $invalid_arguments = [
            ['', [], [], []],
            ['invalid table', [], [], []],
            ['users', [''], [], []],
            ['users', ['name, password'], [], []],
            ['users', [42], [], []],
            ['users', [], ['bad column' => 1], []],
            ['users', [], [0 => 1], []],
            ['users', [], ['id' => 1], ['unknown' => PDO::PARAM_INT]],
            ['users', [], ['id' => 1], ['id' => -1]],
        ];

        foreach ($invalid_arguments as [$table, $columns, $criteria, $types]) {
            try {
                $pdo->select($table, $columns, $criteria, $types);
                self::fail('Invalid select arguments must be rejected before preparing a statement.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testPdoSelectReturnsMatchingAssociativeRows(): void
    {
        $socket = getenv('KATYA_TEST_MYSQL_SOCKET');
        $database = getenv('KATYA_TEST_MYSQL_DATABASE');
        if ($socket === false || $database === false || !extension_loaded('pdo_mysql')) {
            self::markTestSkipped('Set KATYA_TEST_MYSQL_SOCKET and KATYA_TEST_MYSQL_DATABASE to run PDO MySQL tests.');
        }

        $pdo = new PDOConnection(
            $database,
            getenv('KATYA_TEST_MYSQL_USER') ?: 'root',
            getenv('KATYA_TEST_MYSQL_PASSWORD') ?: null,
            unix_socket: $socket,
            options: [
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_NUM,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $pdo->exec('CREATE TEMPORARY TABLE katya_select_test (id INT, name VARCHAR(100), active BOOLEAN, note VARCHAR(100))');
        $pdo->insert('katya_select_test', ['id' => 1, 'name' => "O'Reilly", 'active' => true, 'note' => null]);
        $pdo->insert('katya_select_test', ['id' => 2, 'name' => 'Other', 'active' => false, 'note' => 'present']);

        $all = $pdo->select('katya_select_test');
        self::assertCount(2, $all);
        self::assertEqualsCanonicalizing([1, 2], array_column($all, 'id'));
        self::assertArrayHasKey('name', $all[0]);
        self::assertArrayHasKey('active', $all[0]);
        self::assertArrayHasKey('note', $all[0]);
        self::assertSame(
            [['name' => "O'Reilly"]],
            $pdo->select('katya_select_test', ['name'], ['name' => "O'Reilly", 'note' => null])
        );
        self::assertSame(
            [['name' => "O'Reilly"]],
            $pdo->select(
                'katya_select_test',
                ['name'],
                ['id' => 1, 'note' => null, 'active' => true],
                ['id' => PDO::PARAM_INT, 'active' => PDO::PARAM_BOOL]
            )
        );
        self::assertSame([], $pdo->select('katya_select_test', [], ['name' => "' OR 1=1 -- "]));
        self::assertSame(
            [['id' => 1], ['id' => 2]],
            $pdo->select('katya_select_test', ['id'], options: ['order_by' => 'id'])
        );
        self::assertSame(
            [['id' => 2], ['id' => 1]],
            $pdo->select('katya_select_test', ['id'], options: ['order_by' => 'id', 'direction' => 'desc'])
        );
        self::assertSame(
            [['name' => 'Other']],
            $pdo->select('katya_select_test', ['name'], [], [], ['order_by' => 'id', 'direction' => 'DESC', 'limit' => 1])
        );
        self::assertSame(
            [['id' => 1]],
            $pdo->select('katya_select_test', ['id'], ['active' => true], options: ['order_by' => 'id', 'limit' => 1])
        );
        self::assertSame([], $pdo->select('katya_select_test', options: ['limit' => 0]));
        self::assertCount(1, $pdo->select('katya_select_test', options: ['limit' => 1]));
        self::assertCount(2, $pdo->select('katya_select_test', options: ['order_by' => null, 'limit' => null]));
        self::assertCount(2, $pdo->select('katya_select_test', options: []));

        $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, true);
        self::assertSame(
            [['id' => 1]],
            $pdo->select('katya_select_test', ['id'], ['active' => true], options: ['order_by' => 'id', 'limit' => 1])
        );

        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        $this->expectException(RuntimeException::class);
        $pdo->select('katya_select_missing');
    }

    public function testPdoSelectRejectsInvalidOrderingAndLimit(): void
    {
        $pdo = (new \ReflectionClass(PDOConnection::class))->newInstanceWithoutConstructor();
        $invalid_options = [
            ['order_by' => ''],
            ['order_by' => 'id DESC'],
            ['order_by' => 123],
            ['order_by' => 'id', 'direction' => 'DESC; DROP TABLE users'],
            ['direction' => 'DESC'],
            ['direction' => null],
            ['direction' => []],
            ['limit' => -1],
            ['limit' => '1'],
            ['limit' => 1.5],
            ['limt' => 1],
            [0 => 'id'],
        ];

        foreach ($invalid_options as $options) {
            try {
                $pdo->select('users', options: $options);
                self::fail('Invalid ordering or limit must be rejected before preparing a statement.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testPdoAdapterAcceptsUnixSocketPathsAndRejectsDsnSeparators(): void
    {
        if (!extension_loaded('pdo_mysql')) {
            self::markTestSkipped('PDO MySQL driver is not installed.');
        }

        try {
            new PDOConnection(
                'app',
                host: 'localhost',
                unix_socket: '/tmp/katya-router-missing.sock'
            );
        } catch (PDOException) {
            self::assertTrue(true);
        }

        try {
            new PDOConnection('app', host: 'localhost;dbname=other');
            self::fail('PDO DSN separators in the host must be rejected.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    public function testMysqliAdapterValidatesIdentifiersBeforeConnecting(): void
    {
        if (!extension_loaded('mysqli')) {
            self::markTestSkipped('MySQLi extension is not installed.');
        }
        $mysqli = (new \ReflectionClass(MysqliConnection::class))->newInstanceWithoutConstructor();
        try {
            $mysqli->insert('invalid table', ['name' => 'test']);
            self::fail('MySQLi adapter must reject invalid table identifiers.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
    }

    public function testMysqliSelectRejectsInvalidIdentifiersAndTypes(): void
    {
        if (!extension_loaded('mysqli')) {
            self::markTestSkipped('MySQLi extension is not installed.');
        }

        $mysqli = (new \ReflectionClass(MysqliConnection::class))->newInstanceWithoutConstructor();
        $invalid_arguments = [
            ['', [], [], []],
            ['invalid table', [], [], []],
            ['users', [''], [], []],
            ['users', ['name, password'], [], []],
            ['users', [42], [], []],
            ['users', [], ['bad column' => 1], []],
            ['users', [], [0 => 1], []],
            ['users', [], ['id' => 1], ['unknown' => MysqliConnection::PARAM_INT]],
            ['users', [], ['id' => 1], ['id' => 'invalid']],
        ];

        foreach ($invalid_arguments as [$table, $columns, $criteria, $types]) {
            try {
                $mysqli->select($table, $columns, $criteria, $types);
                self::fail('Invalid select arguments must be rejected before preparing a statement.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testMysqliSelectRejectsInvalidOrderingAndLimit(): void
    {
        if (!extension_loaded('mysqli')) {
            self::markTestSkipped('MySQLi extension is not installed.');
        }

        $mysqli = (new \ReflectionClass(MysqliConnection::class))->newInstanceWithoutConstructor();
        $invalid_options = [
            ['order_by' => ''],
            ['order_by' => 'id DESC'],
            ['order_by' => 123],
            ['order_by' => 'id', 'direction' => 'DESC; DROP TABLE users'],
            ['direction' => 'DESC'],
            ['direction' => null],
            ['direction' => []],
            ['limit' => -1],
            ['limit' => '1'],
            ['limit' => 1.5],
            ['limt' => 1],
            [0 => 'id'],
        ];

        foreach ($invalid_options as $options) {
            try {
                $mysqli->select('users', options: $options);
                self::fail('Invalid ordering or limit must be rejected before preparing a statement.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testMysqliSelectReturnsMatchingAssociativeRows(): void
    {
        $socket = getenv('KATYA_TEST_MYSQL_SOCKET');
        $database = getenv('KATYA_TEST_MYSQL_DATABASE');
        if ($socket === false || $database === false || !extension_loaded('mysqli')) {
            self::markTestSkipped('Set KATYA_TEST_MYSQL_SOCKET and KATYA_TEST_MYSQL_DATABASE to run MySQLi tests.');
        }

        $mysqli = new MysqliConnection(
            $database,
            getenv('KATYA_TEST_MYSQL_USER') ?: 'root',
            getenv('KATYA_TEST_MYSQL_PASSWORD') ?: null,
            unix_socket: $socket
        );
        $mysqli->query('CREATE TEMPORARY TABLE katya_select_test (id INT, name VARCHAR(100), active BOOLEAN, note VARCHAR(100), payload LONGBLOB, `limit` INT)');
        $blob = str_repeat("a\0b", 4000);
        $mysqli->insert(
            'katya_select_test',
            ['id' => 1, 'name' => "O'Reilly", 'active' => true, 'note' => null, 'payload' => $blob, 'limit' => 3],
            ['payload' => MysqliConnection::PARAM_BLOB]
        );
        $mysqli->insert('katya_select_test', ['id' => 2, 'name' => 'Other', 'active' => false, 'note' => 'present']);

        $all = $mysqli->select('katya_select_test');
        self::assertCount(2, $all);
        self::assertEqualsCanonicalizing([1, 2], array_column($all, 'id'));
        self::assertArrayHasKey('name', $all[0]);
        self::assertArrayHasKey('active', $all[0]);
        self::assertArrayHasKey('note', $all[0]);
        self::assertSame(
            [['payload' => $blob, 'note' => null]],
            $mysqli->select('katya_select_test', ['payload', 'note'], ['note' => null])
        );
        self::assertSame(
            [['name' => "O'Reilly"]],
            $mysqli->select('katya_select_test', ['name'], ['name' => "O'Reilly", 'note' => null])
        );
        self::assertSame(
            [['name' => "O'Reilly"]],
            $mysqli->select(
                'katya_select_test',
                ['name'],
                ['id' => 1, 'note' => null, 'active' => true, 'payload' => $blob, 'limit' => 3],
                ['id' => MysqliConnection::PARAM_INT, 'payload' => MysqliConnection::PARAM_BLOB],
                ['order_by' => 'id', 'limit' => 1]
            )
        );
        self::assertSame([], $mysqli->select('katya_select_test', [], ['name' => "' OR 1=1 -- "]));
        self::assertSame(
            [['id' => 1], ['id' => 2]],
            $mysqli->select('katya_select_test', ['id'], options: ['order_by' => 'id'])
        );
        self::assertSame(
            [['id' => 2], ['id' => 1]],
            $mysqli->select('katya_select_test', ['id'], options: ['order_by' => 'id', 'direction' => 'desc'])
        );
        self::assertSame(
            [['name' => 'Other']],
            $mysqli->select('katya_select_test', ['name'], [], [], ['order_by' => 'id', 'direction' => 'DESC', 'limit' => 1])
        );
        self::assertSame(
            [['id' => 1]],
            $mysqli->select('katya_select_test', ['id'], ['active' => true], options: ['order_by' => 'id', 'limit' => 1])
        );
        self::assertSame([], $mysqli->select('katya_select_test', options: ['limit' => 0]));
        self::assertCount(1, $mysqli->select('katya_select_test', options: ['limit' => 1]));
        self::assertCount(2, $mysqli->select('katya_select_test', options: ['order_by' => null, 'limit' => null]));
        self::assertCount(2, $mysqli->select('katya_select_test', options: []));

        self::assertSame(1, $mysqli->update('katya_select_test', ['name' => 'Updated'], ['id' => 2]));
        self::assertSame([['name' => 'Updated']], $mysqli->select('katya_select_test', ['name'], ['id' => 2]));
        self::assertSame(1, $mysqli->delete('katya_select_test', ['id' => 2]));
        self::assertCount(1, $mysqli->select('katya_select_test'));

        $report_mode = (new \mysqli_driver())->report_mode;
        try {
            mysqli_report(MYSQLI_REPORT_OFF);
            $this->expectException(RuntimeException::class);
            $mysqli->select('katya_select_missing');
        } finally {
            mysqli_report($report_mode);
        }
    }

    public function testMysqliCommitRejectsATransactionEndedBeforeCallbackCompletion(): void
    {
        $mysqli = (new \ReflectionClass(MysqliConnection::class))->newInstanceWithoutConstructor();
        $commit = new \ReflectionMethod(MysqliConnection::class, 'commitThis');

        $this->expectException(\LogicException::class);
        $commit->invoke($mysqli);
    }
}

final class TestModel implements ModelInterface
{
    public function __construct(public ConnectionInterface $connection) {}
}

final class InvalidTestModel {}

abstract class AbstractTestModel implements ModelInterface
{
    public function __construct(ConnectionInterface $connection) {}
}
