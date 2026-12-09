<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ClientController;
use App\Model\Client;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\Engine;
use flight\net\Request;
use flight\net\Response;
use flight\Session;
use flight\util\Collection;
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
        $db->exec('CREATE TABLE patient (id INTEGER PRIMARY KEY, id_client INTEGER NOT NULL REFERENCES client(id))');
        $db->exec('CREATE TABLE commande (id INTEGER PRIMARY KEY, id_client INTEGER NOT NULL REFERENCES client(id))');
        $db->exec('CREATE TABLE facture (id INTEGER PRIMARY KEY, id_client INTEGER NOT NULL REFERENCES client(id))');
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

        $controller = new ClientController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $this->createSessionMock(null)
        );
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

        $controller = new ClientController($app, $db, $this->createSessionMock(null));
        $controller->show(1);
    }

    public function testCreateRendersFormWithSessionCsrfToken(): void
    {
        $tokenWasStored = false;
        $session = $this->createSessionMock(null);
        $session->expects($this->once())
            ->method('set')
            ->with(
                'client_form_csrf_token',
                $this->callback(static function ($token) use (&$tokenWasStored): bool {
                    $tokenWasStored = is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1;
                    return $tokenWasStored;
                })
            );

        $app = $this->createAppMock(new Response());
        $app->expects($this->once())
            ->method('render')
            ->with('clients/create', $this->callback(static function (array $data): bool {
                return isset($data['csrf_token'])
                    && preg_match('/\A[a-f0-9]{64}\z/', $data['csrf_token']) === 1
                    && $data['values']['nom'] === ''
                    && $data['errors'] === [];
            }));

        $controller = new ClientController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $session
        );
        $controller->create();

        $this->assertTrue($tokenWasStored);
    }

    public function testStoreRejectsMissingNameAndInvalidEmailWithoutSaving(): void
    {
        $token = str_repeat('a', 64);
        $response = new Response();
        $app = $this->createAppMock($response, [
            '_csrf_token' => $token,
            'nom' => '   ',
            'email' => 'not-an-email',
            'prenom' => ' Miora ',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with('clients/create', $this->callback(static function (array $data): bool {
                return $data['values']['nom'] === ''
                    && $data['values']['prenom'] === 'Miora'
                    && isset($data['errors']['nom'], $data['errors']['email']);
            }));

        $controller = new ClientController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $this->createSessionMock($token)
        );
        $controller->store();

        $this->assertSame(422, $response->status());
        $this->assertSame(0, (int) $this->fetchScalar(
            DatabaseFactory::create($this->databaseConfig()),
            'SELECT COUNT(*) FROM client'
        ));
    }

    public function testStoreRejectsInvalidCsrfToken(): void
    {
        $response = new Response();
        $app = $this->createAppMock($response, [
            '_csrf_token' => 'wrong-token',
            'nom' => 'Rakoto',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with('clients/create', $this->callback(static function (array $data): bool {
                return isset($data['errors']['form']);
            }));

        $controller = new ClientController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $this->createSessionMock(str_repeat('b', 64))
        );
        $controller->store();

        $this->assertSame(403, $response->status());
    }

    public function testStorePersistsValidClientAndRedirectsToDetails(): void
    {
        $token = str_repeat('c', 64);
        $db = DatabaseFactory::create($this->databaseConfig());
        $app = $this->createAppMock(new Response(), [
            '_csrf_token' => $token,
            'nom' => ' Rakoto ',
            'prenom' => ' Miora ',
            'email' => 'miora@example.test',
            'telephone' => '',
            'adresse' => ' Antananarivo ',
        ]);
        $app->expects($this->once())
            ->method('redirect')
            ->with('/clients/1');
        $session = $this->createSessionMock($token);
        $session->expects($this->once())
            ->method('delete')
            ->with('client_form_csrf_token');

        $controller = new ClientController($app, $db, $session);
        $controller->store();

        $client = new Client($db);
        $client->find(1);
        $this->assertTrue($client->isHydrated());
        $this->assertSame('Rakoto', $client->nom);
        $this->assertSame('Miora', $client->prenom);
        $this->assertSame('miora@example.test', $client->email);
        $this->assertNull($client->telephone);
        $this->assertSame('Antananarivo', $client->adresse);
    }

    public function testEditRendersExistingValuesAndCsrfToken(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec(
            "INSERT INTO client (nom, prenom, email, telephone, adresse) "
            . "VALUES ('Rakoto', 'Miora', 'miora@example.test', '0340000000', 'Antananarivo')"
        );
        $token = str_repeat('d', 64);
        $app = $this->createAppMock(new Response());
        $app->expects($this->once())
            ->method('render')
            ->with('clients/edit', $this->callback(static function (array $data) use ($token): bool {
                return $data['client_id'] === 1
                    && $data['csrf_token'] === $token
                    && $data['values']['nom'] === 'Rakoto'
                    && $data['values']['prenom'] === 'Miora'
                    && $data['values']['email'] === 'miora@example.test';
            }));

        $controller = new ClientController($app, $db, $this->createSessionMock($token));
        $controller->edit(1);
    }

    public function testUpdatePersistsValidChangesAndRedirects(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec("INSERT INTO client (nom, prenom) VALUES ('Rakoto', 'Miora')");
        $token = str_repeat('e', 64);
        $app = $this->createAppMock(new Response(), [
            '_csrf_token' => $token,
            'nom' => 'Rakoto',
            'prenom' => 'Miora',
            'email' => 'miora@example.test',
            'telephone' => '0340000000',
            'adresse' => 'Antananarivo',
        ]);
        $app->expects($this->once())
            ->method('redirect')
            ->with('/clients/1');
        $session = $this->createSessionMock($token);
        $session->expects($this->once())
            ->method('delete')
            ->with('client_form_csrf_token');

        $controller = new ClientController($app, $db, $session);
        $controller->update(1);

        $client = new Client($db);
        $client->find(1);
        $this->assertTrue($client->isHydrated());
        $this->assertSame('miora@example.test', $client->email);
        $this->assertSame('0340000000', $client->telephone);
        $this->assertSame('Antananarivo', $client->adresse);
    }

    public function testUpdateRejectsInvalidInputWithoutChangingClient(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec("INSERT INTO client (nom, email) VALUES ('Rakoto', 'old@example.test')");
        $token = str_repeat('f', 64);
        $response = new Response();
        $app = $this->createAppMock($response, [
            '_csrf_token' => $token,
            'nom' => '',
            'email' => 'invalid',
        ]);
        $app->expects($this->once())
            ->method('render')
            ->with('clients/edit', $this->callback(static function (array $data): bool {
                return $data['client_id'] === 1
                    && isset($data['errors']['nom'], $data['errors']['email']);
            }));

        $controller = new ClientController($app, $db, $this->createSessionMock($token));
        $controller->update(1);

        $client = new Client($db);
        $client->find(1);
        $this->assertSame(422, $response->status());
        $this->assertSame('Rakoto', $client->nom);
        $this->assertSame('old@example.test', $client->email);
    }

    public function testUpdateReturns404WhenClientDoesNotExist(): void
    {
        $response = new Response();
        $app = $this->createAppMock($response);
        $app->expects($this->once())
            ->method('render')
            ->with('errors/404', ['identifier' => 999]);

        $controller = new ClientController(
            $app,
            DatabaseFactory::create($this->databaseConfig()),
            $this->createSessionMock(null)
        );
        $controller->update(999);

        $this->assertSame(404, $response->status());
    }

    public function testConfirmDeleteRendersConfirmationAndCsrfToken(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec("INSERT INTO client (nom) VALUES ('Rakoto')");
        $token = str_repeat('a', 64);
        $app = $this->createAppMock(new Response());
        $app->expects($this->once())
            ->method('render')
            ->with('clients/delete', $this->callback(static function (array $data) use ($token): bool {
                return $data['client'] instanceof Client
                    && $data['client']->nom === 'Rakoto'
                    && $data['csrf_token'] === $token
                    && $data['has_references'] === false;
            }));

        $controller = new ClientController($app, $db, $this->createSessionMock($token));
        $controller->confirmDelete(1);
    }

    public function testDestroyDeletesUnreferencedClientAndRedirects(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec("INSERT INTO client (nom) VALUES ('Rakoto')");
        $token = str_repeat('b', 64);
        $app = $this->createAppMock(new Response(), ['_csrf_token' => $token]);
        $app->expects($this->once())
            ->method('redirect')
            ->with('/clients');
        $session = $this->createSessionMock($token);
        $session->expects($this->once())
            ->method('delete')
            ->with('client_form_csrf_token');

        $controller = new ClientController($app, $db, $session);
        $controller->destroy(1);

        $this->assertSame(0, (int) $this->fetchScalar($db, 'SELECT COUNT(*) FROM client'));
    }

    public function testDestroyRejectsClientWithRelatedRecords(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec("INSERT INTO client (nom) VALUES ('Rakoto')");
        $db->exec('INSERT INTO patient (id, id_client) VALUES (1, 1)');
        $token = str_repeat('c', 64);
        $response = new Response();
        $app = $this->createAppMock($response, ['_csrf_token' => $token]);
        $app->expects($this->once())
            ->method('render')
            ->with('clients/delete', $this->callback(static function (array $data): bool {
                return $data['has_references'] === true
                    && isset($data['errors']['form']);
            }));

        $controller = new ClientController($app, $db, $this->createSessionMock($token));
        $controller->destroy(1);

        $this->assertSame(409, $response->status());
        $this->assertSame(1, (int) $this->fetchScalar($db, 'SELECT COUNT(*) FROM client'));
    }

    public function testDestroyRejectsInvalidCsrfToken(): void
    {
        $db = DatabaseFactory::create($this->databaseConfig());
        $db->exec("INSERT INTO client (nom) VALUES ('Rakoto')");
        $response = new Response();
        $app = $this->createAppMock($response, ['_csrf_token' => 'invalid']);
        $app->expects($this->once())
            ->method('render')
            ->with('clients/delete', $this->callback(static function (array $data): bool {
                return isset($data['errors']['form']);
            }));

        $controller = new ClientController($app, $db, $this->createSessionMock(str_repeat('d', 64)));
        $controller->destroy(1);

        $this->assertSame(403, $response->status());
        $this->assertSame(1, (int) $this->fetchScalar($db, 'SELECT COUNT(*) FROM client'));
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

    /**
     * @return mixed
     */
    private function fetchScalar(\flight\database\SimplePdo $db, string $sql)
    {
        $statement = $db->query($sql);
        if ($statement === false) {
            throw new \RuntimeException('Unable to run scalar query: ' . $sql);
        }

        return $statement->fetchColumn();
    }
}
