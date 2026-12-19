<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\HttpException;
use App\Core\PageRenderer;
use App\Core\Platform;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\User;
use App\Repositories\InvitationRepository;
use App\Repositories\ScanRepository;
use App\Repositories\TrackRepository;
use App\Services\AuthException;
use App\Services\MailService;
use App\Services\ScannerService;
use App\Services\SettingsService;
use App\Services\UserService;

/**
 * Panel de administración: ajustes globales, logo del proyecto, gestión de cuentas,
 * directorios de biblioteca y control del escáner musical.
 */
final class AdminController
{
    public function __construct(
        private readonly UserService $users,
        private readonly SettingsService $settings,
        private readonly MailService $mailer,
        private readonly ScannerService $scanner,
        private readonly ScanRepository $scans,
        private readonly TrackRepository $tracks,
        private readonly Config $config,
        private readonly PageRenderer $pages,
        private readonly Session $session,
        private readonly ?InvitationRepository $invitations = null,
    ) {
    }

    public function index(Request $request): Response
    {
        return $this->renderAdmin();
    }

    public function users(Request $request): Response
    {
        return $this->pages->render('pages/admin/users-list', [
            'title' => 'Gestión de Usuarios',
            'users' => $this->users->listAllUsers(),
            'invitationLinks' => $this->invitations?->listAll() ?? [],
        ]);
    }

