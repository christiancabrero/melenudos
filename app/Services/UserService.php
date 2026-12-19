<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;
use App\Helpers\ValidationHelper;
use App\Models\User;
use App\Models\UserPreferences;
use App\Models\UserPrivacy;
use App\Repositories\UserRepository;

/**
 * Gestión de perfiles, avatares, preferencias, privacidad y administración de cuentas.
 */
final class UserService
{
    private const MAX_AVATAR_BYTES = 5_242_880; // 5 MB
    private const AVATAR_SIZE = 256;
    private const VALID_ROLES = ['admin', 'member', 'guest'];
    private const VALID_VIEWS = ['visual', 'technical', 'dir_visual', 'dir_technical'];
    private const VALID_FONT_SCALES = ['small', 'normal', 'large', 'xlarge'];
    private const VALID_ACCENT_COLORS = ['orange', 'emerald', 'blue', 'violet', 'rose', 'amber', 'cyan'];
    private const VALID_PAGINATION_MODES = ['pages', 'infinite'];
    private const VALID_QUALITIES = [128, 192, 256, 320, 0]; // 0 = original sin pérdidas
    private const VALID_REPEATS = ['off', 'all', 'one'];

    public function __construct(
        private readonly UserRepository $users,
        private readonly AuthService $auth,
        private readonly Config $config,
        private readonly Logger $logger,
    ) {
    }

    /**
     * Actualiza los datos públicos del perfil del usuario.
     *
     * @param array<string,mixed> $input
     * @throws AuthException
     */
    public function updateProfile(User $user, array $input, string $origin): User
    {
        $username = trim((string) ($input['username'] ?? $user->username));
        $email = strtolower(trim((string) ($input['email'] ?? $user->email)));
        $displayName = trim((string) ($input['display_name'] ?? $user->displayName));
        $useGravatar = !empty($input['use_gravatar']) && $input['use_gravatar'] !== '0';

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

        if (!isset($errors['username'])) {
            $existing = $this->users->findByUsername($username);
            if ($existing !== null && $existing->id !== $user->id) {
                $errors['username'] = 'Ese nombre de usuario ya está en uso.';
            }
        }
        if (!isset($errors['email'])) {
            $existing = $this->users->findByEmail($email);
            if ($existing !== null && $existing->id !== $user->id) {
                $errors['email'] = 'Ese correo electrónico ya pertenece a otra cuenta.';
            }
        }

        if ($errors !== []) {
            throw new AuthException((string) reset($errors), $errors, 422);
        }

        $emailChanged = strtolower($user->email) !== $email;
        $updated = $this->users->updateProfile(
            $user->id,
            $username,
            $email,
            $displayName,
            $useGravatar,
            $emailChanged
        );

        if ($emailChanged) {
            $this->auth->resendVerificationEmail($updated, $origin);
            $updated = $this->users->findById($user->id) ?? $updated;
        }

        $this->auth->refreshCurrentUser();
        return $updated;
    }

    /**
     * Cambia la contraseña verificando la contraseña actual.
     *
     * @throws AuthException
     */
    public function changePassword(
        User $user,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword,
    ): void {
        if ($currentPassword === '' || !$this->auth->verifyPassword($currentPassword, $user->passwordHash)) {
            throw new AuthException(
                'La contraseña actual no es correcta.',
                ['current_password' => 'La contraseña actual no es correcta.'],
                422
            );
        }

        $minLen = (int) $this->config->get('auth.password_min_length', 10);
        if (($err = ValidationHelper::validatePassword($newPassword, $confirmPassword, $minLen)) !== null) {
            throw new AuthException($err, ['password' => $err], 422);
        }

        $this->users->updatePassword($user->id, $this->auth->hashPassword($newPassword));
        $fresh = $this->users->findById($user->id) ?? $user;
        $this->auth->loginUser($fresh);
        $this->logger->info('Contraseña actualizada por el usuario', ['user_id' => $user->id]);
    }

