<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ConnexionController;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class ConnexionControllerTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var string */
    private $password;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/petcare_login_' . uniqid('', true) . '.sqlite';
        $this->password = 'SecurePassword-123';
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec('CREATE TABLE utilisateur (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            nom TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            hash_password TEXT NOT NULL,
            actif INTEGER NOT NULL
        )');
        $statement = $db->prepare(
            'INSERT INTO utilisateur (nom, email, hash_password, actif) VALUES (?, ?, ?, ?)'
        );
        $statement->execute([
            'Rakoto',
            'miora@example.test',
            password_hash($this->password, PASSWORD_DEFAULT),
            1,
        ]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testLoginRendersFormWithCsrfToken(): void
    {
        $storedToken = null;
        $session = $this->createSessionMock(null);
        $session->expects($this->once())
            ->method('set')
            ->with(
                'connexion_csrf_token',
                $this->callback(static function ($token) use (&$storedToken): bool {
                    $storedToken = $token;
                    return is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1;
                })
            );

        $app = $this->createAppMock(new Response());
        $app->expects($this->once())
            ->method('render')
            ->with('auth/login', $this->callback(static function (array $data) use (&$storedToken): bool {
                return $data['csrf_token'] === $storedToken
                    && $data['values']['email'] === ''
                    && $data['errors'] === [];
            }));

        $controller = new ConnexionController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $session
        );
        $controller->login();
        $this->assertIsString($storedToken);
    }

    public function testAuthenticateVerifiesHashRegeneratesSessionAndRedirects(): void
    {
        $token = str_repeat('a', 64);
        $app = $this->createAppMock(new Response(), [
            '_csrf_token' => $token,
            'email' => 'miora@example.test',
            'password' => $this->password,
        ]);
        $app->expects($this->once())
            ->method('redirect')
            ->with('/');

        $session = $this->createSessionMock($token);
        $session->expects($this->once())->method('regenerate')->with(true);
        $session->expects($this->once())->method('set')->with('auth_user_id', 1);
        $session->expects($this->once())->method('delete')->with('connexion_csrf_token');

        $controller = new ConnexionController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $session
        );
        $controller->authenticate();
    }

    public function testLogoutClearsSessionRegeneratesIdAndRedirects(): void
    {
        $token = str_repeat('f', 64);
        $app = $this->createAppMock(new Response(), ['_csrf_token' => $token]);
        $app->expects($this->once())->method('redirect')->with('/');
        $session = $this->createSessionMock($token);
        $session->expects($this->once())->method('clear');
        $session->expects($this->once())->method('regenerate')->with(true);
        $session->expects($this->once())->method('set')->with('deconnexion_effectuee', true);

        $controller = new ConnexionController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $session
        );
        $controller->logout();
    }

    public function testLogoutRejectsInvalidCsrfTokenWithoutChangingSession(): void
    {
        $response = new Response();
        $app = $this->createAppMock($response, ['_csrf_token' => 'invalid']);
        $app->expects($this->never())->method('redirect');
        $session = $this->createSessionMock(str_repeat('f', 64));
        $session->expects($this->never())->method('clear');
        $session->expects($this->never())->method('regenerate');

        $controller = new ConnexionController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $session
        );
        $controller->logout();

        $this->assertSame(403, $response->status());
    }

    public function testAuthenticateReturnsGenericErrorForWrongPassword(): void
    {
        $token = str_repeat('b', 64);
        $response = new Response();
        $app = $this->createAppMock($response, [
            '_csrf_token' => $token,
            'email' => 'miora@example.test',
            'password' => 'WrongPassword-123',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with('auth/login', $this->callback(static function (array $data): bool {
                return isset($data['errors']['form'])
                    && !isset($data['values']['password']);
            }));
        $session = $this->createSessionMock($token);
        $session->expects($this->never())->method('regenerate');
        $session->expects($this->never())->method('set');

        $controller = new ConnexionController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $session
        );
        $controller->authenticate();

        $this->assertSame(401, $response->status());
    }

    public function testAuthenticateRejectsInactiveAccount(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec('UPDATE utilisateur SET actif = 0 WHERE id = 1');
        $token = str_repeat('c', 64);
        $response = new Response();
        $app = $this->createAppMock($response, [
            '_csrf_token' => $token,
            'email' => 'miora@example.test',
            'password' => $this->password,
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with('auth/login', $this->callback(static function (array $data): bool {
                return isset($data['errors']['form']);
            }));
        $session = $this->createSessionMock($token);
        $session->expects($this->never())->method('regenerate');

        $controller = new ConnexionController($app, $db, $session);
        $controller->authenticate();

        $this->assertSame(401, $response->status());
    }

    public function testAuthenticateRejectsInvalidCsrfToken(): void
    {
        $response = new Response();
        $app = $this->createAppMock($response, [
            '_csrf_token' => 'invalid',
            'email' => 'miora@example.test',
            'password' => $this->password,
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with('auth/login', $this->callback(static function (array $data): bool {
                return isset($data['errors']['form']);
            }));
        $session = $this->createSessionMock(str_repeat('d', 64));
        $session->expects($this->never())->method('regenerate');

        $controller = new ConnexionController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $session
        );
        $controller->authenticate();

        $this->assertSame(403, $response->status());
    }

    public function testAuthenticateValidatesMissingCredentials(): void
    {
        $response = new Response();
        $app = $this->createAppMock($response, [
            '_csrf_token' => str_repeat('e', 64),
            'email' => '',
            'password' => '',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with('auth/login', $this->callback(static function (array $data): bool {
                return isset($data['errors']['email'], $data['errors']['password']);
            }));

        $controller = new ConnexionController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $this->createSessionMock(str_repeat('e', 64))
        );
        $controller->authenticate();

        $this->assertSame(422, $response->status());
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
        $session->method('get')->willReturn($token);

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
}