    public function updateSettings(Request $request): Response
    {
        $siteName = trim((string) $request->input('site_name', 'Melenudos'));
        $siteDesc = trim((string) $request->input('site_description', 'Servidor de música personal y biblioteca multimedia privada.'));

        $appDomain = trim((string) $request->input('app_domain', ''));
        $appDomain = preg_replace('#^https?://#i', '', $appDomain) ?? $appDomain;
        $appDomain = trim($appDomain, '/');
        $appPortRaw = (int) $request->input('app_port', 8080);
        $appPort = ($appPortRaw > 0 && $appPortRaw <= 65535) ? $appPortRaw : 8080;

        $defaultFontScale = $request->input('default_font_scale');
        $defaultAccentColor = $request->input('default_accent_color');
        $defaultPaginationMode = $request->input('default_pagination_mode');
        $defaultView = $request->input('default_view');

        $rawRegMode = $request->input('registration_mode');
        if ($rawRegMode !== null && in_array((string) $rawRegMode, ['disabled', 'auto', 'manual'], true)) {
            $registrationMode = (string) $rawRegMode;
            $registrationEnabled = ($registrationMode !== 'disabled');
        } else {
            $registrationEnabled = !empty($request->input('registration_enabled'))
                && $request->input('registration_enabled') !== '0';
            $registrationMode = $registrationEnabled ? 'auto' : 'disabled';
        }

        $restrictSiteAccess = !empty($request->input('restrict_site_access'))
            && $request->input('restrict_site_access') !== '0';
        $privateMode = !empty($request->input('private_mode'))
            && $request->input('private_mode') !== '0';
        $restrictPlayback = !empty($request->input('restrict_playback'))
            && $request->input('restrict_playback') !== '0';
        $restrictFlacPlayback = !empty($request->input('restrict_flac_playback'))
            && $request->input('restrict_flac_playback') !== '0';
        $restrictPlaylists = !empty($request->input('restrict_playlists'))
            && $request->input('restrict_playlists') !== '0';
        $restrictCovers = !empty($request->input('restrict_covers'))
            && $request->input('restrict_covers') !== '0';
        $restrictInfo = !empty($request->input('restrict_info'))
            && $request->input('restrict_info') !== '0';
        $restrictTechnicalAudio = !empty($request->input('restrict_technical_audio'))
            && $request->input('restrict_technical_audio') !== '0';

        $enableFavorites = !empty($request->input('enable_favorites')) && $request->input('enable_favorites') !== '0';
        $enableRatings = !empty($request->input('enable_ratings')) && $request->input('enable_ratings') !== '0';
        $playflowChatEnabled = !empty($request->input('playflow_chat_enabled')) && $request->input('playflow_chat_enabled') !== '0';
        $enableTrackEncryption = !empty($request->input('enable_track_encryption')) && $request->input('enable_track_encryption') !== '0';

        $forceHttps = !empty($request->input('force_https')) && $request->input('force_https') !== '0';
        $customLandingEnabled = !empty($request->input('custom_landing_enabled')) && $request->input('custom_landing_enabled') !== '0';
        $customLandingView = trim((string) $request->input('custom_landing_view', 'pages/landing'));
        if ($customLandingView === '') {
            $customLandingView = 'pages/landing';
        }

        $limitTrackSecAnon = max(0, (int) $request->input('limit_track_sec_anon', 0));
        $limitTrackSecGuest = max(0, (int) $request->input('limit_track_sec_guest', 0));
        $limitTrackSecMember = max(0, (int) $request->input('limit_track_sec_member', 0));
        $limitTrackSecAdmin = max(0, (int) $request->input('limit_track_sec_admin', 0));

        $limitDailyMinAnon = max(0, (int) $request->input('limit_daily_min_anon', 0));
        $limitDailyMinGuest = max(0, (int) $request->input('limit_daily_min_guest', 0));
        $limitDailyMinMember = max(0, (int) $request->input('limit_daily_min_member', 0));
        $limitDailyMinAdmin = max(0, (int) $request->input('limit_daily_min_admin', 0));

        try {
            $this->settings->set('site_name', $siteName);
            $this->settings->set('site_description', $siteDesc);
            $this->settings->set('app_domain', $appDomain);
            $this->settings->set('app_port', $appPort);
            $this->settings->set('force_https', $forceHttps);
            $this->settings->set('custom_landing_enabled', $customLandingEnabled);
            $this->settings->set('custom_landing_view', $customLandingView);
            if (is_string($defaultFontScale) && in_array($defaultFontScale, ['small', 'normal', 'large', 'xlarge'], true)) {
                $this->settings->set('default_font_scale', $defaultFontScale);
            }
            if (is_string($defaultAccentColor) && in_array($defaultAccentColor, ['orange', 'emerald', 'blue', 'violet', 'rose', 'amber', 'cyan'], true)) {
                $this->settings->set('default_accent_color', $defaultAccentColor);
            }
            if (is_string($defaultPaginationMode) && in_array($defaultPaginationMode, ['pages', 'infinite'], true)) {
                $this->settings->set('default_pagination_mode', $defaultPaginationMode);
            }
            if (is_string($defaultView) && in_array($defaultView, ['visual', 'technical', 'dir_visual', 'dir_technical'], true)) {
                $this->settings->set('default_view', $defaultView);
            }
            $this->settings->set('registration_enabled', $registrationEnabled);
            $this->settings->set('registration_mode', $registrationMode);
            $this->settings->set('restrict_site_access', $restrictSiteAccess);
            $this->settings->set('private_mode', $privateMode);
            $this->settings->set('restrict_playback', $restrictPlayback);
            $this->settings->set('restrict_flac_playback', $restrictFlacPlayback);
            $this->settings->set('restrict_playlists', $restrictPlaylists);
            $this->settings->set('restrict_covers', $restrictCovers);
            $this->settings->set('restrict_info', $restrictInfo);
            $this->settings->set('restrict_technical_audio', $restrictTechnicalAudio);

            $this->settings->set('enable_favorites', $enableFavorites);
            $this->settings->set('enable_ratings', $enableRatings);
            $this->settings->set('playflow_chat_enabled', $playflowChatEnabled);
            $this->settings->set('enable_track_encryption', $enableTrackEncryption);

            $this->settings->set('limit_track_sec_anon', $limitTrackSecAnon);
            $this->settings->set('limit_track_sec_guest', $limitTrackSecGuest);
            $this->settings->set('limit_track_sec_member', $limitTrackSecMember);
            $this->settings->set('limit_track_sec_admin', $limitTrackSecAdmin);

            $this->settings->set('limit_daily_min_anon', $limitDailyMinAnon);
            $this->settings->set('limit_daily_min_guest', $limitDailyMinGuest);
            $this->settings->set('limit_daily_min_member', $limitDailyMinMember);
            $this->settings->set('limit_daily_min_admin', $limitDailyMinAdmin);

            $this->session->set('_flash', [
                'type' => 'info',
                'message' => 'Ajustes globales del sistema guardados.',
            ]);
            return Response::redirect('/admin');
        } catch (\InvalidArgumentException $e) {
            return $this->renderAdmin($e->getMessage(), [], 422);
        }
    }

