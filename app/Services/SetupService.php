<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Helpers\ValidationHelper;
use App\Models\User;
use App\Repositories\UserRepository;

/**
 * Asistente de primer arranque: cuando no existe ningún usuario en la base de datos,
 * obliga a configurar la cuenta de administración y su contraseña antes de usar la plataforma.
 */
final class SetupService
{
    private ?bool $needsSetupCache = null;

    public function __construct(
        private readonly Database $db,
        private readonly UserRepository $users,
        private readonly SettingsService $settings,
        private readonly AuthService $auth,
        private readonly Config $config,
        private readonly Logger $logger,
    ) {
    }

    /**
     * ¿Está la base de datos lista pero aún sin ningún usuario administrador creado?
     */
    public function needsSetup(): bool
    {
        if ($this->needsSetupCache !== null) {
            return $this->needsSetupCache;
        }
        if (!$this->users->hasUsersTable()) {
            return $this->needsSetupCache = false;
        }
        return $this->needsSetupCache = ($this->users->countAll() === 0);
    }

    /**
     * Crea el primer usuario administrador y guarda los ajustes iniciales.
     *
     * @param array<string,mixed> $input
     * @throws AuthException
     */
    public function completeSetup(array $input, string $ip = '127.0.0.1'): User
    {
        if (!$this->users->hasUsersTable()) {
            throw new \RuntimeException('La tabla de usuarios no existe. Ejecuta las migraciones primero.');
        }

        if ($this->users->countAll() > 0) {
            $this->needsSetupCache = false;
            throw new AuthException('La instalación inicial ya se ha completado.', [], 403);
        }

        $siteName = trim((string) ($input['site_name'] ?? 'Melenudos'));
        if ($siteName === '') {
            $siteName = 'Melenudos';
        }
        $username = trim((string) ($input['username'] ?? 'admin'));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $displayName = trim((string) ($input['display_name'] ?? ''));
        if ($displayName === '') {
            $displayName = $username;
        }
        $password = (string) ($input['password'] ?? '');
        $confirm = (string) ($input['password_confirm'] ?? '');
        $registrationEnabled = !empty($input['registration_enabled']) && $input['registration_enabled'] !== '0';

        // Dominio, puerto y HTTPS opcionales (preconfigurables desde la app nativa o durante el asistente)
        $appDomain = trim((string) ($input['app_domain'] ?? ''));
        $appDomain = preg_replace('#^https?://#i', '', $appDomain) ?? $appDomain;
        $appDomain = trim(explode('/', $appDomain)[0], " \t\n\r\0\x0B.");
        $appPortRaw = isset($input['app_port']) && $input['app_port'] !== ''
            ? (int) $input['app_port']
            : (int) (getenv('APP_PORT') ?: 8080);
        $appPort = ($appPortRaw >= 1 && $appPortRaw <= 65535) ? $appPortRaw : 8080;
        $forceHttps = ($appDomain !== '') && !empty($input['force_https']) && $input['force_https'] !== '0';

        $minLen = (int) $this->config->get('auth.password_min_length', 10);

        $errors = [];
        if (mb_strlen($siteName) > 80) {
            $errors['site_name'] = 'El nombre del servidor no puede superar los 80 caracteres.';
        }
        if ($appDomain !== '' && (mb_strlen($appDomain) > 190 || !preg_match('/^[a-z0-9.\-:]+$/i', $appDomain))) {
            $errors['app_domain'] = 'El dominio debe ser un nombre de host o IP válido (ej. musica.tudominio.com).';
        }
        if (isset($input['app_port']) && $input['app_port'] !== '' && ($appPortRaw < 1 || $appPortRaw > 65535)) {
            $errors['app_port'] = 'El puerto debe estar entre 1 y 65535.';
        }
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

        if ($errors !== []) {
            throw new AuthException((string) reset($errors), $errors, 422);
        }

        $passwordHash = $this->auth->hashPassword($password);

        /** @var User $admin */
        $admin = $this->db->transaction(function () use (
            $username,
            $email,
            $passwordHash,
            $displayName,
            $siteName,
            $registrationEnabled,
            $appDomain,
            $appPort,
            $forceHttps,
        ): User {
            if ($this->users->countAll() > 0) {
                throw new AuthException('La instalación inicial ya se ha completado.', [], 403);
            }

            $created = $this->users->create([
                'username' => $username,
                'email' => $email,
                'password_hash' => $passwordHash,
                'display_name' => $displayName,
                'role' => 'admin',
                'email_verified' => true,
                'is_active' => true,
            ]);

            $this->settings->set('site_name', $siteName);
            $this->settings->set('registration_enabled', $registrationEnabled);
            if ($appDomain !== '') {
                $this->settings->set('app_domain', strtolower($appDomain));
            }
            $this->settings->set('app_port', $appPort);
            $this->settings->set('force_https', $forceHttps);

            return $created;
        });

        $this->needsSetupCache = false;
        $this->users->recordSuccessfulLogin($admin->id, gmdate('Y-m-d H:i:s'));
        $admin = $this->users->findById($admin->id) ?? $admin;
        $this->auth->loginUser($admin);

        $this->logger->info('Instalación inicial completada; cuenta de administración creada', [
            'user_id' => $admin->id,
            'username' => $admin->username,
            'ip' => $ip,
        ]);

        return $admin;
    }
}
