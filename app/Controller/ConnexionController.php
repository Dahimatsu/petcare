<?php

declare(strict_types=1);

namespace App\Controller;

use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;

class ConnexionController
{
    private const CSRF_TOKEN_KEY = 'connexion_csrf_token';
    private const LOGOUT_CSRF_TOKEN_KEY = 'deconnexion_csrf_token';
    private const AUTH_USER_ID_KEY = 'auth_user_id';
    private const INVALID_CREDENTIALS_MESSAGE = 'Identifiants invalides ou compte inactif.';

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

    public function login(): void
    {
        $this->renderForm($this->getCsrfToken(), ['email' => ''], []);
    }

    public function logout(): void
    {
        $input = $this->app->request()->data->getData();
        $postedToken = $input['_csrf_token'] ?? null;
        $csrfToken = $this->session->get(self::LOGOUT_CSRF_TOKEN_KEY);

        if (!is_string($csrfToken) || !is_string($postedToken) || !hash_equals($csrfToken, $postedToken)) {
            $this->app->response()->status(403);
            return;
        }

        $this->session->clear();
        $this->session->regenerate(true);
        $this->session->set('deconnexion_effectuee', true);
        $this->app->redirect('/');
    }

    public function authenticate(): void
    {
        $csrfToken = $this->getCsrfToken();
        $input = $this->app->request()->data->getData();
        $emailInput = $input['email'] ?? null;
        $email = is_string($emailInput) ? trim($emailInput) : '';
        $values = ['email' => $email];

        $postedToken = $input['_csrf_token'] ?? null;
        if (!is_string($postedToken) || !hash_equals($csrfToken, $postedToken)) {
            $this->app->response()->status(403);
            $this->renderForm(
                $csrfToken,
                $values,
                ['form' => 'Le formulaire a expiré. Veuillez le recharger puis réessayer.']
            );
            return;
        }

        $errors = [];
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Veuillez saisir une adresse e-mail valide.';
        }

        $password = $input['password'] ?? null;
        if (!is_string($password) || $password === '' || strpos($password, "\0") !== false) {
            $errors['password'] = 'Le mot de passe est obligatoire.';
        }

        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm($csrfToken, $values, $errors);
            return;
        }

        $row = $this->db->fetchRow(
            'SELECT id, hash_password, actif FROM utilisateur WHERE email = ?',
            [$email]
        );
        $user = $row instanceof Collection ? $row->getData() : $row;

        $validUser = isset($user['id'], $user['hash_password'], $user['actif'])
            && is_numeric($user['id'])
            && is_string($user['hash_password'])
            && password_verify($password, $user['hash_password'])
            && (int) $user['actif'] === 1;

        if (!$validUser) {
            $this->app->response()->status(401);
            $this->renderForm(
                $csrfToken,
                $values,
                ['form' => self::INVALID_CREDENTIALS_MESSAGE]
            );
            return;
        }

        $this->session->regenerate(true);
        $this->session->set(self::AUTH_USER_ID_KEY, (int) $user['id']);
        $this->session->delete(self::CSRF_TOKEN_KEY);
        $this->app->redirect('/');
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
     * @param array<string,string> $values
     * @param array<string,string> $errors
     */
    private function renderForm(string $csrfToken, array $values, array $errors): void
    {
        $this->app->render('auth/login', [
            'csrf_token' => $csrfToken,
            'errors' => $errors,
            'values' => $values,
        ]);
    }
}
