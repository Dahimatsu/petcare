<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\database\SimplePdo;
use flight\Session;

/** Restricts clinic management screens to active managers and administrators. */
class ClinicManagementMiddleware
{
    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    public function __construct(SimplePdo $db, Session $session)
    {
        $this->db = $db;
        $this->session = $session;
    }

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): bool
    {
        $userId = $this->session->get('auth_user_id');
        if (!is_int($userId) || $userId < 1) {
            return false;
        }

        $row = $this->db->fetchRow(
            'SELECT role.libelle AS role_name
             FROM utilisateur
             INNER JOIN role ON role.id = utilisateur.id_role
             WHERE utilisateur.id = ? AND utilisateur.actif = 1',
            [$userId]
        );
        $user = $row !== null ? $row->getData() : [];

        return isset($user['role_name'])
            && in_array($user['role_name'], ['Gestionnaire', 'Administrateur'], true);
    }
}