    /**
     * Procesa, recorta a cuadrado (256x256) y recodifica en JPEG limpio el avatar subido.
     *
     * @param array<string,mixed>|null $file entrada de $_FILES['avatar']
     * @throws AuthException
     */
    public function updateAvatar(User $user, ?array $file): User
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new AuthException('Selecciona una imagen válida para el avatar.');
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmpPath === '' || !is_file($tmpPath) || $size <= 0) {
            throw new AuthException('No se pudo leer el archivo subido.');
        }
        if ($size > self::MAX_AVATAR_BYTES) {
            throw new AuthException('La imagen no puede superar los 5 MB.');
        }

        $info = @getimagesize($tmpPath);
        if ($info === false) {
            throw new AuthException('El archivo subido no es una imagen válida.');
        }

        [$width, $height, $type] = $info;
        if ($width < 16 || $height < 16 || $width > 4096 || $height > 4096) {
            throw new AuthException('Las dimensiones de la imagen deben estar entre 16×16 y 4096×4096 píxeles.');
        }

        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmpPath),
            IMAGETYPE_PNG => @imagecreatefrompng($tmpPath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
            default => false,
        };

        if ($src === false) {
            throw new AuthException('Formato de imagen no soportado. Usa JPEG, PNG o WebP.');
        }

        $dst = imagecreatetruecolor(self::AVATAR_SIZE, self::AVATAR_SIZE);
        if ($dst === false) {
            unset($src);
            throw new \RuntimeException('No se pudo inicializar el lienzo de avatar.');
        }

        // Fondo oscuro por si el PNG original tiene transparencia
        $bg = imagecolorallocate($dst, 20, 24, 29);
        imagefill($dst, 0, 0, (int) $bg);

        $side = min($width, $height);
        $srcX = (int) floor(($width - $side) / 2);
        $srcY = (int) floor(($height - $side) / 2);

        imagecopyresampled(
            $dst,
            $src,
            0,
            0,
            $srcX,
            $srcY,
            self::AVATAR_SIZE,
            self::AVATAR_SIZE,
            $side,
            $side
        );
        unset($src);

        $avatarsDir = (string) $this->config->get('app.paths.avatars');
        if (!is_dir($avatarsDir)) {
            mkdir($avatarsDir, 0750, true);
        }

        $filename = sprintf('user_%d_%s.jpg', $user->id, bin2hex(random_bytes(6)));
        $targetPath = $avatarsDir . '/' . $filename;

        $saved = imagejpeg($dst, $targetPath, 88);
        unset($dst);
        if (!$saved) {
            throw new \RuntimeException('No se pudo guardar la imagen de avatar.');
        }

        $this->deleteAvatarFile($user->avatarPath);
        $this->users->updateAvatar($user->id, $filename);
        $this->auth->refreshCurrentUser();

        return $this->users->findById($user->id) ?? $user;
    }

    public function removeAvatar(User $user): User
    {
        $this->deleteAvatarFile($user->avatarPath);
        $this->users->updateAvatar($user->id, null);
        $this->auth->refreshCurrentUser();
        return $this->users->findById($user->id) ?? $user;
    }

    public function avatarFilePath(User $user): ?string
    {
        if ($user->avatarPath === null || $user->avatarPath === '') {
            return null;
        }
        $safeName = basename($user->avatarPath);
        $path = rtrim((string) $this->config->get('app.paths.avatars'), '/') . '/' . $safeName;
        return is_file($path) ? $path : null;
    }

    public function getPreferences(int $userId): UserPreferences
    {
        return $this->users->getPreferences($userId);
    }

    /**
     * @param array<string,mixed> $input
     */
    public function updatePreferences(int $userId, array $input): UserPreferences
    {
        $current = $this->users->getPreferences($userId);

        $view = (string) ($input['default_view'] ?? $current->defaultView);
        if (!in_array($view, self::VALID_VIEWS, true)) {
            $view = 'visual';
        }

        $fontScale = (string) ($input['font_scale'] ?? $current->fontScale);
        if (!in_array($fontScale, self::VALID_FONT_SCALES, true)) {
            $fontScale = 'normal';
        }

        $accentColor = (string) ($input['accent_color'] ?? $current->accentColor);
        if (!in_array($accentColor, self::VALID_ACCENT_COLORS, true)) {
            $accentColor = 'orange';
        }

        $paginationMode = (string) ($input['pagination_mode'] ?? $current->paginationMode);
        if (!in_array($paginationMode, self::VALID_PAGINATION_MODES, true)) {
            $paginationMode = 'pages';
        }

        $quality = isset($input['default_quality']) ? (int) $input['default_quality'] : $current->defaultQuality;
        if (!in_array($quality, self::VALID_QUALITIES, true)) {
            $quality = 320;
        }

        $showTech = array_key_exists('show_technical_info', $input)
            ? (!empty($input['show_technical_info']) && $input['show_technical_info'] !== '0')
            : $current->showTechnicalInfo;
        $volume = isset($input['volume'])
            ? max(0, min(100, (int) $input['volume']))
            : $current->volume;
        $crossfadeSec = isset($input['crossfade_sec'])
            ? max(0, min(12, (int) $input['crossfade_sec']))
            : $current->crossfadeSec;
        $shuffle = array_key_exists('shuffle', $input)
            ? (!empty($input['shuffle']) && $input['shuffle'] !== '0')
            : $current->shuffle;

        $repeat = (string) ($input['repeat_mode'] ?? $current->repeatMode);
        if (!in_array($repeat, self::VALID_REPEATS, true)) {
            $repeat = 'off';
        }

        return $this->users->savePreferences($userId, [
            'default_view' => $view,
            'font_scale' => $fontScale,
            'accent_color' => $accentColor,
            'pagination_mode' => $paginationMode,
            'default_quality' => $quality,
            'show_technical_info' => $showTech,
            'volume' => $volume,
            'crossfade_sec' => $crossfadeSec,
            'shuffle' => $shuffle,
            'repeat_mode' => $repeat,
        ]);
    }

    public function getPrivacy(int $userId): UserPrivacy
    {
        return $this->users->getPrivacy($userId);
    }

    /**
     * @param array<string,mixed> $input
     */
    public function updatePrivacy(int $userId, array $input): UserPrivacy
    {
        return $this->users->savePrivacy($userId, [
            'show_activity' => !empty($input['show_activity']) && $input['show_activity'] !== '0',
            'allow_follow' => !empty($input['allow_follow']) && $input['allow_follow'] !== '0',
            'show_listening' => !empty($input['show_listening']) && $input['show_listening'] !== '0',
            'show_stats' => !empty($input['show_stats']) && $input['show_stats'] !== '0',
        ]);
    }

    /** @return list<User> */
    public function listAllUsers(): array
    {
        return $this->users->listAll();
    }

    public function findUser(int $userId): ?User
    {
        return $this->users->findById($userId);
    }

    /**
     * Crea una cuenta desde el panel de administración.
     *
     * @param array<string,mixed> $input
     * @throws AuthException
     */
    public function createUserByAdmin(User $actor, array $input): User
    {
        $username = trim((string) ($input['username'] ?? ''));
        $email = strtolower(trim((string) ($input['email'] ?? '')));
        $displayName = trim((string) ($input['display_name'] ?? ''));
        if ($displayName === '') {
            $displayName = $username;
        }
        $password = (string) ($input['password'] ?? '');
        $role = (string) ($input['role'] ?? 'member');
        if (!in_array($role, self::VALID_ROLES, true)) {
            $role = 'member';
        }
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
        if (($err = ValidationHelper::validatePassword($password, $password, $minLen)) !== null) {
            $errors['password'] = $err;
        }

        if (!isset($errors['username']) && $this->users->findByUsername($username) !== null) {
            $errors['username'] = 'Ese nombre de usuario ya está en uso.';
        }
        if (!isset($errors['email']) && $this->users->findByEmail($email) !== null) {
            $errors['email'] = 'Ya existe una cuenta con ese correo electrónico.';
        }

        if ($errors !== []) {
            throw new AuthException((string) reset($errors), $errors, 422);
        }

        $created = $this->users->create([
            'username' => $username,
            'email' => $email,
            'password_hash' => $this->auth->hashPassword($password),
            'display_name' => $displayName,
            'role' => $role,
            'email_verified' => true,
            'is_active' => true,
        ]);

        $this->logger->info('Usuario creado desde administración', [
            'admin_id' => $actor->id,
            'created_user_id' => $created->id,
            'role' => $role,
        ]);

        return $created;
    }

    /**
     * Cambia el rol de un usuario, impidiendo dejar el sistema sin administradores activos.
     *
     * @throws AuthException
     */
    public function changeUserRole(User $actor, int $targetUserId, string $newRole): User
    {
        if (!in_array($newRole, self::VALID_ROLES, true)) {
            throw new AuthException('El rol indicado no es válido.');
        }

        $target = $this->users->findById($targetUserId);
        if ($target === null) {
            throw new AuthException('Usuario no encontrado.', [], 404);
        }

        if ($target->isAdmin() && $newRole !== 'admin' && $target->isActive) {
            if ($this->users->countActiveAdmins() <= 1) {
                throw new AuthException('No puedes retirar el rol de administrador al único administrador activo.');
            }
        }

        $this->users->setRole($target->id, $newRole);
        $this->logger->info('Rol de usuario modificado', [
            'admin_id' => $actor->id,
            'target_user_id' => $target->id,
            'role' => $newRole,
        ]);

        if ($actor->id === $target->id) {
            $this->auth->refreshCurrentUser();
        }

        return $this->users->findById($target->id) ?? $target;
    }

    /**
     * Activa o desactiva una cuenta de usuario.
     *
     * @throws AuthException
     */
    public function setUserActive(User $actor, int $targetUserId, bool $active): User
    {
        $target = $this->users->findById($targetUserId);
        if ($target === null) {
            throw new AuthException('Usuario no encontrado.', [], 404);
        }

        if (!$active && $target->id === $actor->id) {
            throw new AuthException('No puedes desactivar tu propia cuenta.');
        }

        if (!$active && $target->isAdmin() && $target->isActive && $this->users->countActiveAdmins() <= 1) {
            throw new AuthException('No puedes desactivar al único administrador activo.');
        }

        $this->users->setActive($target->id, $active);
        $this->logger->info('Estado de cuenta modificado', [
            'admin_id' => $actor->id,
            'target_user_id' => $target->id,
            'is_active' => $active,
        ]);

        return $this->users->findById($target->id) ?? $target;
    }

    public function unlockUser(User $actor, int $targetUserId): void
    {
        $this->users->unlock($targetUserId);
        $this->logger->info('Cuenta desbloqueada manualmente', [
            'admin_id' => $actor->id,
            'target_user_id' => $targetUserId,
        ]);
    }

    /**
     * @throws AuthException
     */
    public function resetUserPasswordByAdmin(User $actor, int $targetUserId, string $newPassword): void
    {
        $target = $this->users->findById($targetUserId);
        if ($target === null) {
            throw new AuthException('Usuario no encontrado.', [], 404);
        }
        $minLen = (int) $this->config->get('auth.password_min_length', 10);
        if (($err = ValidationHelper::validatePassword($newPassword, $newPassword, $minLen)) !== null) {
            throw new AuthException($err, ['password' => $err], 422);
        }

        $this->users->updatePassword($target->id, $this->auth->hashPassword($newPassword));
        $this->logger->info('Contraseña restablecida por administrador', [
            'admin_id' => $actor->id,
            'target_user_id' => $target->id,
        ]);
    }

    private function deleteAvatarFile(?string $avatarPath): void
    {
        if ($avatarPath === null || $avatarPath === '') {
            return;
        }
        $safe = basename($avatarPath);
        $full = rtrim((string) $this->config->get('app.paths.avatars'), '/') . '/' . $safe;
        if (is_file($full)) {
            @unlink($full);
        }
    }
}
