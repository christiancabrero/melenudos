<?php
/**
 * Estadísticas y telemetría de consumo individual de un usuario (`/admin/estadisticas/usuario/{id}`).
 * Variables: $user (\App\Models\User), $totalMinutes (float), $todayMinutes (float),
 * $monthMinutes (float), $totalPlays (int), $byArtist (list), $byAlbum (list),
 * $byTrack (list), $daily (list), $monthly (list).
 */
use App\Helpers\FormatHelper;

$totalHours = round($totalMinutes / 60, 1);
$av = $user->avatarUrl(128);
?>
<div class="page admin-stats-user-page">
    <header class="page-header">
        <div class="page-header-split">
            <div>
                <nav class="breadcrumb muted small" aria-label="Miga de pan">
                    <a href="/admin/estadisticas"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Volver a Estadísticas</a>
                    <span class="sep">/</span>
                    <a href="/admin/usuarios">Usuarios</a>
                    <span class="sep">/</span>
                    <span><?= $this->e($user->displayName) ?></span>
                </nav>
                <div class="user-hero-header">
                    <div class="user-cell-large">
                        <?php if ($av !== ''): ?>
                            <img src="<?= $this->e($av) ?>" alt="" class="avatar-lg">
                        <?php else: ?>
                            <span class="avatar-lg avatar-initials"><?= $this->e($user->initials()) ?></span>
                        <?php endif; ?>
                        <div>
                            <h1><?= $this->e($user->displayName) ?></h1>
                            <div class="user-hero-meta muted">
                                <span>@<?= $this->e($user->username) ?></span>
                                <span class="sep">•</span>
                                <span class="mono"><?= $this->e($user->email) ?></span>
                                <span class="sep">•</span>
                                <span class="badge badge-sm badge-accent mono"><?= $this->e($user->role) ?></span>
                                <?php if ($user->isActive): ?>
                                    <span class="badge badge-sm badge-ok">Activo</span>
                                <?php else: ?>
                                    <span class="badge badge-sm badge-warn">Inactivo</span>
                                <?php endif; ?>
                                <?php if ($user->invitationCode !== null && $user->invitationCode !== ''): ?>
                                    <span class="badge badge-sm" title="Campaña / Enlace de invitación"><i class="fa-solid fa-ticket" aria-hidden="true"></i> #<?= $this->e($user->invitationCode) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="header-action-btns">
                <a href="/admin/estadisticas/usuario/<?= (int) $user->id ?>/exportar?type=tracks" class="btn btn-sm" download>
                    <i class="fa-solid fa-file-csv" aria-hidden="true"></i>
                    <span>Exportar Pistas (CSV)</span>
                </a>
                <a href="/admin/estadisticas/usuario/<?= (int) $user->id ?>/exportar?type=artists" class="btn btn-ghost btn-sm" download>
                    <i class="fa-solid fa-download" aria-hidden="true"></i>
                    <span>Exportar Artistas (CSV)</span>
                </a>
            </div>
        </div>
    </header>

    <!-- Tarjetas de métricas del usuario -->
    <div class="grid-4 stats-kpi-row">
        <div class="card stat-card">
            <span class="muted stat-label">Tiempo Total Escuchado</span>
            <div class="stat-value mono"><?= number_format($totalMinutes, 1) ?> <small>min</small></div>
            <span class="stat-sub muted"><?= number_format($totalHours, 1) ?> horas reproducidas</span>
        </div>
        <div class="card stat-card">
            <span class="muted stat-label">Escuchado Hoy</span>
            <div class="stat-value mono"><?= number_format($todayMinutes, 1) ?> <small>min</small></div>
            <span class="stat-sub muted">En las últimas 24 horas</span>
        </div>
        <div class="card stat-card">
            <span class="muted stat-label">Escuchado Este Mes</span>
            <div class="stat-value mono"><?= number_format($monthMinutes, 1) ?> <small>min</small></div>
            <span class="stat-sub muted"><?= date('F Y') ?></span>
        </div>
        <div class="card stat-card">
            <span class="muted stat-label">Total de Reproducciones</span>
            <div class="stat-value mono"><?= number_format($totalPlays) ?></div>
            <span class="stat-sub muted">Pistas iniciadas o completadas</span>
        </div>
    </div>

    <!-- Top Artistas y Top Álbumes -->
    <div class="grid-2 stats-split-grid">
        <section class="card">
            <div class="card-head">
                <div class="card-head-split">
                    <h2><i class="fa-solid fa-microphone-lines accent-text" aria-hidden="true"></i> Artistas más escuchados</h2>
                    <span class="badge badge-subtle"><?= count($byArtist) ?> artistas</span>
                </div>
            </div>
            <?php if ($byArtist === []): ?>
                <p class="muted field-hint">El usuario aún no ha reproducido ningún artista.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Artista</th>
                                <th class="mono">Plays</th>
                                <th class="mono">Minutos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($byArtist as $idx => $art): ?>
                                <tr class="selectable-item">
                                    <td class="mono muted small"><?= $idx + 1 ?></td>
                                    <td>
                                        <?php if (!empty($art['artist_id'])): ?>
                                            <a href="/artistas/<?= (int) $art['artist_id'] ?>"><strong><?= $this->e($art['artist_name'] ?? 'Desconocido') ?></strong></a>
                                        <?php else: ?>
                                            <strong><?= $this->e($art['artist_name'] ?? 'Desconocido') ?></strong>
                                        <?php endif; ?>
                                    </td>
                                    <td class="mono"><?= number_format((int) ($art['total_plays'] ?? 0)) ?></td>
                                    <td class="mono"><strong><?= number_format((float) ($art['total_minutes'] ?? 0), 1) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-head">
                <div class="card-head-split">
                    <h2><i class="fa-solid fa-compact-disc accent-text" aria-hidden="true"></i> Álbumes más escuchados</h2>
                    <span class="badge badge-subtle"><?= count($byAlbum) ?> álbumes</span>
                </div>
            </div>
            <?php if ($byAlbum === []): ?>
                <p class="muted field-hint">El usuario aún no ha reproducido ningún álbum.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Álbum</th>
                                <th>Artista</th>
                                <th class="mono">Plays</th>
                                <th class="mono">Minutos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($byAlbum as $idx => $alb): ?>
                                <tr class="selectable-item">
                                    <td class="mono muted small"><?= $idx + 1 ?></td>
                                    <td>
                                        <?php if (!empty($alb['album_id'])): ?>
                                            <a href="/albumes/<?= (int) $alb['album_id'] ?>"><strong><?= $this->e($alb['album_title'] ?? 'Desconocido') ?></strong></a>
                                        <?php else: ?>
                                            <strong><?= $this->e($alb['album_title'] ?? 'Desconocido') ?></strong>
                                        <?php endif; ?>
                                    </td>
                                    <td class="muted small"><?= $this->e($alb['artist_name'] ?? 'Desconocido') ?></td>
                                    <td class="mono"><?= number_format((int) ($alb['total_plays'] ?? 0)) ?></td>
                                    <td class="mono"><strong><?= number_format((float) ($alb['total_minutes'] ?? 0), 1) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <!-- Pistas más escuchadas -->
    <section class="card">
        <div class="card-head">
            <div class="card-head-split">
                <div>
                    <h2><i class="fa-solid fa-music accent-text" aria-hidden="true"></i> Canciones más escuchadas</h2>
                    <p class="muted">Listado de las canciones con más tiempo y reproducciones por este usuario.</p>
                </div>
                <a href="/admin/estadisticas/usuario/<?= (int) $user->id ?>/exportar?type=tracks" class="btn btn-ghost btn-sm" download>
                    <i class="fa-solid fa-file-csv" aria-hidden="true"></i>
                    <span>Descargar CSV Pistas</span>
                </a>
            </div>
        </div>
        <?php if ($byTrack === []): ?>
            <p class="muted field-hint">El usuario aún no tiene reproducciones registradas.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Canción</th>
                            <th>Artista</th>
                            <th>Álbum</th>
                            <th class="mono">Plays</th>
                            <th class="mono">Minutos</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($byTrack as $idx => $tr): ?>
                            <tr class="selectable-item">
                                <td class="mono muted small"><?= $idx + 1 ?></td>
                                <td><strong><?= $this->e($tr['track_title'] ?? 'Sin título') ?></strong></td>
                                <td class="muted small"><?= $this->e($tr['artist_name'] ?? 'Desconocido') ?></td>
                                <td class="muted small"><?= $this->e($tr['album_title'] ?? 'Desconocido') ?></td>
                                <td class="mono"><?= number_format((int) ($tr['total_plays'] ?? 0)) ?></td>
                                <td class="mono"><strong><?= number_format((float) ($tr['total_minutes'] ?? 0), 1) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Historial de minutos por día y por mes -->
    <div class="grid-2 stats-split-grid">
        <section class="card">
            <div class="card-head">
                <div class="card-head-split">
                    <h2><i class="fa-solid fa-calendar-day accent-text" aria-hidden="true"></i> Actividad Diaria (últimos 30 días)</h2>
                    <span class="badge badge-subtle"><?= count($daily) ?> días con escucha</span>
                </div>
            </div>
            <?php if ($daily === []): ?>
                <p class="muted field-hint">Sin actividad en los últimos 30 días.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th class="mono">Plays</th>
                                <th class="mono">Minutos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($daily as $d): ?>
                                <tr class="selectable-item">
                                    <td class="mono"><strong><?= $this->e($d['day'] ?? $d['play_date'] ?? '') ?></strong></td>
                                    <td class="mono"><?= number_format((int) ($d['plays'] ?? $d['total_plays'] ?? 0)) ?></td>
                                    <td class="mono"><strong><?= number_format((float) ($d['minutes'] ?? $d['total_minutes'] ?? 0), 1) ?> min</strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-head">
                <div class="card-head-split">
                    <h2><i class="fa-solid fa-calendar-days accent-text" aria-hidden="true"></i> Actividad Mensual (últimos 12 meses)</h2>
                    <span class="badge badge-subtle"><?= count($monthly) ?> meses</span>
                </div>
            </div>
            <?php if ($monthly === []): ?>
                <p class="muted field-hint">Sin actividad registrada en los últimos 12 meses.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Mes</th>
                                <th class="mono">Plays</th>
                                <th class="mono">Minutos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($monthly as $m): ?>
                                <tr class="selectable-item">
                                    <td class="mono"><strong><?= $this->e($m['month'] ?? $m['play_month'] ?? '') ?></strong></td>
                                    <td class="mono"><?= number_format((int) ($m['plays'] ?? $m['total_plays'] ?? 0)) ?></td>
                                    <td class="mono"><strong><?= number_format((float) ($m['minutes'] ?? $m['total_minutes'] ?? 0), 1) ?> min</strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
