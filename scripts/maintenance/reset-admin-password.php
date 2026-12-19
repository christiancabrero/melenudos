<?php

declare(strict_types=1);

/**
 * Script de mantenimiento para restablecer la contraseña de cualquier administrador o usuario (CLI).
 *
 * Uso:
 *   php scripts/maintenance/reset-admin-password.php --list
 *   php scripts/maintenance/reset-admin-password.php [usuario_o_email] [nueva_contraseña]
 *   php scripts/maintenance/reset-admin-password.php  (modo interactivo)
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Este script solo puede ejecutarse desde la línea de comandos (CLI).\n");
    exit(1);
}

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';

use App\Core\Application;
use App\Repositories\UserRepository;
use App\Services\AuthService;

$app = Application::create($base);
/** @var UserRepository $userRepo */
$userRepo = $app->container()->get(UserRepository::class);
/** @var AuthService $authService */
$authService = $app->container()->get(AuthService::class);

$allUsers = $userRepo->listAll();
$adminUsers = array_values(array_filter($allUsers, fn ($u) => $u->role === 'admin'));

$arg1 = $argv[1] ?? null;
$arg2 = $argv[2] ?? null;

if ($arg1 === '--list' || $arg1 === '-l') {
    echo "=== Administradores de Melenudos ===\n";
    if ($adminUsers === []) {
        echo "No hay administradores registrados en la base de datos.\n";
    } else {
        foreach ($adminUsers as $admin) {
            printf("  ID: %d | Usuario: %s | Email: %s | Nombre: %s | Activo: %s\n",
                $admin->id,
                $admin->username,
                $admin->email,
                $admin->displayName,
                $admin->isActive ? 'Sí' : 'No'
            );
        }
    }
    exit(0);
}

$targetIdentifier = $arg1;
$newPassword = $arg2;

// Modo interactivo si faltan argumentos
if ($targetIdentifier === null || $targetIdentifier === '') {
    echo "=== Recuperación / Restablecimiento de Contraseña de Administrador ===\n";
    if ($adminUsers === []) {
        fwrite(STDERR, "Error: No se encontró ningún administrador en la base de datos.\n");
        exit(1);
    }

    echo "Administradores disponibles:\n";
    foreach ($adminUsers as $idx => $admin) {
        printf("  [%d] %s (%s) - %s\n", $idx + 1, $admin->username, $admin->email, $admin->displayName);
    }

    echo "\nIntroduce el usuario o email a restablecer [por defecto: {$adminUsers[0]->username}]: ";
    $inputUser = trim((string) fgets(STDIN));
    $targetIdentifier = $inputUser !== '' ? $inputUser : $adminUsers[0]->username;
}

$user = $userRepo->findByIdentifier($targetIdentifier);
if ($user === null) {
    fwrite(STDERR, "Error: No se encontró ningún usuario con nombre o correo '{$targetIdentifier}'.\n");
    echo "Puedes listar los administradores existentes con: php scripts/maintenance/reset-admin-password.php --list\n";
    exit(1);
}

if ($newPassword === null || $newPassword === '') {
    echo "Introduce la nueva contraseña para '{$user->username}' (mínimo 8 caracteres): ";
    $newPassword = trim((string) fgets(STDIN));
}

if (mb_strlen($newPassword) < 8) {
    fwrite(STDERR, "Error: La contraseña debe tener al menos 8 caracteres.\n");
    exit(1);
}

$passwordHash = $authService->hashPassword($newPassword);

// Actualizar contraseña y desbloquear usuario
$userRepo->updatePassword($user->id, $passwordHash);
$userRepo->unlock($user->id);
$userRepo->setActive($user->id, true);
$userRepo->markEmailVerified($user->id);

echo "\n✅ [OK] Contraseña restablecida con éxito para el usuario '{$user->username}' ({$user->email}).\n";
echo "   - Cuenta desbloqueada e intentos de inicio de sesión reiniciados a 0.\n";
echo "   - Correo marcado como verificado y cuenta activa.\n";
echo "   - Puedes acceder ahora en: http://127.0.0.1:8080/acceso\n\n";
