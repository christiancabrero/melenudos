<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Application;
use App\Core\Csrf;
use App\Core\Env;
use App\Core\MigrationRunner;
use App\Core\Request;
use App\Services\SettingsService;

final class HttpsAndLandingTest extends IntegrationTestCase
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

    private function createInitializedApp(): Application
    {
        $app = Application::create(dirname(__DIR__, 2), [
            'register_errors' => false,
            'session_native' => false,
        ]);

        $token = $app->container()->get(Csrf::class)->token();
        $app->handle(new Request('POST', '/instalacion', [], [
            Csrf::FIELD => $token,
            'site_name' => 'Melenudos Test',
            'username' => 'admin',
            'display_name' => 'Admin Principal',
            'email' => 'admin@melenudos.test',
            'password' => 'AdminPass1234!',
            'password_confirm' => 'AdminPass1234!',
        ]));

        return $app;
    }

    public function testHttpsEnforceRedirectsOnConfiguredDomain(): void
    {
        $app = $this->createInitializedApp();
        $settings = $app->container()->get(SettingsService::class);
        $settings->set('app_domain', 'musica.melenudos.com');
        $settings->set('force_https', true);

        // Petición HTTP no segura al dominio configurado
        $reqHttp = new Request('GET', '/biblioteca', [], [], [
            'HTTP_HOST' => 'musica.melenudos.com',
            'SERVER_PORT' => '80',
            'HTTPS' => 'off',
            'REMOTE_ADDR' => '203.0.113.10',
        ]);
        $resHttp = $app->handle($reqHttp);

        $this->assertSame(301, $resHttp->status());
        $this->assertSame('https://musica.melenudos.com/biblioteca', $resHttp->getHeader('Location'));

        // Petición ya segura por HTTPS: no debe redirigir
        $reqHttps = new Request('GET', '/biblioteca', [], [], [
            'HTTP_HOST' => 'musica.melenudos.com',
            'SERVER_PORT' => '443',
            'HTTPS' => 'on',
            'REMOTE_ADDR' => '203.0.113.10',
        ]);
        $resHttps = $app->handle($reqHttps);
        $this->assertSame(200, $resHttps->status());
    }

    public function testCustomLandingOption(): void
    {
        $app = $this->createInitializedApp();
        $settings = $app->container()->get(SettingsService::class);

        // 1. Por defecto: custom_landing_enabled es false -> / muestra el dashboard con título "Inicio"
        $resDefault = $app->handle(new Request('GET', '/'));
        $this->assertSame(200, $resDefault->status());
        $this->assertStringContainsString('Inicio', $resDefault->body());

        // 2. Activamos custom_landing_enabled
        $settings->set('custom_landing_enabled', true);
        $settings->set('custom_landing_view', 'pages/landing');

        // Ahora / debe renderizar la landing page
        $resLanding = $app->handle(new Request('GET', '/'));
        $this->assertSame(200, $resLanding->status());
        $this->assertStringContainsString('Tu música, tus reglas', $resLanding->body());
        $this->assertStringContainsString('/dashboard', $resLanding->body());

        // Y /dashboard debe mostrar el dashboard musical bajo el título "Dashboard"
        $resDashboard = $app->handle(new Request('GET', '/dashboard'));
        $this->assertSame(200, $resDashboard->status());
        $this->assertStringContainsString('Dashboard', $resDashboard->body());
    }
}
