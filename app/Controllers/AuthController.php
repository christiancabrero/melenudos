<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\PageRenderer;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Helpers\ValidationHelper;
use App\Models\User;
use App\Repositories\InvitationRepository;
use App\Services\AuthException;
use App\Services\AuthService;
use App\Services\SettingsService;

/**
 * Inicio y cierre de sesión, registro público, verificación de correo y recuperación de contraseña.
 */
final class AuthController
{
    public function __construct(
        private readonly AuthService $auth,
        private readonly SettingsService $settings,
        private readonly PageRenderer $pages,
        private readonly Session $session,
        private readonly ?InvitationRepository $invitations = null,
    ) {
    }

    public function showLogin(Request $request): Response
    {
        $redirect = ValidationHelper::safeRedirectPath($request->query('redirect', '/'));
        return $this->pages->render('pages/login', [
            'title' => 'Iniciar sesión',
            'redirect' => $redirect,
            'registrationEnabled' => $this->settings->getBool('registration_enabled'),
            'identifier' => '',
            'errorMessage' => null,
        ]);
    }

    public function login(Request $request): Response
    {
        $identifier = (string) $request->input('identifier', '');
        $password = (string) $request->input('password', '');
        $redirect = ValidationHelper::safeRedirectPath($request->input('redirect', '/'));

        try {
            $user = $this->auth->attemptLogin($identifier, $password, $request->ip());
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => "Hola de nuevo, {$user->displayName}.",
            ]);
            return Response::redirect($redirect);
        } catch (AuthException $e) {
            $status = in_array($e->getCode(), [401, 403, 422, 429], true) ? $e->getCode() : 401;
            return $this->pages->render('pages/login', [
                'title' => 'Iniciar sesión',
                'redirect' => $redirect,
                'registrationEnabled' => $this->settings->getBool('registration_enabled'),
                'identifier' => $identifier,
                'errorMessage' => $e->getMessage(),
            ], $status);
        }
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout();
        return Response::redirect('/acceso');
    }

    public function showRegister(Request $request): Response
    {
        $invitationCode = trim((string) ($request->query('invitacion', $request->query('invitation', ''))));
        $hasValidInvitation = false;
        if ($invitationCode !== '' && $this->invitations !== null) {
            $inv = $this->invitations->findByCode($invitationCode);
            $hasValidInvitation = ($inv !== null && $inv->isValid());
        }

        $regMode = $this->auth->registrationMode();
        return $this->pages->render('pages/register', [
            'title' => 'Crear cuenta',
            'registrationEnabled' => $hasValidInvitation || ($regMode !== 'disabled'),
            'registrationMode' => $regMode,
            'invitationCode' => $invitationCode,
            'hasValidInvitation' => $hasValidInvitation,
            'old' => ['username' => '', 'display_name' => '', 'email' => ''],
            'errors' => [],
            'errorMessage' => null,
        ]);
    }

    public function register(Request $request): Response
    {
        $input = $request->all();
        $invitationCode = trim((string) ($input['invitacion'] ?? $input['invitation_code'] ?? ''));
        try {
            $user = $this->auth->register($input, $request->ip(), $request->origin());
            if (!$user->isActive) {
                $this->session->set('_flash', [
                    'type' => 'info',
                    'message' => "Cuenta registrada, {$user->displayName}. Te hemos enviado un enlace de verificación de correo y tu cuenta quedará activa cuando un administrador la apruebe.",
                ]);
                return Response::redirect('/acceso');
            }
            if ($user->emailVerified) {
                $this->session->set('_flash', [
                    'type' => 'info',
                    'message' => "¡Bienvenido, {$user->displayName}! Tu cuenta se ha activado inmediatamente mediante tu invitación.",
                ]);
                return Response::redirect('/');
            }
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => "Cuenta creada, {$user->displayName}. Te hemos enviado un enlace para verificar tu correo.",
            ]);
            return Response::redirect('/perfil');
        } catch (AuthException $e) {
            $status = in_array($e->getCode(), [403, 422, 429], true) ? $e->getCode() : 422;
            $hasValidInvitation = false;
            if ($invitationCode !== '' && $this->invitations !== null) {
                $inv = $this->invitations->findByCode($invitationCode);
                $hasValidInvitation = ($inv !== null && $inv->isValid());
            }
            $regMode = $this->auth->registrationMode();
            return $this->pages->render('pages/register', [
                'title' => 'Crear cuenta',
                'registrationEnabled' => $hasValidInvitation || ($regMode !== 'disabled'),
                'registrationMode' => $regMode,
                'invitationCode' => $invitationCode,
                'hasValidInvitation' => $hasValidInvitation,
                'old' => [
                    'username' => (string) ($input['username'] ?? ''),
                    'display_name' => (string) ($input['display_name'] ?? ''),
                    'email' => (string) ($input['email'] ?? ''),
                ],
                'errors' => $e->errors(),
                'errorMessage' => $e->getMessage(),
            ], $status);
        }
    }

    public function verifyEmail(Request $request): Response
    {
        $token = (string) $request->query('token', '');
        try {
            $user = $this->auth->verifyEmail($token);
            return $this->pages->render('pages/verify-email', [
                'title' => 'Correo verificado',
                'verified' => true,
                'verifiedUser' => $user,
                'errorMessage' => null,
            ]);
        } catch (AuthException $e) {
            return $this->pages->render('pages/verify-email', [
                'title' => 'Verificación de correo',
                'verified' => false,
                'verifiedUser' => null,
                'errorMessage' => $e->getMessage(),
            ], 400);
        }
    }

    public function resendVerification(Request $request): Response
    {
        /** @var User $user */
        $user = $request->attribute('user');
        $this->auth->resendVerificationEmail($user, $request->origin());
        $this->session->set('_flash', [
            'type' => 'info',
            'message' => 'Se ha enviado un nuevo correo de verificación.',
        ]);
        return Response::redirect('/perfil');
    }

    public function showForgot(Request $request): Response
    {
        return $this->pages->render('pages/forgot-password', [
            'title' => 'Recuperar contraseña',
            'sent' => false,
            'email' => '',
            'errorMessage' => null,
        ]);
    }

    public function sendResetLink(Request $request): Response
    {
        $email = (string) $request->input('email', '');
        try {
            $this->auth->requestPasswordReset($email, $request->ip(), $request->origin());
            return $this->pages->render('pages/forgot-password', [
                'title' => 'Recuperar contraseña',
                'sent' => true,
                'email' => $email,
                'errorMessage' => null,
            ]);
        } catch (AuthException $e) {
            $status = $e->getCode() === 429 ? 429 : 422;
            return $this->pages->render('pages/forgot-password', [
                'title' => 'Recuperar contraseña',
                'sent' => false,
                'email' => $email,
                'errorMessage' => $e->getMessage(),
            ], $status);
        }
    }

    public function showReset(Request $request): Response
    {
        $token = (string) $request->query('token', '');
        $validUser = $this->auth->validateResetToken($token);

        return $this->pages->render('pages/reset-password', [
            'title' => 'Restablecer contraseña',
            'token' => $token,
            'validToken' => $validUser !== null,
            'errorMessage' => $validUser === null ? 'El enlace de recuperación no es válido o ha caducado.' : null,
        ], $validUser !== null ? 200 : 400);
    }

    public function resetPassword(Request $request): Response
    {
        $token = (string) $request->input('token', '');
        $password = (string) $request->input('password', '');
        $confirm = (string) $request->input('password_confirm', '');

        try {
            $this->auth->resetPassword($token, $password, $confirm);
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => 'Tu contraseña se ha actualizado. Ya puedes iniciar sesión.',
            ]);
            return Response::redirect('/acceso');
        } catch (AuthException $e) {
            $validUser = $this->auth->validateResetToken($token);
            return $this->pages->render('pages/reset-password', [
                'title' => 'Restablecer contraseña',
                'token' => $token,
                'validToken' => $validUser !== null,
                'errorMessage' => $e->getMessage(),
            ], $validUser !== null ? 422 : 400);
        }
    }
}
