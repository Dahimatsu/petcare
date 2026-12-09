<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

/** Applies an explicit, deny-by-default access rule to every database-backed route. */
class RouteAuthorizationMiddleware
{
    /** @var array<int,array{0:string,1:string,2:string}> */
    private const ROUTE_POLICIES = [
        ['GET', '~\A/\z~', 'public'],
        ['GET', '~\A/connexion\z~', 'public'],
        ['POST', '~\A/connexion\z~', 'public'],
        ['POST', '~\A/deconnexion\z~', 'authenticated'],
        ['GET', '~\A/inscription\z~', 'public'],
        ['POST', '~\A/inscription\z~', 'public'],
        ['GET', '~\A/inscription/confirmation\z~', 'public'],
        ['GET', '~\A/clients\z~', 'clinic_management'],
        ['GET', '~\A/clients/create\z~', 'clinic_management'],
        ['POST', '~\A/clients/create\z~', 'clinic_management'],
        ['GET', '~\A/clients/[0-9]+/edit\z~', 'clinic_management'],
        ['POST', '~\A/clients/[0-9]+/edit\z~', 'clinic_management'],
        ['GET', '~\A/clients/[0-9]+/delete\z~', 'clinic_management'],
        ['POST', '~\A/clients/[0-9]+/delete\z~', 'clinic_management'],
        ['GET', '~\A/clients/[0-9]+\z~', 'clinic_management'],
        ['GET', '~\A/posts\z~', 'public'],
        ['GET', '~\A/posts/[0-9]+\z~', 'public'],
        ['GET', '~\A/api/posts\z~', 'public'],
        ['GET', '~\A/api/posts/[0-9]+\z~', 'public'],
    ];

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

    /**
     * Flight stops route dispatch when this returns false.
     *
     * @param array<string,mixed> $params
     */
    public function before(array $params): bool
    {
        $request = $this->app->request();
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        $path = parse_url($request->url, PHP_URL_PATH);
        if (!is_string($path)) {
            return false;
        }

        $policy = $this->findPolicy($method, rtrim($path, '/') ?: '/');
        if ($policy === null) {
            return false;
        }

        if ($policy === 'public') {
            return true;
        }

        $user = $this->currentActiveUser();
        if ($user === null) {
            return false;
        }

        if ($policy === 'authenticated') {
            return true;
        }

        return in_array($user['role'], ['Gestionnaire', 'Administrateur'], true);
    }

    private function findPolicy(string $method, string $path): ?string
    {
        foreach (self::ROUTE_POLICIES as $routePolicy) {
            if ($routePolicy[0] === $method && preg_match($routePolicy[1], $path) === 1) {
                return $routePolicy[2];
            }
        }

        return null;
    }

    /** @return array{role:string}|null */
    private function currentActiveUser(): ?array
    {
        $userId = $this->session->get('auth_user_id');
        if (!is_int($userId) || $userId < 1) {
            return null;
        }

        $row = $this->db->fetchRow(
            'SELECT role.libelle AS role_name
             FROM utilisateur
             INNER JOIN role ON role.id = utilisateur.id_role
             WHERE utilisateur.id = ? AND utilisateur.actif = 1',
            [$userId]
        );
        $user = $row !== null ? $row->getData() : [];
        if (!isset($user['role_name']) || !is_string($user['role_name'])) {
            return null;
        }

        return ['role' => $user['role_name']];
    }
}
