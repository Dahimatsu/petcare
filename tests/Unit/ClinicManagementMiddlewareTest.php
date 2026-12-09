<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\ClinicManagementMiddleware;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\Session;
use PHPUnit\Framework\TestCase;

class ClinicManagementMiddlewareTest extends TestCase
{
    /** @var string */
    private $dbPath;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/petcare_roles_' . uniqid('', true) . '.sqlite';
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

    public function testAllowsOnlyActiveManagersAndAdministrators(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());

        foreach ([1, 2] as $userId) {
            $middleware = new ClinicManagementMiddleware($db, $this->createSession($userId));
            $this->assertTrue($middleware->before([]));
        }
    }

    public function testRejectsOtherRolesInactiveAccountsAndMissingSession(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());

        foreach ([3, 4, 5, null] as $userId) {
            $middleware = new ClinicManagementMiddleware($db, $this->createSession($userId));
            $this->assertFalse($middleware->before([]));
        }
    }

    /**
     * @return Session&\PHPUnit\Framework\MockObject\MockObject
     */
    private function createSession(?int $userId): Session
    {
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->getMock();
        $session->method('get')->with('auth_user_id')->willReturn($userId);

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
