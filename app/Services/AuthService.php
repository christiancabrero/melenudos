<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Logger;
use App\Core\Session;
use App\Helpers\ValidationHelper;
use App\Models\User;
use App\Repositories\InvitationRepository;
use App\Repositories\ThrottleRepository;
use App\Repositories\UserRepository;
use Closure;

/**
 * Autenticación, registro, verificación de correo, recuperación de contraseña
 * y protección frente a fuerza bruta.
 */
final class AuthService
{
    private const SESSION_USER_KEY = 'user_id';

    private ?User $cachedUser = null;
    private bool $userResolved = false;
    private ?string $dummyHash = null;

    /** @param Closure():int|null $clock reloj inyectable para pruebas */
    public function __construct(
        private readonly UserRepository $users,
        private readonly ThrottleRepository $throttles,
        private readonly SettingsService $settings,
        private readonly MailService $mailer,
        private readonly Session $session,
        private readonly Csrf $csrf,
        private readonly Config $config,
        private readonly Logger $logger,
        private readonly ?InvitationRepository $invitations = null,
        private readonly ?Closure $clock = null,
    ) {
    }

    private function now(): int
    {
        return $this->clock !== null ? (int) ($this->clock)() : time();
    }

    private function nowUtc(int $offsetSeconds = 0): string
    {
        return gmdate('Y-m-d H:i:s', $this->now() + $offsetSeconds);
    }

    /**
     * Usuario autenticado en la petición actual, o `null` si es anónimo.
     * No inicia la sesión si el visitante no tiene ya cookie de sesión activa.
     */
    public function currentUser(): ?User
    {
        if ($this->userResolved) {
            return $this->cachedUser;
        }
        $this->userResolved = true;

        if (!$this->session->isActive()) {
            return null;
        }

        $userId = (int) $this->session->get(self::SESSION_USER_KEY, 0);
        if ($userId <= 0) {
            return null;
        }

        if (!$this->users->hasUsersTable()) {
            return null;
        }

        $user = $this->users->findById($userId);
        if ($user === null || !$user->isActive) {
            $this->session->destroy();
            return null;
        }

        return $this->cachedUser = $user;
    }

    public function check(): bool
    {
        return $this->currentUser() !== null;
    }

    /** Refresca el usuario en caché tras editar perfil/avatar. */
    public function refreshCurrentUser(): ?User
    {
        $this->userResolved = false;
        $this->cachedUser = null;
        return $this->currentUser();
    }

