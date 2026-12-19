<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\User;
use App\Services\AuthException;
use App\Services\UserService;

/**
 * Perfil de usuario, cambio de contraseña, avatar personalizado + Gravatar,
 * preferencias de reproducción/interfaz y privacidad Playflow.
 */
final class UserController
{
    public function __construct(
        private readonly UserService $users,
        private readonly PageRenderer $pages,
        private readonly Session $session,
    ) {
    }

    public function show(Request $request): Response
    {
        /** @var User $user */
        $user = $request->attribute('user');
        return $this->renderProfile($user);
    }

    public function updateProfile(Request $request): Response
    {
        /** @var User $user */
        $user = $request->attribute('user');
        try {
            $updated = $this->users->updateProfile($user, $request->all(), $request->origin());
            $msg = strtolower($updated->email) !== strtolower($user->email)
                ? 'Perfil actualizado. Te hemos enviado un enlace para verificar tu nuevo correo.'
                : 'Datos del perfil actualizados.';
            $this->session->set('_flash', ['type' => 'info', 'message' => $msg]);
            return Response::redirect('/perfil');
        } catch (AuthException $e) {
            return $this->renderProfile($user, $e->getMessage(), $e->errors(), 422);
        }
    }

    public function updatePassword(Request $request): Response
    {
        /** @var User $user */
        $user = $request->attribute('user');
        try {
            $this->users->changePassword(
                $user,
                (string) $request->input('current_password', ''),
                (string) $request->input('password', ''),
                (string) $request->input('password_confirm', '')
            );
            $this->session->set('_flash', ['type' => 'info', 'message' => 'Contraseña actualizada correctamente.']);
            return Response::redirect('/perfil');
        } catch (AuthException $e) {
            return $this->renderProfile($user, $e->getMessage(), $e->errors(), 422);
        }
    }

    public function updateAvatar(Request $request): Response
    {
        /** @var User $user */
        $user = $request->attribute('user');
        try {
            $this->users->updateAvatar($user, $request->file('avatar'));
            $this->session->set('_flash', ['type' => 'info', 'message' => 'Avatar actualizado.']);
            return Response::redirect('/perfil');
        } catch (AuthException $e) {
            return $this->renderProfile($user, $e->getMessage(), $e->errors(), 422);
        }
    }

    public function deleteAvatar(Request $request): Response
    {
        /** @var User $user */
        $user = $request->attribute('user');
        $this->users->removeAvatar($user);
        $this->session->set('_flash', ['type' => 'info', 'message' => 'Avatar personalizado eliminado.']);
        return Response::redirect('/perfil');
    }

    public function avatar(Request $request): Response
    {
        $id = (int) $request->param('id', '0');
        if ($id <= 0) {
            throw new HttpException(404);
        }
        $user = $this->users->findUser($id);
        if ($user === null) {
            throw new HttpException(404);
        }
        $file = $this->users->avatarFilePath($user);
        if ($file === null) {
            throw new HttpException(404);
        }

        $bytes = (string) file_get_contents($file);
        return new Response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function updatePreferences(Request $request): Response
    {
        /** @var User $user */
        $user = $request->attribute('user');
        $this->users->updatePreferences($user->id, $request->all());
        $this->session->set('_flash', ['type' => 'info', 'message' => 'Preferencias guardadas.']);
        return Response::redirect('/perfil');
    }

    public function updatePrivacy(Request $request): Response
    {
        /** @var User $user */
        $user = $request->attribute('user');
        $this->users->updatePrivacy($user->id, $request->all());
        $this->session->set('_flash', ['type' => 'info', 'message' => 'Opciones de privacidad actualizadas.']);
        return Response::redirect('/perfil');
    }

    /** @param array<string,string> $errors */
    private function renderProfile(
        User $user,
        ?string $errorMessage = null,
        array $errors = [],
        int $status = 200,
    ): Response {
        return $this->pages->render('pages/profile', [
            'title' => 'Perfil',
            'profileUser' => $user,
            'preferences' => $this->users->getPreferences($user->id),
            'privacy' => $this->users->getPrivacy($user->id),
            'errorMessage' => $errorMessage,
            'errors' => $errors,
        ], $status);
    }
}
