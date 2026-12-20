<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Application;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\MigrationRunner;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\MailService;
use App\Services\SettingsService;

/**
 * Pruebas de integración del flujo de primer inicio (/instalacion), login, logout,
 * bloqueo por intentos fallidos, registro público, verificación de email y
 * recuperación de contraseña.
 */
final class SetupAndAuthTest extends IntegrationTestCase
{
    private string $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dropAllTables();

        $runner = new MigrationRunner($this->db, dirname(__DIR__, 2) . '/database/migrations');
        $runner->migrate();

        $this->storage = $this->tmpDir();
        foreach (['logs', 'sessions', 'covers', 'avatars', 'transcodes'] as $d) {
            mkdir($this->storage . '/' . $d);
        }

        Env::set('APP_ENV', 'testing');
        Env::set('STORAGE_PATH', $this->storage);
        Env::set('LIBRARY_PATH', $this->storage);
        Env::set('MAIL_TRANSPORT', 'memory');
    }

    private function createApp(): Application
    {
        return Application::create(dirname(__DIR__, 2), [
            'register_errors' => false,
            'session_native' => false,
        ]);
    }

    private function get(Application $app, string $uri, array $query = [], array $server = []): Response
    {
        return $app->handle(new Request('GET', $uri, $query, [], $server));
    }

    /** @param array<string,mixed> $post */
    private function postWithCsrf(Application $app, string $uri, array $post = [], array $server = []): Response
    {
        $token = $app->container()->get(Csrf::class)->token();
        $post[Csrf::FIELD] = $token;
        return $app->handle(new Request('POST', $uri, [], $post, $server));
    }

    public function testFirstStartupRedirectsToInstallAndCreatesAdminAccount(): void
    {
        $app = $this->createApp();

        // Sin usuarios en BD: la portada redirige a /instalacion, pero /health sigue respondiendo 200.
        $home = $this->get($app, '/');
        $this->assertSame(302, $home->status());
        $this->assertSame('/instalacion', $home->getHeader('Location'));
        $this->assertSame(200, $this->get($app, '/health')->status());

        // Pantalla de instalación
        $installPage = $this->get($app, '/instalacion');
        $this->assertSame(200, $installPage->status());
        $this->assertStringContainsString('Instalación de Melenudos', $installPage->body());
        $this->assertStringContainsString('Contraseña nueva de administración', $installPage->body());

        // Contraseña demasiado corta → 422
        $bad = $this->postWithCsrf($app, '/instalacion', [
            'site_name' => 'Melenudos',
            'username' => 'admin_test',
            'display_name' => 'Admin Test',
            'email' => 'admin@example.test',
            'password' => 'corta',
            'password_confirm' => 'corta',
        ]);
        $this->assertSame(422, $bad->status());
        $this->assertSame(0, $app->container()->get(UserRepository::class)->countAll());

        // Instalación válida → 302 a / y sesión iniciada como admin
        $ok = $this->postWithCsrf($app, '/instalacion', [
            'site_name' => 'Melenudos Familiar',
            'username' => 'admin_test',
            'display_name' => 'Admin User',
            'email' => 'admin@example.test',
            'password' => 'SuperSegura2026!',
            'password_confirm' => 'SuperSegura2026!',
            'registration_enabled' => '1',
        ]);
        $this->assertSame(302, $ok->status());
        $this->assertSame('/', $ok->getHeader('Location'));

        $auth = $app->container()->get(AuthService::class);
        $this->assertTrue($auth->check());
        $this->assertSame('admin_test', $auth->currentUser()?->username);
        $this->assertTrue($auth->currentUser()?->isAdmin());
        $this->assertTrue($auth->currentUser()?->emailVerified);
        $this->assertStringStartsWith('$argon2id$', (string) $auth->currentUser()?->passwordHash);

        // Una vez instalado, /instalacion queda bloqueado (GET redirige a /, POST devuelve 403).
        $this->assertSame(302, $this->get($app, '/instalacion')->status());
        $rePost = $this->postWithCsrf($app, '/instalacion', [
            'username' => 'otro',
            'email' => 'otro@melenudos.com',
            'password' => 'SuperSegura2026!',
            'password_confirm' => 'SuperSegura2026!',
        ]);
        $this->assertSame(403, $rePost->status());
    }

    public function testLoginLogoutAndAccountLockoutOnRepeatedFailures(): void
    {
        Env::set('AUTH_MAX_ATTEMPTS', '3');
        $app = $this->createApp();

        // Instalar admin inicial
        $this->postWithCsrf($app, '/instalacion', [
            'site_name' => 'Melenudos',
            'username' => 'admin',
            'display_name' => 'Admin',
            'email' => 'admin@melenudos.com',
            'password' => 'ClaveCorrecta2026!',
            'password_confirm' => 'ClaveCorrecta2026!',
        ]);

        // Cerrar sesión
        $logout = $this->postWithCsrf($app, '/salir');
        $this->assertSame(302, $logout->status());
        $this->assertSame('/acceso', $logout->getHeader('Location'));
        $this->assertFalse($app->container()->get(AuthService::class)->check());

        // 3 intentos fallidos bloquean la cuenta
        for ($i = 1; $i <= 3; $i++) {
            $fail = $this->postWithCsrf($app, '/acceso', [
                'identifier' => 'admin',
                'password' => 'Incorrecta' . $i,
            ]);
            $this->assertSame(401, $fail->status());
        }

        // El 4º intento, incluso con la contraseña correcta, recibe 429 (cuenta bloqueada)
        $locked = $this->postWithCsrf($app, '/acceso', [
            'identifier' => 'admin',
            'password' => 'ClaveCorrecta2026!',
        ]);
        $this->assertSame(429, $locked->status());
        $this->assertStringContainsString('bloqueada', $locked->body());

        // Desbloquear por repositorio y verificar login con correo electrónico
        $repo = $app->container()->get(UserRepository::class);
        $admin = $repo->findByUsername('admin');
        $this->assertNotNull($admin);
        $repo->unlock($admin->id);

        $loginOk = $this->postWithCsrf($app, '/acceso', [
            'identifier' => 'ADMIN@melenudos.com',
            'password' => 'ClaveCorrecta2026!',
            'redirect' => '/perfil',
        ]);
        $this->assertSame(302, $loginOk->status());
        $this->assertSame('/perfil', $loginOk->getHeader('Location'));
        $this->assertTrue($app->container()->get(AuthService::class)->check());
    }

    public function testPublicRegistrationAndEmailVerificationAndPasswordReset(): void
    {
        $app = $this->createApp();

        // Instalar con registro público DESACTIVADO
        $this->postWithCsrf($app, '/instalacion', [
            'site_name' => 'Melenudos',
            'username' => 'admin',
            'display_name' => 'Admin',
            'email' => 'admin@melenudos.com',
            'password' => 'ClaveCorrecta2026!',
            'password_confirm' => 'ClaveCorrecta2026!',
            'registration_enabled' => '0',
        ]);
        $this->postWithCsrf($app, '/salir');

        // Intento de registro público con registro desactivado → 403
        $denied = $this->postWithCsrf($app, '/registro', [
            'username' => 'familiar',
            'display_name' => 'Familiar',
            'email' => 'familiar@melenudos.com',
            'password' => 'ClaveFamiliar2026!',
            'password_confirm' => 'ClaveFamiliar2026!',
        ]);
        $this->assertSame(403, $denied->status());

        // Activar registro y registrar nuevo usuario
        $app->container()->get(\App\Services\SettingsService::class)->set('registration_enabled', true);
        $mailer = $app->container()->get(MailService::class);
        $mailer->clearOutbox();

        $reg = $this->postWithCsrf($app, '/registro', [
            'username' => 'familiar',
            'display_name' => 'Miembro Familiar',
            'email' => 'familiar@melenudos.com',
            'password' => 'ClaveFamiliar2026!',
            'password_confirm' => 'ClaveFamiliar2026!',
        ]);
        $this->assertSame(302, $reg->status());
        $this->assertSame('/perfil', $reg->getHeader('Location'));

        $user = $app->container()->get(AuthService::class)->currentUser();
        $this->assertNotNull($user);
        $this->assertSame('member', $user->role);
        $this->assertFalse($user->emailVerified);

        // Extraer token del correo enviado y verificar email
        $this->assertCount(1, $mailer->outbox());
        $body = $mailer->outbox()[0]['body'];
        $this->assertMatchesRegularExpression('/verificar-email\?token=([0-9a-f]{64})/', $body);
        preg_match('/verificar-email\?token=([0-9a-f]{64})/', $body, $matches);
        $verifyToken = $matches[1];

        $verifyResp = $this->get($app, '/verificar-email', ['token' => $verifyToken]);
        $this->assertSame(200, $verifyResp->status());
        $this->assertStringContainsString('Correo verificado', $verifyResp->body());
        $this->assertTrue($app->container()->get(AuthService::class)->refreshCurrentUser()?->emailVerified);

        // Cerrar sesión y probar recuperación de contraseña
        $this->postWithCsrf($app, '/salir');
        $mailer->clearOutbox();

        $forgot = $this->postWithCsrf($app, '/recuperar-contrasena', [
            'email' => 'familiar@melenudos.com',
        ]);
        $this->assertSame(200, $forgot->status());
        $this->assertCount(1, $mailer->outbox());

        preg_match('/restablecer-contrasena\?token=([0-9a-f]{64})/', $mailer->outbox()[0]['body'], $resetMatches);
        $resetToken = $resetMatches[1];

        $resetForm = $this->get($app, '/restablecer-contrasena', ['token' => $resetToken]);
        $this->assertSame(200, $resetForm->status());

        $resetPost = $this->postWithCsrf($app, '/restablecer-contrasena', [
            'token' => $resetToken,
            'password' => 'NuevaClaveFamiliar99!',
            'password_confirm' => 'NuevaClaveFamiliar99!',
        ]);
        $this->assertSame(302, $resetPost->status());
        $this->assertSame('/acceso', $resetPost->getHeader('Location'));

        // El token no puede reutilizarse una segunda vez
        $reuse = $this->get($app, '/restablecer-contrasena', ['token' => $resetToken]);
        $this->assertSame(400, $reuse->status());

        // Iniciar sesión con la nueva contraseña
        $loginNew = $this->postWithCsrf($app, '/acceso', [
            'identifier' => 'familiar',
            'password' => 'NuevaClaveFamiliar99!',
        ]);
        $this->assertSame(302, $loginNew->status());
        $this->assertTrue($app->container()->get(AuthService::class)->check());
    }

    public function testInstallSavesOptionalDomainPortAndHttps(): void
    {
        $app = $this->createApp();

        $ok = $this->postWithCsrf($app, '/instalacion', [
            'site_name' => 'Melenudos Studio',
            'username' => 'admin_dom',
            'display_name' => 'Admin Domain',
            'email' => 'admin@example.test',
            'password' => 'SuperSegura2026!',
            'password_confirm' => 'SuperSegura2026!',
            'app_domain' => 'https://Music.Example.COM/extra',
            'app_port' => '8443',
            'force_https' => '1',
        ]);
        $this->assertSame(302, $ok->status());

        $settings = $app->container()->get(SettingsService::class);
        $this->assertSame('music.example.com', $settings->getString('app_domain'));
        $this->assertSame(8443, $settings->getInt('app_port'));
        $this->assertTrue($settings->getBool('force_https'));
    }
}
