<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ClientController;
use App\Model\Client;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\Engine;
use flight\net\Response;
use PHPUnit\Framework\TestCase;

class ClientControllerTest extends TestCase
{
    /** @var string */
    private $dbPath;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/petcare_clients_' . uniqid('', true) . '.sqlite';
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec(
            'CREATE TABLE client (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                prenom TEXT,
                email TEXT,
                telephone TEXT,
                adresse TEXT,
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

    public function testShowRendersCustom404AndSetsNotFoundStatusForMissingClient(): void
    {
        $response = new Response();
        $app = $this->createAppMock($response);
        $app->expects($this->once())
            ->method('render')
            ->with('errors/404', ['identifier' => 999]);

        $controller = new ClientController($app, DatabaseFactory::create($this->databaseConfig()));
        $controller->show(999);

        $this->assertSame(404, $response->status());
    }

    public function testShowRendersFoundClient(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec("INSERT INTO client (nom, prenom) VALUES ('Rakoto', 'Miora')");

        $app = $this->createAppMock(new Response());
        $app->expects($this->once())
            ->method('render')
            ->with('clients/show', $this->callback(static function (array $data): bool {
                return isset($data['client'])
                    && $data['client'] instanceof Client
                    && $data['client']->id === 1
                    && $data['client']->nom === 'Rakoto';
            }));

        $controller = new ClientController($app, $db);
        $controller->show(1);
    }

    /**
     * @return Engine&\PHPUnit\Framework\MockObject\MockObject
     */
    private function createAppMock(Response $response): Engine
    {
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'response'])
            ->getMock();
        $app->method('response')->willReturn($response);

        return $app;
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
