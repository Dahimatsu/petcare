<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Client;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class ClientController
{
    private const CSRF_TOKEN_KEY = 'client_form_csrf_token';

    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    public function __construct(Engine $app, SimplePdo $db, Session $session)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
    }

    public function index(): void
    {
        $perPage = 10;
        $page = filter_var($this->app->request()->query->page ?? 1, FILTER_VALIDATE_INT);
        $page = $page !== false && $page > 0 ? $page : 1;

        $client = new Client($this->db);
        $totalClients = $client->count();
        $totalPages = max(1, (int) ceil($totalClients / $perPage));
        $page = min($page, $totalPages);
        $clients = $client->orderByColumn('id', 'DESC')
            ->limit($perPage)
            ->offset(($page - 1) * $perPage)
            ->findAll();

        $this->app->render('clients/index', [
            'clients' => $clients,
            'current_page' => $page,
            'total_pages' => $totalPages,
        ]);
    }

    public function create(): void
    {
        $this->app->render('clients/create', [
            'csrf_token' => $this->getCsrfToken(),
            'errors' => [],
            'values' => $this->emptyFormValues(),
        ]);
    }

    public function store(): void
    {
        $csrfToken = $this->getCsrfToken();
        $input = $this->app->request()->data->getData();
        if (!$this->hasValidCsrfToken($input, $csrfToken)) {
            $this->app->response()->status(403);
            $this->renderCreateForm(
                $csrfToken,
                $this->emptyFormValues(),
                ['form' => 'Le formulaire a expiré. Veuillez le recharger puis réessayer.']
            );
            return;
        }

        [$values, $errors] = $this->validateFormInput($input);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderCreateForm($csrfToken, $values, $errors);
            return;
        }

        $client = new Client($this->db);
        $client->copyFrom([
            'nom' => $values['nom'],
            'prenom' => $values['prenom'] !== '' ? $values['prenom'] : null,
            'email' => $values['email'] !== '' ? $values['email'] : null,
            'telephone' => $values['telephone'] !== '' ? $values['telephone'] : null,
            'adresse' => $values['adresse'] !== '' ? $values['adresse'] : null,
        ])->insert();

        $this->session->delete(self::CSRF_TOKEN_KEY);
        $this->app->redirect('/clients/' . $client->id);
    }

    /**
     * @param string|int $id
     */
    public function edit($id): void
    {
        $client = $this->findClient($id);
        if (!$client->isHydrated()) {
            $this->renderNotFound($id);
            return;
        }

        $this->app->render('clients/edit', [
            'client_id' => (int) $id,
            'csrf_token' => $this->getCsrfToken(),
            'errors' => [],
            'values' => $this->clientFormValues($client),
        ]);
    }

    /**
     * @param string|int $id
     */
    public function update($id): void
    {
        $client = $this->findClient($id);
        if (!$client->isHydrated()) {
            $this->renderNotFound($id);
            return;
        }

        $csrfToken = $this->getCsrfToken();
        $input = $this->app->request()->data->getData();
        if (!$this->hasValidCsrfToken($input, $csrfToken)) {
            $this->app->response()->status(403);
            $this->renderEditForm(
                (int) $id,
                $csrfToken,
                $this->clientFormValues($client),
                ['form' => 'Le formulaire a expiré. Veuillez le recharger puis réessayer.']
            );
            return;
        }

        [$values, $errors] = $this->validateFormInput($input);
        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderEditForm((int) $id, $csrfToken, $values, $errors);
            return;
        }

        $client->copyFrom($this->persistedFormValues($values))->save();
        $this->session->delete(self::CSRF_TOKEN_KEY);
        $this->app->redirect('/clients/' . $client->id);
    }

    /**
     * @param string|int $id
     */
    public function confirmDelete($id): void
    {
        $client = $this->findClient($id);
        if (!$client->isHydrated()) {
            $this->renderNotFound($id);
            return;
        }

        $this->renderDeleteConfirmation($client, $this->getCsrfToken(), [], $this->hasReferences((int) $id));
    }

    /**
     * @param string|int $id
     */
    public function destroy($id): void
    {
        $client = $this->findClient($id);
        if (!$client->isHydrated()) {
            $this->renderNotFound($id);
            return;
        }

        $csrfToken = $this->getCsrfToken();
        $input = $this->app->request()->data->getData();
        if (!$this->hasValidCsrfToken($input, $csrfToken)) {
            $this->app->response()->status(403);
            $this->renderDeleteConfirmation(
                $client,
                $csrfToken,
                ['form' => 'Le formulaire a expiré. Veuillez le recharger puis réessayer.'],
                $this->hasReferences((int) $id)
            );
            return;
        }

        if ($this->hasReferences((int) $id)) {
            $this->app->response()->status(409);
            $this->renderDeleteConfirmation(
                $client,
                $csrfToken,
                ['form' => 'Ce client ne peut pas être supprimé car il possède des patients, commandes ou factures associés.'],
                true
            );
            return;
        }

        $client->delete();
        $this->session->delete(self::CSRF_TOKEN_KEY);
        $this->app->redirect('/clients');
    }

    /**
     * @param string|int $id
     */
    public function show($id): void
    {
        $client = $this->findClient($id);
        if (!$client->isHydrated()) {
            $this->renderNotFound($id);
            return;
        }

        $this->app->render('clients/show', [
            'client' => $client,
        ]);
    }

    private function getCsrfToken(): string
    {
        $token = $this->session->get(self::CSRF_TOKEN_KEY);
        if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::CSRF_TOKEN_KEY, $token);
        }

        return $token;
    }

    /**
     * @param array<string,mixed> $input
     */
    private function hasValidCsrfToken(array $input, string $csrfToken): bool
    {
        $postedToken = $input['_csrf_token'] ?? null;
        return is_string($postedToken) && hash_equals($csrfToken, $postedToken);
    }

    /**
     * @param array<string,mixed> $input
     * @return array{0:array<string,string>,1:array<string,string>}
     */
    private function validateFormInput(array $input): array
    {
        $values = $this->emptyFormValues();
        $errors = [];

        foreach (array_keys($values) as $field) {
            if (!array_key_exists($field, $input)) {
                continue;
            }

            if (!is_string($input[$field])) {
                $errors[$field] = 'Cette valeur est invalide.';
                continue;
            }

            $values[$field] = trim($input[$field]);
        }

        if ($values['nom'] === '') {
            $errors['nom'] = 'Le nom est obligatoire.';
        }

        if ($values['email'] !== '' && filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Veuillez saisir une adresse e-mail valide.';
        }

        return [$values, $errors];
    }

    /**
     * @return array<string,string>
     */
    private function emptyFormValues(): array
    {
        return [
            'nom' => '',
            'prenom' => '',
            'email' => '',
            'telephone' => '',
            'adresse' => '',
        ];
    }

    /**
     * @return array<string,string>
     */
    private function clientFormValues(Client $client): array
    {
        $values = $this->emptyFormValues();
        foreach (array_keys($values) as $field) {
            $value = $client->{$field};
            $values[$field] = is_string($value) ? $value : '';
        }

        return $values;
    }

    /**
     * @param array<string,string> $values
     * @return array<string,string|null>
     */
    private function persistedFormValues(array $values): array
    {
        return [
            'nom' => $values['nom'],
            'prenom' => $values['prenom'] !== '' ? $values['prenom'] : null,
            'email' => $values['email'] !== '' ? $values['email'] : null,
            'telephone' => $values['telephone'] !== '' ? $values['telephone'] : null,
            'adresse' => $values['adresse'] !== '' ? $values['adresse'] : null,
        ];
    }

    /**
     * @param array<string,string> $values
     * @param array<string,string> $errors
     */
    private function renderCreateForm(string $csrfToken, array $values, array $errors): void
    {
        $this->app->render('clients/create', [
            'csrf_token' => $csrfToken,
            'errors' => $errors,
            'values' => $values,
        ]);
    }

    /**
     * @param array<string,string> $values
     * @param array<string,string> $errors
     */
    private function renderEditForm(int $id, string $csrfToken, array $values, array $errors): void
    {
        $this->app->render('clients/edit', [
            'client_id' => $id,
            'csrf_token' => $csrfToken,
            'errors' => $errors,
            'values' => $values,
        ]);
    }

    /**
     * @param array<string,string> $errors
     */
    private function renderDeleteConfirmation(
        Client $client,
        string $csrfToken,
        array $errors,
        bool $hasReferences
    ): void {
        $this->app->render('clients/delete', [
            'client' => $client,
            'csrf_token' => $csrfToken,
            'errors' => $errors,
            'has_references' => $hasReferences,
        ]);
    }

    private function hasReferences(int $clientId): bool
    {
        $result = $this->db->fetchField(
            'SELECT
                EXISTS (SELECT 1 FROM patient WHERE id_client = ?)
                OR EXISTS (SELECT 1 FROM commande WHERE id_client = ?)
                OR EXISTS (SELECT 1 FROM facture WHERE id_client = ?)',
            [$clientId, $clientId, $clientId]
        );

        if ($result === false) {
            throw new \RuntimeException('Unable to check client references before deletion.');
        }

        return (bool) $result;
    }

    /**
     * @param string|int $id
     */
    private function renderNotFound($id): void
    {
        $this->app->response()->status(404);
        $this->app->render('errors/404', [
            'identifier' => (int) $id,
        ]);
    }

    /**
     * @param string|int $id
     */
    private function findClient($id): Client
    {
        $client = new Client($this->db);
        $client->find((int) $id);

        return $client;
    }
}
