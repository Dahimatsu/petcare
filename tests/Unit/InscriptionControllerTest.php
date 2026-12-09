<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\InscriptionController;
use App\Model\Utilisateur;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class InscriptionControllerTest extends TestCase
{
    /** @var string */
    private $dbPath;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/petcare_registration_' . uniqid('', true) . '.sqlite';
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec('CREATE TABLE role (id INTEGER PRIMARY KEY AUTOINCREMENT, libelle TEXT NOT NULL UNIQUE)');
        $db->exec("INSERT INTO role (libelle) VALUES ('Visiteur')");
        $db->exec(
            'CREATE TABLE utilisateur (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                prenom TEXT,
                email TEXT NOT NULL UNIQUE,
                telephone TEXT UNIQUE,
                hash_password TEXT NOT NULL,
                id_role INTEGER NOT NULL REFERENCES role(id),
                id_fonction INTEGER,
                actif INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
            )'
        );
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testRegisterRendersFormWithCsrfToken(): void
    {
        $storedToken = null;
        $session = $this->createSessionMock(null);
        $session->expects($this->once())
            ->method('set')
            ->with(
                'inscription_csrf_token',
                $this->callback(static function ($token) use (&$storedToken): bool {
                    $storedToken = $token;
                    return is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1;
                })
            );

        $app = $this->createAppMock(new Response());
        $app->expects($this->once())
            ->method('render')
            ->with('auth/register', $this->callback(static function (array $data) use (&$storedToken): bool {
                return $data['csrf_token'] === $storedToken
                    && $data['values']['nom'] === ''
                    && $data['errors'] === [];
            }));

        $controller = new InscriptionController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $session
        );
        $controller->register();
        $this->assertIsString($storedToken);
    }

    public function testStoreCreatesInactiveVisitorWithHashedPassword(): void
    {
        $token = str_repeat('b', 64);
        $password = 'SecurePassword-123';
        $db = DatabaseFactory::create($this->databaseConfig());
        $app = $this->createAppMock(new Response(), [
            '_csrf_token' => $token,
            'nom' => ' Rakoto ',
            'prenom' => ' Miora ',
            'email' => 'miora@example.test',
            'telephone' => '0340000000',
            'password' => $password,
            'password_confirmation' => $password,
        ]);
        $app->expects($this->once())
            ->method('redirect')
            ->with('/inscription/confirmation');
        $session = $this->createSessionMock($token);
        $session->expects($this->once())
            ->method('delete')
            ->with('inscription_csrf_token');
        $session->expects($this->once())
            ->method('set')
            ->with('inscription_en_attente', true);

        $controller = new InscriptionController($app, $db, $session);
        $controller->store();

        $user = new Utilisateur($db);
        $user->find(1);
        $this->assertTrue($user->isHydrated());
        $this->assertSame('Rakoto', $user->nom);
        $this->assertSame('Miora', $user->prenom);
        $this->assertSame('miora@example.test', $user->email);
        $this->assertSame(1, $user->id_role);
        $this->assertSame(0, $user->actif);
        $this->assertNotSame($password, $user->hash_password);
        $this->assertTrue(password_verify($password, $user->hash_password));
    }

    public function testStoreRejectsInvalidInputAndDoesNotCreateUser(): void
    {
        $token = str_repeat('c', 64);
        $response = new Response();
        $app = $this->createAppMock($response, [
            '_csrf_token' => $token,
            'nom' => ' ',
            'email' => 'invalid',
            'password' => 'short',
            'password_confirmation' => 'different',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with('auth/register', $this->callback(static function (array $data): bool {
                return isset(
                    $data['errors']['nom'],
                    $data['errors']['email'],
                    $data['errors']['password']
                ) && !isset($data['values']['password']);
            }));

        $controller = new InscriptionController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $this->createSessionMock($token)
        );
        $controller->store();

        $this->assertSame(422, $response->status());
        $this->assertSame(0, (int) $this->fetchScalar(
            DatabaseFactory::create($this->databaseConfig()),
            'SELECT COUNT(*) FROM utilisateur'
        ));
    }

    public function testStoreRejectsDuplicateEmail(): void
    {
        $token = str_repeat('d', 64);
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec(
            "INSERT INTO utilisateur (nom, email, hash_password, id_role) "
            . "VALUES ('Existing', 'existing@example.test', 'hash', 1)"
        );
        $response = new Response();
        $app = $this->createAppMock($response, [
            '_csrf_token' => $token,
            'nom' => 'New user',
            'email' => 'existing@example.test',
            'password' => 'SecurePassword-123',
            'password_confirmation' => 'SecurePassword-123',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with('auth/register', $this->callback(static function (array $data): bool {
                return isset($data['errors']['email']);
            }));

        $controller = new InscriptionController($app, $db, $this->createSessionMock($token));
        $controller->store();

        $this->assertSame(422, $response->status());
        $this->assertSame(1, (int) $this->fetchScalar($db, 'SELECT COUNT(*) FROM utilisateur'));
    }

    public function testStoreRejectsInvalidCsrfToken(): void
    {
        $token = str_repeat('e', 64);
        $response = new Response();
        $app = $this->createAppMock($response, [
            '_csrf_token' => 'invalid',
            'nom' => 'Rakoto',
            'email' => 'r@example.test',
            'password' => 'SecurePassword-123',
            'password_confirmation' => 'SecurePassword-123',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with('auth/register', $this->callback(static function (array $data): bool {
                return isset($data['errors']['form']);
            }));

        $controller = new InscriptionController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $this->createSessionMock($token)
        );
        $controller->store();

        $this->assertSame(403, $response->status());
    }

    public function testStoreFailsExplicitlyWhenVisitorRoleIsMissing(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec('DELETE FROM role');
        $token = str_repeat('f', 64);
        $app = $this->createAppMock(new Response(), [
            '_csrf_token' => $token,
            'nom' => 'Rakoto',
            'email' => 'r@example.test',
            'password' => 'SecurePassword-123',
            'password_confirmation' => 'SecurePassword-123',
        ]);

        $controller = new InscriptionController($app, $db, $this->createSessionMock($token));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Le rôle Visiteur est introuvable');
        $controller->store();
    }

    /**
     * @return Engine&\PHPUnit\Framework\MockObject\MockObject
     * @param array<string,mixed> $postData
     */
    private function createAppMock(Response $response, array $postData = []): Engine
    {
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'response', 'request', 'redirect'])
            ->getMock();
        $app->method('response')->willReturn($response);
        $request = new Request();
        $request->data = new Collection($postData);
        $app->method('request')->willReturn($request);

        return $app;
    }

    /**
     * @return Session&\PHPUnit\Framework\MockObject\MockObject
     */
    private function createSessionMock(?string $token): Session
    {
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->getMock();
        $session->method('get')->willReturnCallback(
            static function (string $key, $default = null) use ($token) {
                if ($key === 'inscription_csrf_token') {
                    return $token;
                }

                return $default;
            }
        );

        return $session;
    }

    private function databaseConfig(): Config
    {
        return new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->dbPath,
            ],
        ]);
    }

    /**
     * @return mixed
     */
    private function fetchScalar(\flight\database\SimplePdo $db, string $sql)
    {
        $statement = $db->query($sql);
        if ($statement === false) {
            throw new RuntimeException('Unable to run scalar query: ' . $sql);
        }

        return $statement->fetchColumn();
    }
}
