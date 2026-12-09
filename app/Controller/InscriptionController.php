<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Utilisateur;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use RuntimeException;

class InscriptionController
{
    private const CSRF_TOKEN_KEY = 'inscription_csrf_token';
    private const PENDING_CONFIRMATION_KEY = 'inscription_en_attente';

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

    public function register(): void
    {
        $this->renderForm($this->getCsrfToken(), $this->emptyValues(), []);
    }

    public function store(): void
    {
        $csrfToken = $this->getCsrfToken();
        $input = $this->app->request()->data->getData();
        [$values, $errors] = $this->validateInput($input);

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

        if ($values['email'] !== '' && $this->emailExists($values['email'])) {
            $errors['email'] = 'Cette adresse e-mail ne peut pas être utilisée.';
        }

        if ($values['telephone'] !== '' && $this->phoneExists($values['telephone'])) {
            $errors['telephone'] = 'Ce numéro de téléphone ne peut pas être utilisé.';
        }

        if ($errors !== []) {
            $this->app->response()->status(422);
            $this->renderForm($csrfToken, $values, $errors);
            return;
        }

        $roleId = $this->db->fetchField(
            'SELECT id FROM role WHERE libelle = ?',
            ['Visiteur']
        );
        if ($roleId === false) {
            throw new RuntimeException(
                'Le rôle Visiteur est introuvable. Appliquez les migrations et le seed de la base.'
            );
        }

        $password = $input['password'];
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $utilisateur = new Utilisateur($this->db);
        $utilisateur->copyFrom([
            'nom' => $values['nom'],
            'prenom' => $values['prenom'] !== '' ? $values['prenom'] : null,
            'email' => $values['email'],
            'telephone' => $values['telephone'] !== '' ? $values['telephone'] : null,
            'hash_password' => $passwordHash,
            'id_role' => (int) $roleId,
            'id_fonction' => null,
            'actif' => 0,
        ])->insert();

        $this->session->delete(self::CSRF_TOKEN_KEY);
        $this->session->set(self::PENDING_CONFIRMATION_KEY, true);
        $this->app->redirect('/inscription/confirmation');
    }

    public function confirmation(): void
    {
        if ($this->session->get(self::PENDING_CONFIRMATION_KEY) !== true) {
            $this->app->redirect('/inscription');
            return;
        }

        $this->session->delete(self::PENDING_CONFIRMATION_KEY);
        $this->app->render('auth/registration-pending');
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
     * @return array{0:array<string,string>,1:array<string,string>}
     */
    private function validateInput(array $input): array
    {
        $values = $this->emptyValues();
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

        if ($values['email'] === '' || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Veuillez saisir une adresse e-mail valide.';
        }

        $password = $input['password'] ?? null;
        $confirmation = $input['password_confirmation'] ?? null;
        $passwordLength = is_string($password) && strpos($password, "\0") === false
            ? $this->utf8Length($password)
            : null;

        if ($passwordLength === null) {
            $errors['password'] = 'Veuillez saisir un mot de passe valide.';
        } elseif ($passwordLength < 12) {
            $errors['password'] = 'Le mot de passe doit contenir au moins 12 caractères.';
        } elseif (!is_string($confirmation) || !hash_equals($password, $confirmation)) {
            $errors['password_confirmation'] = 'Les mots de passe ne correspondent pas.';
        }

        return [$values, $errors];
    }

    private function utf8Length(string $value): ?int
    {
        $matches = [];
        $length = preg_match_all('/./us', $value, $matches);

        return $length === false ? null : $length;
    }

    /**
     * @return array<string,string>
     */
    private function emptyValues(): array
    {
        return [
            'nom' => '',
            'prenom' => '',
            'email' => '',
            'telephone' => '',
        ];
    }

    /**
     * @param array<string,string> $values
     * @param array<string,string> $errors
     */
    private function renderForm(string $csrfToken, array $values, array $errors): void
    {
        $this->app->render('auth/register', [
            'csrf_token' => $csrfToken,
            'errors' => $errors,
            'values' => $values,
        ]);
    }

    private function emailExists(string $email): bool
    {
        return $this->db->fetchField(
            'SELECT id FROM utilisateur WHERE email = ?',
            [$email]
        ) !== false;
    }

    private function phoneExists(string $telephone): bool
    {
        return $this->db->fetchField(
            'SELECT id FROM utilisateur WHERE telephone = ?',
            [$telephone]
        ) !== false;
    }
}