    public function hashPassword(string $plainPassword): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        $options = defined('PASSWORD_ARGON2ID')
            ? (array) $this->config->get('auth.argon2', [])
            : [];
        return password_hash($plainPassword, $algo, $options);
    }

    public function verifyPassword(string $plainPassword, string $hash): bool
    {
        return password_verify($plainPassword, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        $options = defined('PASSWORD_ARGON2ID')
            ? (array) $this->config->get('auth.argon2', [])
            : [];
        return password_needs_rehash($hash, $algo, $options);
    }

    /**
     * Inicia sesión para un usuario ya validado: regenera el ID de sesión y rota el token CSRF.
     */
    public function loginUser(User $user): void
    {
        $this->session->regenerate();
        $this->session->set(self::SESSION_USER_KEY, $user->id);
        $this->csrf->rotate();
        $this->cachedUser = $user;
        $this->userResolved = true;
    }

    public function logout(): void
    {
        $user = $this->currentUser();
        $this->csrf->rotate();
        $this->session->destroy();
        $this->cachedUser = null;
        $this->userResolved = true;
        if ($user !== null) {
            $this->logger->info('Sesión cerrada', ['user_id' => $user->id, 'username' => $user->username]);
        }
    }

    /**
     * Autentica con usuario/email y contraseña.
     *
     * @throws AuthException
     */
    public function attemptLogin(string $identifier, string $password, string $ip): User
    {
        $identifier = trim($identifier);
        if ($identifier === '' || $password === '') {
            throw new AuthException('Introduce tu usuario o correo y tu contraseña.');
        }

        $now = $this->now();
        $ipKey = 'login_ip:' . hash('sha256', $ip);
        $ipMax = (int) $this->config->get('auth.ip_max_attempts', 15);
        $ipWindow = (int) $this->config->get('auth.ip_window_seconds', 900);

        if ($this->throttles->isLocked($ipKey, $now)) {
            throw new AuthException(
                'Demasiados intentos desde esta dirección. Espera unos minutos antes de volver a intentarlo.',
                [],
                429
            );
        }

        $user = $this->users->findByIdentifier($identifier);
        if ($user !== null && $user->isLocked($now)) {
            $this->logger->warning('Intento de acceso sobre cuenta bloqueada', [
                'user_id' => $user->id,
                'ip' => $ip,
            ]);
            throw new AuthException(
                'La cuenta está bloqueada temporalmente por demasiados intentos fallidos. Inténtalo más tarde.',
                [],
                429
            );
        }

        $hashToCheck = $user !== null ? $user->passwordHash : $this->dummyHash();
        $valid = $this->verifyPassword($password, $hashToCheck) && $user !== null;

        if (!$valid) {
            $this->throttles->hit($ipKey, $ipMax, $ipWindow, $now);
            if ($user !== null) {
                $maxAttempts = (int) $this->config->get('auth.max_login_attempts', 5);
                $lockoutSec = (int) $this->config->get('auth.lockout_seconds', 900);
                $this->users->recordFailedLogin($user->id, $maxAttempts, $this->nowUtc($lockoutSec));
            }
            $this->logger->warning('Intento de inicio de sesión fallido', [
                'identifier' => $identifier,
                'ip' => $ip,
            ]);
            throw new AuthException('Las credenciales no son correctas.', [], 401);
        }

        if (!$user->isActive) {
            throw new AuthException('Tu cuenta está desactivada o pendiente de aprobación por el administrador.', [], 403);
        }

        if ($this->needsRehash($user->passwordHash)) {
            $this->users->updatePassword($user->id, $this->hashPassword($password));
        }

        $this->throttles->clear($ipKey);
        $this->users->recordSuccessfulLogin($user->id, $this->nowUtc());
        $fresh = $this->users->findById($user->id) ?? $user;
        $this->loginUser($fresh);

        $this->logger->info('Inicio de sesión correcto', [
            'user_id' => $fresh->id,
            'username' => $fresh->username,
            'ip' => $ip,
        ]);

        return $fresh;
    }

    /**
     * Devuelve el modo de registro público efectivo: 'disabled' | 'auto' | 'manual'.
     */
    public function registrationMode(): string
    {
        if (!$this->settings->getBool('registration_enabled')) {
            return 'disabled';
        }
        $mode = $this->settings->getString('registration_mode');
        if ($mode === 'manual') {
            return 'manual';
        }
        if ($mode === 'disabled') {
            return 'disabled';
        }
        return 'auto';
    }

    /**
     * Registro público de una nueva cuenta (si está habilitado en ajustes).
     *
     * @param array<string,mixed> $input
     * @throws AuthException
     */
    public function register(array $input, string $ip, string $origin): User
    {
        $invitationCode = trim((string) ($input['invitacion'] ?? $input['invitation_code'] ?? ''));
        $invitation = ($invitationCode !== '' && $this->invitations !== null)
            ? $this->invitations->findByCode($invitationCode)
            : null;
        $hasValidInvitation = ($invitation !== null && $invitation->isValid());

        $regMode = $this->registrationMode();
        if ($regMode === 'disabled' && !$hasValidInvitation) {
            throw new AuthException('El registro público está deshabilitado.', [], 403);
        }

        $now = $this->now();
        $ipKey = 'register_ip:' . hash('sha256', $ip);
        $ipMax = (int) $this->config->get('auth.ip_max_attempts', 15);
        $ipWindow = (int) $this->config->get('auth.ip_window_seconds', 900);
        if ($this->throttles->isLocked($ipKey, $now)) {
            throw new AuthException('Demasiados intentos. Espera unos minutos.', [], 429);
        }

        $username = trim((string) ($input['username'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $displayName = trim((string) ($input['display_name'] ?? ''));
        if ($displayName === '') {
            $displayName = $username;
        }
        $password = (string) ($input['password'] ?? '');
        $confirm = (string) ($input['password_confirm'] ?? '');
        $minLen = (int) $this->config->get('auth.password_min_length', 10);

        $errors = [];
        if (($err = ValidationHelper::validateUsername($username)) !== null) {
            $errors['username'] = $err;
        }
        if (($err = ValidationHelper::validateEmail($email)) !== null) {
            $errors['email'] = $err;
        }
        if (($err = ValidationHelper::validateDisplayName($displayName)) !== null) {
            $errors['display_name'] = $err;
        }
        if (($err = ValidationHelper::validatePassword($password, $confirm, $minLen)) !== null) {
            $errors['password'] = $err;
        }

        if (!isset($errors['username']) && $this->users->findByUsername($username) !== null) {
            $errors['username'] = 'Ese nombre de usuario ya está en uso.';
        }
        if (!isset($errors['email']) && $this->users->findByEmail($email) !== null) {
            $errors['email'] = 'Ya existe una cuenta con ese correo electrónico.';
        }

        if ($errors !== []) {
            $this->throttles->hit($ipKey, $ipMax, $ipWindow, $now);
            throw new AuthException((string) reset($errors), $errors, 422);
        }

        [$rawToken, $tokenHash] = $this->generateTokenPair();
        $ttl = (int) $this->config->get('auth.email_token_ttl', 86400);

        // Si viene con enlace de invitación o marketing válido, se aprueba y verifica automáticamente
        $isActive = $hasValidInvitation || ($regMode !== 'manual');
        $emailVerified = $hasValidInvitation;

        $user = $this->users->create([
            'username' => $username,
            'email' => $email,
            'password_hash' => $this->hashPassword($password),
            'display_name' => $displayName,
            'role' => 'member',
            'email_verified' => $emailVerified,
            'email_token' => $emailVerified ? null : $tokenHash,
            'email_token_expires' => $emailVerified ? null : $this->nowUtc($ttl),
            'is_active' => $isActive,
            'invitation_code' => $hasValidInvitation ? $invitation->code : null,
        ]);

        if ($hasValidInvitation && $this->invitations !== null) {
            $this->invitations->incrementUsage($invitation->code);
        }

        if (!$emailVerified) {
            $verifyUrl = rtrim($origin, '/') . '/verificar-email?token=' . $rawToken;
            $this->mailer->sendVerificationEmail($user, $verifyUrl);
        }

        if ($user->isActive) {
            $this->loginUser($user);
        }
        $this->logger->info('Nuevo usuario registrado', [
            'user_id' => $user->id,
            'username' => $user->username,
            'mode' => $regMode,
            'invitation' => $hasValidInvitation ? $invitation->code : null,
        ]);

        return $user;
    }

    /**
     * Verifica la dirección de correo electrónico mediante el token recibido.
     *
     * @throws AuthException
     */
    public function verifyEmail(string $rawToken): User
    {
        $rawToken = trim($rawToken);
        if (!preg_match('/^[0-9a-f]{64}$/', $rawToken)) {
            throw new AuthException('El enlace de verificación no es válido o ha caducado.', [], 400);
        }

        $tokenHash = hash('sha256', $rawToken);
        $user = $this->users->findByEmailToken($tokenHash, $this->nowUtc());
        if ($user === null) {
            throw new AuthException('El enlace de verificación no es válido o ha caducado.', [], 400);
        }

        $this->users->markEmailVerified($user->id);
        $updated = $this->users->findById($user->id) ?? $user;
        if ($this->cachedUser !== null && $this->cachedUser->id === $updated->id) {
            $this->cachedUser = $updated;
        }

        $this->logger->info('Correo electrónico verificado', ['user_id' => $updated->id]);
        return $updated;
    }

    public function resendVerificationEmail(User $user, string $origin): void
    {
        if ($user->emailVerified) {
            return;
        }
        [$rawToken, $tokenHash] = $this->generateTokenPair();
        $ttl = (int) $this->config->get('auth.email_token_ttl', 86400);
        $this->users->setEmailVerificationToken($user->id, $tokenHash, $this->nowUtc($ttl));

        $verifyUrl = rtrim($origin, '/') . '/verificar-email?token=' . $rawToken;
        $this->mailer->sendVerificationEmail($user, $verifyUrl);
    }

    /**
     * Inicia el proceso de recuperación de contraseña sin revelar si el correo existe.
     */
    public function requestPasswordReset(string $email, string $ip, string $origin): void
    {
        $now = $this->now();
        $ipKey = 'reset_ip:' . hash('sha256', $ip);
        $ipMax = (int) $this->config->get('auth.ip_max_attempts', 15);
        $ipWindow = (int) $this->config->get('auth.ip_window_seconds', 900);

        if ($this->throttles->isLocked($ipKey, $now)) {
            throw new AuthException('Demasiadas solicitudes. Espera unos minutos.', [], 429);
        }
        $this->throttles->hit($ipKey, $ipMax, $ipWindow, $now);

        $email = strtolower(trim($email));
        if (ValidationHelper::validateEmail($email) !== null) {
            throw new AuthException('Introduce una dirección de correo electrónico válida.', ['email' => 'Correo no válido.'], 422);
        }

        $user = $this->users->findByEmail($email);
        if ($user === null || !$user->isActive) {
            return;
        }

        [$rawToken, $tokenHash] = $this->generateTokenPair();
        $ttl = (int) $this->config->get('auth.reset_token_ttl', 3600);
        $this->users->setResetToken($user->id, $tokenHash, $this->nowUtc($ttl));

        $resetUrl = rtrim($origin, '/') . '/restablecer-contrasena?token=' . $rawToken;
        $this->mailer->sendPasswordResetEmail($user, $resetUrl);
        $this->logger->info('Solicitud de restablecimiento de contraseña', ['user_id' => $user->id]);
    }

    public function validateResetToken(string $rawToken): ?User
    {
        $rawToken = trim($rawToken);
        if (!preg_match('/^[0-9a-f]{64}$/', $rawToken)) {
            return null;
        }
        return $this->users->findByResetToken(hash('sha256', $rawToken), $this->nowUtc());
    }

    /**
     * Establece una nueva contraseña mediante token de recuperación.
     *
     * @throws AuthException
     */
    public function resetPassword(string $rawToken, string $newPassword, string $confirmPassword): User
    {
        $user = $this->validateResetToken($rawToken);
        if ($user === null) {
            throw new AuthException('El enlace de recuperación no es válido o ha caducado.', [], 400);
        }

        $minLen = (int) $this->config->get('auth.password_min_length', 10);
        if (($err = ValidationHelper::validatePassword($newPassword, $confirmPassword, $minLen)) !== null) {
            throw new AuthException($err, ['password' => $err], 422);
        }

        $this->users->updatePassword($user->id, $this->hashPassword($newPassword));
        $updated = $this->users->findById($user->id) ?? $user;
        $this->logger->info('Contraseña restablecida mediante token', ['user_id' => $updated->id]);

        return $updated;
    }

    /**
     * @return array{0:string,1:string} [rawTokenHex, sha256Hash]
     */
    public function generateTokenPair(): array
    {
        $raw = bin2hex(random_bytes(32));
        return [$raw, hash('sha256', $raw)];
    }

    private function dummyHash(): string
    {
        return $this->dummyHash ??= $this->hashPassword('melenudos-dummy-password-timing-guard');
    }
}
