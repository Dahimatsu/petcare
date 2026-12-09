<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\RouteAuthorizationMiddleware;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\Engine;
use flight\net\Request;
use flight\Session;
use PHPUnit\Framework\TestCase;

class RouteAuthorizationMiddlewareTest extends TestCase
{
    /** @var string */
    private $dbPath;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/petcare_route_roles_' . uniqid('', true) . '.sqlite';
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec('CREATE TABLE role (id INTEGER PRIMARY KEY, libelle TEXT NOT NULL)');
        $db->exec('CREATE TABLE utilisateur (
            id INTEGER PRIMARY KEY,
            id_role INTEGER NOT NULL,
            actif INTEGER NOT NULL
        )');
        $db->exec("INSERT INTO role (id, libelle) VALUES
            (1, 'Administrateur'),
            (2, 'Gestionnaire'),
            (3, 'Utilisateur'),
            (4, 'Visiteur')");
        $db->exec('INSERT INTO utilisateur (id, id_role, actif) VALUES
            (1, 1, 1),
            (2, 2, 1),
            (3, 3, 1),
            (4, 4, 1),
            (5, 1, 0)');
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testExplicitRoutePoliciesForEveryRole(): void
    {
        $cases = [
            ['GET', '/', null, true],
            ['GET', '/connexion/', null, true],
            ['POST', '/connexion', null, true],
            ['GET', '/inscription', 4, true],
            ['POST', '/inscription', null, true],
            ['GET', '/inscription/confirmation', null, true],
            ['GET', '/posts', null, true],
            ['GET', '/posts/12', 4, true],
            ['GET', '/api/posts', null, true],
            ['GET', '/api/posts/12', 3, true],
            ['POST', '/deconnexion', null, false],
            ['POST', '/deconnexion', 1, true],
            ['GET', '/clients', null, false],
            ['GET', '/clients/create', 3, false],
            ['POST', '/clients/create', 4, false],
            ['GET', '/clients/12', 2, true],
            ['GET', '/clients/12/edit', 1, true],
            ['POST', '/clients/12/edit', 2, true],
            ['GET', '/clients/12/delete', 3, false],
            ['POST', '/clients/12/delete', 1, true],
            ['GET', '/clients/12/unknown', 1, false],
            ['DELETE', '/clients/12', 1, false],
            ['GET', '/unlisted', 1, false],
            ['GET', '/clients', 5, false],
        ];

        foreach ($cases as [$method, $path, $userId, $expected]) {
            $request = new Request();
            $request->method = $method;
            $request->url = $path;

            $app = $this->getMockBuilder(Engine::class)
                ->disableOriginalConstructor()
                ->addMethods(['request'])
                ->getMock();
            $app->method('request')->willReturn($request);

            $session = $this->getMockBuilder(Session::class)
                ->disableOriginalConstructor()
                ->getMock();
            $session->method('get')->with('auth_user_id')->willReturn($userId);

            $middleware = new RouteAuthorizationMiddleware(
                $app,
                DatabaseFactory::create($this->databaseConfig()),
                $session
            );

            $this->assertSame(
                $expected,
                $middleware->before([]),
                $method . ' ' . $path . ' for user ' . var_export($userId, true)
            );
        }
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
