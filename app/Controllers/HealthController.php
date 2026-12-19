<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\HealthService;

/**
 * Estado del sistema en JSON (para monitorización).
 * Restringido a administradores y miembros una vez configurada la plataforma.
 */
final class HealthController
{
    public function __construct(
        private readonly HealthService $health,
        private readonly AuthService $auth,
        private readonly UserRepository $users,
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $this->auth->currentUser();
        if ($user !== null) {
            if ($user->role !== 'admin' && $user->role !== 'member') {
                throw new HttpException(403, 'Acceso restringido a administradores y miembros.');
            }
        } else {
            $isLocal = in_array($request->ip(), ['127.0.0.1', '::1'], true);
            if (!$isLocal) {
                $hasAdmins = false;
                try {
                    $hasAdmins = $this->users->countActiveAdmins() > 0;
                } catch (\Throwable) {
                    $hasAdmins = false;
                }

                if ($hasAdmins) {
                    throw new HttpException(401, 'Debes iniciar sesión para consultar el estado del sistema.');
                }
            }
        }

        $result = $this->health->check();
        $response = Response::json($result, $result['status'] === 'down' ? 503 : 200);
        return $response->header('Cache-Control', 'no-store');
    }
}
