<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\AuthException;
use App\Services\SetupService;

/**
 * Pantalla de instalación inicial: solicita crear el primer administrador y su contraseña
 * cuando la base de datos aún no tiene ningún usuario registrado.
 */
final class SetupController
{
    public function __construct(
        private readonly SetupService $setup,
        private readonly PageRenderer $pages,
        private readonly Session $session,
    ) {
    }

    public function show(Request $request): Response
    {
        if (!$this->setup->needsSetup()) {
            return Response::redirect('/');
        }

        $envDomain = trim((string) (getenv('APP_DOMAIN') ?: ''));
        $envPortRaw = (int) (getenv('APP_PORT') ?: ($_SERVER['SERVER_PORT'] ?? 8080));
        $envPort = ($envPortRaw >= 1 && $envPortRaw <= 65535) ? $envPortRaw : 8080;
        $envHttps = in_array(strtolower((string) (getenv('APP_FORCE_HTTPS') ?: '')), ['1', 'true'], true);

        return $this->pages->render('pages/install', [
            'title' => 'Instalación inicial',
            'old' => [
                'site_name' => 'Melenudos',
                'username' => 'admin',
                'display_name' => 'Administrador',
                'email' => '',
                'app_domain' => $envDomain,
                'app_port' => (string) $envPort,
                'force_https' => $envHttps,
                'registration_enabled' => false,
            ],
            'errors' => [],
            'errorMessage' => null,
        ]);
    }

    public function store(Request $request): Response
    {
        if (!$this->setup->needsSetup()) {
            throw new HttpException(403, 'La instalación inicial ya se ha completado.');
        }

        $input = $request->all();
        try {
            $admin = $this->setup->completeSetup($input, $request->ip());
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => "Instalación completada. ¡Bienvenido, {$admin->displayName}!",
            ]);
            return Response::redirect('/');
        } catch (AuthException $e) {
            return $this->pages->render('pages/install', [
                'title' => 'Instalación inicial',
                'old' => [
                    'site_name' => (string) ($input['site_name'] ?? 'Melenudos'),
                    'username' => (string) ($input['username'] ?? 'admin'),
                    'display_name' => (string) ($input['display_name'] ?? ''),
                    'email' => (string) ($input['email'] ?? ''),
                    'app_domain' => (string) ($input['app_domain'] ?? ''),
                    'app_port' => (string) ($input['app_port'] ?? '8080'),
                    'force_https' => !empty($input['force_https']),
                    'registration_enabled' => !empty($input['registration_enabled']),
                ],
                'errors' => $e->errors(),
                'errorMessage' => $e->getMessage(),
            ], 422);
        }
    }
}