    public function updateLogo(Request $request): Response
    {
        $file = $request->file('logo');
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return $this->renderAdmin('Selecciona una imagen válida para el logo del proyecto.', [], 422);
        }
        $tmpPath = (string) ($file['tmp_name'] ?? '');
        $size = (int) ($file['size'] ?? 0);
        if ($tmpPath === '' || !is_file($tmpPath) || $size <= 0 || $size > 5_242_880) {
            return $this->renderAdmin('La imagen del logo no es válida o supera los 5 MB.', [], 422);
        }
        $info = @getimagesize($tmpPath);
        if ($info === false) {
            return $this->renderAdmin('El archivo subido no es una imagen reconocida.', [], 422);
        }
        [$width, $height, $type] = $info;
        $src = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($tmpPath),
            IMAGETYPE_PNG => @imagecreatefrompng($tmpPath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmpPath) : false,
            default => false,
        };
        if ($src === false || $width < 8 || $height < 8) {
            return $this->renderAdmin('Usa una imagen JPEG, PNG o WebP válida para el logo.', [], 422);
        }

        $maxSide = 160;
        if ($width > $maxSide || $height > $maxSide) {
            if ($width >= $height) {
                $dstW = $maxSide;
                $dstH = max(1, (int) round($height * ($maxSide / $width)));
            } else {
                $dstH = $maxSide;
                $dstW = max(1, (int) round($width * ($maxSide / $height)));
            }
        } else {
            $dstW = $width;
            $dstH = $height;
        }

        $dst = imagecreatetruecolor($dstW, $dstH);
        if ($dst === false) {
            unset($src);
            return $this->renderAdmin('No se pudo procesar el logo.', [], 500);
        }
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefill($dst, 0, 0, (int) $transparent);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $width, $height);
        unset($src);

        $coversDir = rtrim((string) $this->config->get('app.paths.covers'), '/');
        if (!is_dir($coversDir)) {
            mkdir($coversDir, 0750, true);
        }
        $logoFile = $coversDir . '/site-logo.png';
        $ok = @imagepng($dst, $logoFile, 6);
        unset($dst);
        if (!$ok) {
            return $this->renderAdmin('No se pudo guardar el logo en disco.', [], 500);
        }

        $this->settings->set('site_logo', (string) time());
        $this->session->set('_flash', [
            'type' => 'info',
            'message' => 'Logo del proyecto actualizado.',
        ]);
        return Response::redirect('/admin');
    }

    public function deleteLogo(Request $request): Response
    {
        $coversDir = rtrim((string) $this->config->get('app.paths.covers'), '/');
        $logoFile = $coversDir . '/site-logo.png';
        if (is_file($logoFile)) {
            @unlink($logoFile);
        }
        $this->settings->set('site_logo', '');
        $this->session->set('_flash', [
            'type' => 'info',
            'message' => 'Logo personalizado eliminado. Se ha restaurado el icono oficial de Melenudos por defecto.',
        ]);
        return Response::redirect('/admin');
    }

    public function siteLogo(Request $request): Response
    {
        $coversDir = rtrim((string) $this->config->get('app.paths.covers'), '/');
        $logoFile = $coversDir . '/site-logo.png';
        if (!is_file($logoFile)) {
            throw new HttpException(404);
        }
        $bytes = (string) file_get_contents($logoFile);
        return new Response($bytes, 200, [
            'Content-Type' => 'image/png',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function uploadFavicon(Request $request): Response
    {
        try {
            $file = $request->file('favicon');
            if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $this->session->set('_flash', [
                    'type' => 'error',
                    'message' => 'Selecciona un archivo de favicon válido.',
                ]);
                return Response::redirect('/admin');
            }

            $tmpPath = (string) ($file['tmp_name'] ?? '');
            $size = (int) ($file['size'] ?? 0);
            if ($size <= 0 || $size > 2_097_152) { // máx 2MB
                $this->session->set('_flash', [
                    'type' => 'error',
                    'message' => 'El favicon no puede superar los 2 MB.',
                ]);
                return Response::redirect('/admin');
            }

            $imgData = @file_get_contents($tmpPath);
            if ($imgData === false || $imgData === '') {
                $this->session->set('_flash', [
                    'type' => 'error',
                    'message' => 'Archivo ilegible o dañado.',
                ]);
                return Response::redirect('/admin');
            }

            $src = @imagecreatefromstring($imgData);
            if ($src === false) {
                $this->session->set('_flash', [
                    'type' => 'error',
                    'message' => 'El archivo no es una imagen reconocida (PNG, ICO, JPG, WebP).',
                ]);
                return Response::redirect('/admin');
            }

            $width = imagesx($src);
            $height = imagesy($src);
            $dst = imagecreatetruecolor(64, 64);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $trans = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefill($dst, 0, 0, (int) $trans);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, 64, 64, $width, $height);
            unset($src);

            $coversDir = rtrim((string) $this->config->get('app.paths.covers'), '/');
            if (!is_dir($coversDir)) {
                @mkdir($coversDir, 0750, true);
            }
            $favFile = $coversDir . '/site-favicon.png';
            $ok = @imagepng($dst, $favFile, 8);
            unset($dst);
            if (!$ok) {
                $this->session->set('_flash', [
                    'type' => 'error',
                    'message' => 'No se pudo guardar el archivo favicon en disco.',
                ]);
                return Response::redirect('/admin');
            }

            $this->settings->set('site_favicon', (string) time());
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => 'Favicon del sitio actualizado correctamente.',
            ]);
            return Response::redirect('/admin');
        } catch (\Throwable $e) {
            $this->session->set('_flash', [
                'type' => 'error',
                'message' => 'Error al procesar el favicon: ' . $e->getMessage(),
            ]);
            return Response::redirect('/admin');
        }
    }

    public function deleteFavicon(Request $request): Response
    {
        $coversDir = rtrim((string) $this->config->get('app.paths.covers'), '/');
        $favFile = $coversDir . '/site-favicon.png';
        if (is_file($favFile)) {
            @unlink($favFile);
        }
        $this->settings->set('site_favicon', '');
        $this->session->set('_flash', [
            'type' => 'info',
            'message' => 'Favicon eliminado.',
        ]);
        return Response::redirect('/admin');
    }

    public function siteFavicon(Request $request): Response
    {
        $coversDir = rtrim((string) $this->config->get('app.paths.covers'), '/');
        $favFile = $coversDir . '/site-favicon.png';
        if (!is_file($favFile)) {
            throw new HttpException(404);
        }
        $bytes = (string) file_get_contents($favFile);
        return new Response($bytes, 200, [
            'Content-Type' => 'image/png',
            'Content-Length' => (string) strlen($bytes),
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function updateAppearance(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->attribute('user');
        $input = $request->all();
        $this->users->updatePreferences($admin->id, $input);

        // Si en el formulario de apariencia de /admin se envían valores o se marca aplicar como predeterminados globales
        $applyGlobal = !array_key_exists('apply_global_defaults', $input)
            || (!empty($input['apply_global_defaults']) && $input['apply_global_defaults'] !== '0');
        if ($applyGlobal) {
            $fontScale = (string) ($input['default_font_scale'] ?? $input['font_scale'] ?? '');
            if (in_array($fontScale, ['small', 'normal', 'large', 'xlarge'], true)) {
                $this->settings->set('default_font_scale', $fontScale);
            }
            $accentColor = (string) ($input['default_accent_color'] ?? $input['accent_color'] ?? '');
            if (in_array($accentColor, ['orange', 'emerald', 'blue', 'violet', 'rose', 'amber', 'cyan'], true)) {
                $this->settings->set('default_accent_color', $accentColor);
            }
            $paginationMode = (string) ($input['default_pagination_mode'] ?? $input['pagination_mode'] ?? '');
            if (in_array($paginationMode, ['pages', 'infinite'], true)) {
                $this->settings->set('default_pagination_mode', $paginationMode);
            }
            $defaultView = (string) ($input['default_view'] ?? '');
            if (in_array($defaultView, ['visual', 'technical', 'dir_visual', 'dir_technical'], true)) {
                $this->settings->set('default_view', $defaultView);
            }
        }

        $this->session->set('_flash', [
            'type' => 'info',
            'message' => 'Opciones de apariencia y paginación actualizadas.',
        ]);
        return Response::redirect('/admin');
    }

    public function addLibraryRoot(Request $request): Response
    {
        $rawPath = trim((string) $request->input('path', ''));
        $label = trim((string) $request->input('label', ''));
        if ($rawPath === '') {
            return $this->renderAdmin('Introduce la ruta física del directorio musical.', [], 422);
        }

        $expanded = Platform::expandPath($rawPath);
        if (!is_dir($expanded) || !is_readable($expanded)) {
            return $this->renderAdmin("El directorio «{$expanded}» no existe o no tiene permisos de lectura.", [], 422);
        }

        $root = $this->scans->addRoot($expanded, $label !== '' ? $label : basename($expanded));
        $this->session->set('_flash', [
            'type' => 'info',
            'message' => "Directorio «{$root->label}» ({$root->path}) añadido.",
        ]);
        return Response::redirect('/admin');
    }

    public function toggleLibraryRoot(Request $request): Response
    {
        $id = (int) $request->param('id', '0');
        $active = (string) $request->input('is_active', '0') === '1';
        $this->scans->setRootActive($id, $active);
        $this->session->set('_flash', [
            'type' => 'info',
            'message' => $active ? 'Directorio de biblioteca activado.' : 'Directorio de biblioteca desactivado.',
        ]);
        return Response::redirect('/admin');
    }

    public function startScan(Request $request): Response
    {
        $type = strtolower((string) $request->input('scan_type', 'incremental'));
        if (!in_array($type, ['incremental', 'full', 'verify'], true)) {
            $type = 'incremental';
        }
        $rootId = (int) $request->input('root_id', '0');
        $rootId = $rootId > 0 ? $rootId : null;
        $sync = (string) $request->input('sync', '0') === '1';

        if ($this->scanner->isScanRunning()) {
            $this->session->set('_flash', [
                'type' => 'error',
                'message' => 'Ya hay un escaneo de biblioteca ejecutándose.',
            ]);
            return Response::redirect('/admin');
        }

        if ($sync) {
            $job = $this->scanner->run($type, $rootId);
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => "Escaneo #{$job->id} completado: {$job->filesProcessed} procesados, {$job->filesSkipped} omitidos, {$job->filesErrored} errores.",
            ]);
        } else {
            $this->scanner->launchBackgroundScan($type, $rootId);
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => "Escaneo ({$type}) iniciado en segundo plano.",
            ]);
        }

        return Response::redirect('/admin');
    }

    public function scanStatusJson(Request $request): Response
    {
        $latest = $this->scans->latestJob();
        $errors = $latest !== null ? $this->scans->errorsForJob($latest->id, 30) : [];

        return Response::json([
            'is_running' => $this->scanner->isScanRunning(),
            'latest_job' => $latest?->toArray(),
            'recent_errors' => $errors,
            'summary' => $this->tracks->summaryCounts(),
        ]);
    }

    public function createUser(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->attribute('user');
        try {
            $created = $this->users->createUserByAdmin($admin, $request->all());
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => "Cuenta «{$created->username}» creada correctamente.",
            ]);
            return Response::redirect('/admin');
        } catch (AuthException $e) {
            return $this->renderAdmin($e->getMessage(), $e->errors(), 422);
        }
    }

    public function updateRole(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->attribute('user');
        $targetId = (int) $request->param('id', '0');
        $role = (string) $request->input('role', '');

        try {
            $updated = $this->users->changeUserRole($admin, $targetId, $role);
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => "Rol de «{$updated->username}» actualizado a {$updated->roleLabel()}.",
            ]);
            return Response::redirect('/admin');
        } catch (AuthException $e) {
            return $this->renderAdmin($e->getMessage(), [], $e->getCode() === 404 ? 404 : 422);
        }
    }

    public function updateStatus(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->attribute('user');
        $targetId = (int) $request->param('id', '0');
        $active = (string) $request->input('is_active', '0') === '1';

        try {
            $updated = $this->users->setUserActive($admin, $targetId, $active);
            $stateText = $updated->isActive ? 'activada' : 'desactivada';
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => "Cuenta «{$updated->username}» {$stateText}.",
            ]);
            return Response::redirect('/admin');
        } catch (AuthException $e) {
            return $this->renderAdmin($e->getMessage(), [], $e->getCode() === 404 ? 404 : 422);
        }
    }

    public function unlockUser(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->attribute('user');
        $targetId = (int) $request->param('id', '0');
        $this->users->unlockUser($admin, $targetId);
        $this->session->set('_flash', [
            'type' => 'info',
            'message' => 'Cuenta desbloqueada y contador de intentos reiniciado.',
        ]);
        return Response::redirect('/admin');
    }

    public function resetUserPassword(Request $request): Response
    {
        /** @var User $admin */
        $admin = $request->attribute('user');
        $targetId = (int) $request->param('id', '0');
        $newPassword = (string) $request->input('password', '');

        try {
            $this->users->resetUserPasswordByAdmin($admin, $targetId, $newPassword);
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => 'Contraseña restablecida correctamente.',
            ]);
            return Response::redirect('/admin');
        } catch (AuthException $e) {
            return $this->renderAdmin($e->getMessage(), $e->errors(), $e->getCode() === 404 ? 404 : 422);
        }
    }

    public function createInvitation(Request $request): Response
    {
        if ($this->invitations === null) {
            return Response::redirect('/admin');
        }
        /** @var User $admin */
        $admin = $request->attribute('user');
        $code = trim((string) $request->input('code', ''));
        $label = trim((string) $request->input('label', ''));
        $maxUses = max(0, (int) $request->input('max_uses', 0));

        if ($code === '') {
            $code = $this->invitations->generateRandomCode();
        }

        try {
            $this->invitations->create($code, $label, $maxUses, $admin?->id);
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => "Enlace de invitación/marketing «{$code}» creado correctamente.",
            ]);
        } catch (\Throwable $e) {
            $this->session->set('_flash', [
                'type' => 'error',
                'message' => 'No se pudo crear el enlace (quizás el código ya exista).',
            ]);
        }
        return Response::redirect('/admin');
    }

    public function regenerateInvitation(Request $request): Response
    {
        if ($this->invitations === null) {
            return Response::redirect('/admin');
        }
        $id = (int) $request->param('id', '0');
        $newCode = trim((string) $request->input('code', ''));
        $updated = $this->invitations->regenerateCode($id, $newCode !== '' ? $newCode : null);
        if ($updated !== null) {
            $this->session->set('_flash', [
                'type' => 'info',
                'message' => "Código de invitación regenerado: «{$updated->code}».",
            ]);
        }
        return Response::redirect('/admin');
    }

    public function toggleInvitation(Request $request): Response
    {
        if ($this->invitations === null) {
            return Response::redirect('/admin');
        }
        $id = (int) $request->param('id', '0');
        $this->invitations->toggleActive($id);
        $this->session->set('_flash', [
            'type' => 'info',
            'message' => 'Estado del enlace de invitación actualizado.',
        ]);
        return Response::redirect('/admin');
    }

    public function deleteInvitation(Request $request): Response
    {
        if ($this->invitations === null) {
            return Response::redirect('/admin');
        }
        $id = (int) $request->param('id', '0');
        $this->invitations->delete($id);
        $this->session->set('_flash', [
            'type' => 'info',
            'message' => 'Enlace de invitación eliminado.',
        ]);
        return Response::redirect('/admin');
    }

    /** @param array<string,string> $errors */
    private function renderAdmin(
        ?string $errorMessage = null,
        array $errors = [],
        int $status = 200,
    ): Response {
        $hasTracks = $this->tracks->hasTracksTable();
        if ($hasTracks) {
            $this->scanner->ensureDefaultRoot();
        }
        $latestJob = $hasTracks ? $this->scans->latestJob() : null;
        $recentErrors = ($hasTracks && $latestJob !== null) ? $this->scans->errorsForJob($latestJob->id, 25) : [];

        $regEnabled = $this->settings->getBool('registration_enabled');
        $regMode = $this->settings->getString('registration_mode');
        if (!$regEnabled) {
            $regMode = 'disabled';
        } elseif (!in_array($regMode, ['auto', 'manual'], true)) {
            $regMode = 'auto';
        }

        $invitationLinks = $this->invitations?->listAll() ?? [];

        return $this->pages->render('pages/admin/users', [
            'title' => 'Administración',
            'users' => $this->users->listAllUsers(),
            'siteName' => $this->settings->getString('site_name'),
            'siteDescription' => $this->settings->getString('site_description'),
            'siteLogo' => $this->settings->getString('site_logo'),
            'siteFavicon' => $this->settings->getString('site_favicon'),
            'appDomain' => $this->settings->getString('app_domain'),
            'appPort' => $this->settings->getInt('app_port'),
            'appOrigin' => $this->settings->formatOrigin(),
            'forceHttps' => $this->settings->getBool('force_https'),
            'customLandingEnabled' => $this->settings->getBool('custom_landing_enabled'),
            'customLandingView' => $this->settings->getString('custom_landing_view'),
            'defaultFontScale' => (string) $this->settings->get('default_font_scale'),
            'defaultAccentColor' => (string) $this->settings->get('default_accent_color'),
            'defaultPaginationMode' => (string) $this->settings->get('default_pagination_mode'),
            'defaultView' => (string) $this->settings->get('default_view'),
            'registrationEnabled' => $regEnabled,
            'registrationMode' => $regMode,
            'restrictSiteAccess' => $this->settings->getBool('restrict_site_access'),
            'privateMode' => $this->settings->getBool('private_mode'),
            'restrictPlayback' => $this->settings->getBool('restrict_playback'),
            'restrictFlacPlayback' => $this->settings->getBool('restrict_flac_playback'),
            'restrictPlaylists' => $this->settings->getBool('restrict_playlists'),
            'restrictCovers' => $this->settings->getBool('restrict_covers'),
            'restrictInfo' => $this->settings->getBool('restrict_info'),
            'restrictTechnicalAudio' => $this->settings->getBool('restrict_technical_audio'),
            'enableFavorites' => $this->settings->getBool('enable_favorites'),
            'enableRatings' => $this->settings->getBool('enable_ratings'),
            'playflowChatEnabled' => $this->settings->getBool('playflow_chat_enabled'),
            'enableTrackEncryption' => $this->settings->getBool('enable_track_encryption'),
            'limitTrackSecAnon' => (int) $this->settings->get('limit_track_sec_anon'),
            'limitTrackSecGuest' => (int) $this->settings->get('limit_track_sec_guest'),
            'limitTrackSecMember' => (int) $this->settings->get('limit_track_sec_member'),
            'limitTrackSecAdmin' => (int) $this->settings->get('limit_track_sec_admin'),
            'limitDailyMinAnon' => (int) $this->settings->get('limit_daily_min_anon'),
            'limitDailyMinGuest' => (int) $this->settings->get('limit_daily_min_guest'),
            'limitDailyMinMember' => (int) $this->settings->get('limit_daily_min_member'),
            'limitDailyMinAdmin' => (int) $this->settings->get('limit_daily_min_admin'),
            'invitationLinks' => $invitationLinks,
            'mailTransport' => $this->mailer->effectiveTransport(),
            'hasSmtpCredentials' => $this->mailer->hasSmtpCredentials(),
            'libraryRoots' => $hasTracks ? $this->scans->listRoots(false) : [],
            'latestScanJob' => $latestJob,
            'isScanRunning' => $hasTracks && $this->scanner->isScanRunning(),
            'scanErrors' => $recentErrors,
            'librarySummary' => $this->tracks->summaryCounts(),
            'errorMessage' => $errorMessage,
            'errors' => $errors,
        ], $status);
    }
}
