<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine<object> $app
 * @var \App\Utils\Config $config
 */

use App\Controller\HomeController;
use App\Controller\ClientController;
use App\Controller\ConnexionController;
use App\Controller\InscriptionController;
use App\Controller\PostController;
use App\Middleware\ClinicManagementMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    $router->get('/', [HomeController::class, 'index']);

    // Database-backed pages require SimplePdo. Skip when DB is disabled.
    if (DatabaseFactory::isEnabled($config)) {
        $router->group('/connexion', function (Router $router) {
            $router->get('/', [ConnexionController::class, 'login']);
            $router->post('/', [ConnexionController::class, 'authenticate']);
        });

        $router->post('/deconnexion', [ConnexionController::class, 'logout']);

        $router->group('/inscription', function (Router $router) {
            $router->get('/', [InscriptionController::class, 'register']);
            $router->post('/', [InscriptionController::class, 'store']);
            $router->get('/confirmation', [InscriptionController::class, 'confirmation']);
        });

        $router->group('/clients', function (Router $router) {
            $router->get('/', [ClientController::class, 'index']);
            $router->get('/create', [ClientController::class, 'create']);
            $router->post('/create', [ClientController::class, 'store']);
            $router->get('/@id:[0-9]+/edit', [ClientController::class, 'edit']);
            $router->post('/@id:[0-9]+/edit', [ClientController::class, 'update']);
            $router->get('/@id:[0-9]+/delete', [ClientController::class, 'confirmDelete']);
            $router->post('/@id:[0-9]+/delete', [ClientController::class, 'destroy']);
            $router->get('/@id:[0-9]+', [ClientController::class, 'show']);
        }, [ClinicManagementMiddleware::class]);

        $router->group('/posts', function(Router $router){
            $router->get('/', [PostController::class, 'index']);
            $router->get('/@id:[0-9]+', [PostController::class, 'show']);
        });

        $router->group('/api', function (Router $router) {
            $router->get('/posts', [PostController::class, 'apiIndex']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
        });
    }
}, [SecurityHeadersMiddleware::class]);
