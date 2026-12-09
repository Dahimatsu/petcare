<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Client;
use flight\database\SimplePdo;
use flight\Engine;

class ClientController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    public function __construct(Engine $app, SimplePdo $db)
    {
        $this->app = $app;
        $this->db = $db;
    }

    public function index(): void
    {
        $client = new Client($this->db);
        $clients = $client->orderByColumn('id', 'DESC')->findAll();

        $this->app->render('clients/index', [
            'clients' => $clients,
        ]);
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $client = new Client($this->db);
        $client->find((int) $id);

        if (!$client->isHydrated()) {
            $this->app->response()->status(404);
            $this->app->render('errors/404', [
                'identifier' => (int) $id,
            ]);
            return;
        }

        $this->app->render('clients/show', [
            'client' => $client,
        ]);
    }
}
