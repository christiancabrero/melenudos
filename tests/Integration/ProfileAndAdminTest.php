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

/**
 * Pruebas de integración de perfil de usuario, subida de avatar (GD), Gravatar,
 * preferencias, privacidad, control de roles y panel de administración.
 */
final class ProfileAndAdminTest extends IntegrationTestCase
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
            'site_name' => 'Melenudos',
            'username' => 'admin',
            'display_name' => 'Admin Principal',
            'email' => 'admin@melenudos.com',
            'password' => 'AdminClave2026!',
            'password_confirm' => 'AdminClave2026!',
            'registration_enabled' => '1',
        ]));

        return $app;
    }

    /** @param array<string,mixed> $post @param array<string,array<string,mixed>> $files */
    private function post(Application $app, string $uri, array $post = [], array $files = []): Response
    {
        $token = $app->container()->get(Csrf::class)->token();
        $post[Csrf::FIELD] = $token;
        return $app->handle(new Request('POST', $uri, [], $post, [], [], '', $files));
    }

    public function testProfileUpdateGravatarPreferencesPrivacyAndPasswordChange(): void
    {
        $app = $this->createInitializedApp();

        // Actualizar perfil + activar Gravatar
        $r = $this->post($app, '/perfil/datos', [
            'username' => 'admin_m',
            'display_name' => 'Admin M.',
            'email' => 'nuevo@melenudos.com',
            'use_gravatar' => '1',
        ]);
        $this->assertSame(302, $r->status());

        $user = $app->container()->get(AuthService::class)->currentUser();
        $this->assertNotNull($user);
        $this->assertSame('admin_m', $user->username);
        $this->assertSame('Admin M.', $user->displayName);
        $this->assertSame('nuevo@melenudos.com', $user->email);
        $this->assertTrue($user->useGravatar);
        $this->assertFalse($user->emailVerified, 'al cambiar de email requiere nueva verificación');
        $this->assertStringStartsWith('https://www.gravatar.com/avatar/', $user->avatarUrl());

        // Preferencias de vista técnica y calidad
        $this->post($app, '/perfil/preferencias', [
            'default_view' => 'technical',
            'default_quality' => '0',
            'show_technical_info' => '1',
            'volume' => '65',
            'shuffle' => '1',
            'repeat_mode' => 'all',
        ]);
        $prefs = $app->container()->get(UserRepository::class)->getPreferences($user->id);
        $this->assertSame('technical', $prefs->defaultView);
        $this->assertSame(0, $prefs->defaultQuality);
        $this->assertSame(65, $prefs->volume);
        $this->assertTrue($prefs->shuffle);
        $this->assertSame('all', $prefs->repeatMode);

        // Privacidad Playflow
        $this->post($app, '/perfil/privacidad', [
            'show_activity' => '0',
            'allow_follow' => '1',
            'show_listening' => '0',
            'show_stats' => '1',
        ]);
        $priv = $app->container()->get(UserRepository::class)->getPrivacy($user->id);
        $this->assertFalse($priv->showActivity);
        $this->assertTrue($priv->allowFollow);
        $this->assertFalse($priv->showListening);
        $this->assertTrue($priv->showStats);

        // Cambio de contraseña
        $badPass = $this->post($app, '/perfil/contrasena', [
            'current_password' => 'Incorrecta',
            'password' => 'NuevaAdmin2026!',
            'password_confirm' => 'NuevaAdmin2026!',
        ]);
        $this->assertSame(422, $badPass->status());

        $okPass = $this->post($app, '/perfil/contrasena', [
            'current_password' => 'AdminClave2026!',
            'password' => 'NuevaAdmin2026!',
            'password_confirm' => 'NuevaAdmin2026!',
        ]);
        $this->assertSame(302, $okPass->status());
    }

    public function testAvatarUploadResizingServingAndDeletion(): void
    {
        $app = $this->createInitializedApp();
        $user = $app->container()->get(AuthService::class)->currentUser();
        $this->assertNotNull($user);

        // Crear una imagen PNG real de 400x300 con GD
        $tmpPng = $this->storage . '/test-upload.png';
        $im = imagecreatetruecolor(400, 300);
        $color = imagecolorallocate($im, 255, 138, 61);
        imagefill($im, 0, 0, (int) $color);
        imagepng($im, $tmpPng);
        unset($im);

        $upload = $this->post($app, '/perfil/avatar', [], [
            'avatar' => [
                'name' => 'foto.png',
                'type' => 'image/png',
                'tmp_name' => $tmpPng,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($tmpPng),
            ],
        ]);
        $this->assertSame(302, $upload->status());

        $updated = $app->container()->get(AuthService::class)->currentUser();
        $this->assertNotNull($updated?->avatarPath);
        $this->assertStringStartsWith('/perfil/avatar/' . $user->id, (string) $updated?->avatarUrl());

        // Servir el avatar vía controlador
        $serve = $app->handle(new Request('GET', '/perfil/avatar/' . $user->id));
        $this->assertSame(200, $serve->status());
        $this->assertSame('image/jpeg', $serve->getHeader('Content-Type'));
        $imgInfo = getimagesizefromstring($serve->body());
        $this->assertNotFalse($imgInfo);
        $this->assertSame(256, $imgInfo[0]);
        $this->assertSame(256, $imgInfo[1]);

        // Rechazar un archivo de texto disfrazado de imagen
        $fakeImg = $this->storage . '/fake.jpg';
        file_put_contents($fakeImg, '<?php echo "no soy una imagen";');
        $badUpload = $this->post($app, '/perfil/avatar', [], [
            'avatar' => [
                'name' => 'fake.jpg',
                'type' => 'image/jpeg',
                'tmp_name' => $fakeImg,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($fakeImg),
            ],
        ]);
        $this->assertSame(422, $badUpload->status());

        // Eliminar el avatar personalizado
        $del = $this->post($app, '/perfil/avatar/eliminar');
        $this->assertSame(302, $del->status());
        $this->assertNull($app->container()->get(AuthService::class)->currentUser()?->avatarPath);
        $this->assertSame(404, $app->handle(new Request('GET', '/perfil/avatar/' . $user->id))->status());
    }

    public function testAdminPanelRoleEnforcementAndLastAdminProtection(): void
    {
        $app = $this->createInitializedApp();
        $repo = $app->container()->get(UserRepository::class);
        $admin = $app->container()->get(AuthService::class)->currentUser();
        $this->assertNotNull($admin);

        // El único administrador no puede quitarse el rol de admin ni desactivarse a sí mismo
        $demoteSelf = $this->post($app, '/admin/usuarios/' . $admin->id . '/rol', ['role' => 'member']);
        $this->assertSame(422, $demoteSelf->status());
        $this->assertTrue($repo->findById($admin->id)?->isAdmin());

        $deactivateSelf = $this->post($app, '/admin/usuarios/' . $admin->id . '/estado', ['is_active' => '0']);
        $this->assertSame(422, $deactivateSelf->status());

        // Crear un miembro desde el panel de administración
        $create = $this->post($app, '/admin/usuarios/crear', [
            'username' => 'invitado1',
            'display_name' => 'Invitado Familiar',
            'email' => 'invitado@melenudos.com',
            'password' => 'InvitadoClave2026!',
            'role' => 'member',
        ]);
        $this->assertSame(302, $create->status());
        $member = $repo->findByUsername('invitado1');
        $this->assertNotNull($member);
        $this->assertSame('member', $member->role);

        // Iniciar sesión como miembro y verificar que /admin devuelve 403 Forbidden
        $this->post($app, '/salir');
        $this->post($app, '/acceso', [
            'identifier' => 'invitado1',
            'password' => 'InvitadoClave2026!',
        ]);
        $forbidden = $app->handle(new Request('GET', '/admin'));
        $this->assertSame(403, $forbidden->status());

        // Verificar que la tabla user_identities funciona para futura integración OAuth
        $identity = $repo->linkIdentity($member->id, 'google', 'google-sub-12345', 'invitado@melenudos.com', ['locale' => 'es']);
        $this->assertSame('google', $identity->provider);
        $this->assertSame($member->id, $repo->findIdentity('google', 'google-sub-12345')?->userId);
    }

    public function testCrossfadePreferenceValidationAndPersistence(): void
    {
        $app = $this->createInitializedApp();
        $admin = $app->container()->get(AuthService::class)->currentUser();
        $this->assertNotNull($admin);

        // Guardar crossfade de 6 segundos
        $r = $this->post($app, '/perfil/preferencias', [
            'crossfade_sec' => '6',
        ]);
        $this->assertSame(302, $r->status());

        $prefs = $app->container()->get(UserRepository::class)->getPreferences($admin->id);
        $this->assertSame(6, $prefs->crossfadeSec);

        // Limite superior a 12s se ajusta o valida
        $this->post($app, '/perfil/preferencias', [
            'crossfade_sec' => '15',
        ]);
        $prefsMax = $app->container()->get(UserRepository::class)->getPreferences($admin->id);
        $this->assertSame(12, $prefsMax->crossfadeSec);
    }

    public function testHealthEndpointRestrictedToAdminAndMember(): void
    {
        $app = $this->createInitializedApp();
        $repo = $app->container()->get(UserRepository::class);

        // 1. Visitante sin sesión recibe 401
        $this->post($app, '/salir');
        $unauth = $app->handle(new Request('GET', '/health'));
        $this->assertSame(401, $unauth->status());

        // 2. Invitado con rol guest recibe 403
        $guest = $repo->create([
            'username' => 'guest_user',
            'display_name' => 'Guest User',
            'email' => 'guest@melenudos.com',
            'password_hash' => password_hash('GuestPass1234!', PASSWORD_DEFAULT),
            'role' => 'guest',
            'email_verified' => 1,
        ]);
        $this->post($app, '/acceso', ['identifier' => 'guest_user', 'password' => 'GuestPass1234!']);
        $forbidden = $app->handle(new Request('GET', '/health'));
        $this->assertSame(403, $forbidden->status());

        // 3. Miembro con rol member recibe 200
        $member = $repo->create([
            'username' => 'member_user',
            'display_name' => 'Member User',
            'email' => 'member@melenudos.com',
            'password_hash' => password_hash('MemberPass1234!', PASSWORD_DEFAULT),
            'role' => 'member',
            'email_verified' => 1,
        ]);
        $this->post($app, '/salir');
        $this->post($app, '/acceso', ['identifier' => 'member_user', 'password' => 'MemberPass1234!']);
        $okMember = $app->handle(new Request('GET', '/health'));
        $this->assertSame(200, $okMember->status());

        // 4. Administrador recibe 200
        $this->post($app, '/salir');
        $this->post($app, '/acceso', ['identifier' => 'admin', 'password' => 'AdminClave2026!']);
        $okAdmin = $app->handle(new Request('GET', '/health'));
        $this->assertSame(200, $okAdmin->status());
    }

    public function testAdminSettingsAndPrivateModeRestrictions(): void
    {
        $app = $this->createInitializedApp();
        $settings = $app->container()->get(\App\Services\SettingsService::class);

        // Guardar ajustes globales de meta descripción, apariencia por defecto y modo privado
        $r = $this->post($app, '/admin/ajustes', [
            'site_name' => 'Melenudos HQ',
            'site_description' => 'Servidor de música privado de alta fidelidad.',
            'default_font_scale' => 'large',
            'default_accent_color' => 'emerald',
            'private_mode' => '1',
            'restrict_playback' => '1',
            'restrict_covers' => '1',
            'restrict_info' => '1',
            'restrict_technical_audio' => '1',
        ]);
        $this->assertSame(302, $r->status());
        $this->assertTrue($settings->getBool('private_mode'));
        $this->assertTrue($settings->getBool('restrict_playback'));
        $this->assertSame('Servidor de música privado de alta fidelidad.', $settings->getString('site_description'));

        // Probar restricciones como usuario anónimo
        $this->post($app, '/salir');

        // Streaming bloqueado para anónimo (401)
        $stream = $app->handle(new Request('GET', '/stream/1'));
        $this->assertSame(401, $stream->status());

        // Portadas bloqueadas para anónimo (403)
        $cover = $app->handle(new Request('GET', '/portadas/test.jpg'));
        $this->assertSame(403, $cover->status());

        // Ficha técnica bloqueada para anónimo (403)
        $trackDetail = $app->handle(new Request('GET', '/api/canciones/1'));
        $this->assertSame(403, $trackDetail->status());
    }
}
