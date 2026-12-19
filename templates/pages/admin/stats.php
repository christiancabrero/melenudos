<?php
/**
 * Panel de estadísticas, telemetría y campañas de marketing (`/admin/estadisticas`).
 * Variables: $totalMinutes (float), $byArtist (list), $byAlbum (list), $byTrack (list),
 * $usersStats (list), $invitations (list), $currentUser (App\Models\User).
 */
use App\Helpers\FormatHelper;

$totalHours = round($totalMinutes / 60, 1);
?>
<div class="page admin-stats-page">
    <header class="page-header">
        <div class="page-header-split">
            <div>
                <h1><i class="fa-solid fa-chart-pie accent-text" aria-hidden="true"></i> Estadísticas y Telemetría</h1>
                <p class="lead">Consumo de audio global, métricas por artista/álbum y usuarios por enlaces de marketing e invitaciones.</p>
            </div>
            <div class="header-action-btns">
                <a href="/admin/estadisticas/exportar?type=users" class="btn btn-sm" download>
                    <i class="fa-solid fa-file-csv" aria-hidden="true"></i>
                    <span>Exportar Usuarios (CSV)</span>
                </a>
                <a href="/admin/estadisticas/exportar?type=tracks" class="btn btn-ghost btn-sm" download>
                    <i class="fa-solid fa-download" aria-hidden="true"></i>
                    <span>Exportar Pistas (CSV)</span>
                </a>
            </div>
        </div>
    </header>

    <!-- Resumen numérico principal -->
    <div class="grid-4 stats-kpi-row">
        <div class="card stat-card">
            <span class="muted stat-label">Tiempo total escuchado</span>
            <div class="stat-value mono"><?= number_format($totalMinutes, 1) ?> <small>min</small></div>
            <span class="stat-sub muted"><?= number_format($totalHours, 1) ?> horas de reproducción</span>
        </div>
        <div class="card stat-card">
            <span class="muted stat-label">Usuarios registrados</span>
            <div class="stat-value mono"><?= count($usersStats) ?></div>
            <span class="stat-sub muted">Cuentas creadas en el servidor</span>
        </div>
        <div class="card stat-card">
            <span class="muted stat-label">Campañas / Enlaces</span>
            <div class="stat-value mono"><?= count($invitations) ?></div>
            <span class="stat-sub muted">Invitaciones de marketing creadas</span>
        </div>
        <div class="card stat-card">
            <span class="muted stat-label">Top Artista más escuchado</span>
            <div class="stat-value truncate" title="<?= $this->e($byArtist[0]['artist_name'] ?? '—') ?>">
                <?= $this->e($byArtist[0]['artist_name'] ?? '—') ?>
            </div>
            <span class="stat-sub muted"><?= number_format((float) ($byArtist[0]['total_minutes'] ?? 0), 1) ?> min reproducidos</span>
        </div>
    </div>

    <!-- Usuarios por campaña / enlace de invitación -->
    <section class="card" id="stats-users-section">
        <div class="card-head">
            <div class="card-head-split">
                <div>
                    <h2><i class="fa-solid fa-users accent-text" aria-hidden="true"></i> Usuarios y Campañas de Registro</h2>
                    <p class="muted">Usuarios registrados, su enlace de procedencia, preferencias personales y tiempo de escucha.</p>
                </div>
                <a href="/admin/estadisticas/exportar?type=users" class="btn btn-ghost btn-sm" download>
                    <i class="fa-solid fa-file-csv" aria-hidden="true"></i>
                    <span>Descargar CSV</span>
                </a>
            </div>
        </div>

        <?php if ($usersStats === []): ?>
            <p class="muted field-hint">No hay usuarios registrados.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Usuario</th>
                            <th>Email</th>
                            <th class="is-sortable" data-sort-type="text">Campaña / Invitación <span class="sort-indicator"><i class="fa-solid fa-sort"></i></span></th>
                            <th>Color de Énfasis</th>
                            <th>Tamaño Fuente</th>
                            <th class="is-sortable mono" data-sort-type="num">Escucha (min) <span class="sort-indicator"><i class="fa-solid fa-sort"></i></span></th>
                            <th class="is-sortable" data-sort-type="text">Fecha registro <span class="sort-indicator"><i class="fa-solid fa-sort"></i></span></th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usersStats as $u):
                            $userMins = round(((int) ($u['total_played_seconds'] ?? 0)) / 60, 1);
                            $uObj = \App\Models\User::fromRow($u);
                            $av = $uObj->avatarUrl(64);
                            $accent = (string) ($u['accent_color'] ?? 'orange');
                            $font = (string) ($u['font_scale'] ?? 'normal');
                        ?>
                            <tr class="selectable-item">
                                <td>
                                    <div class="user-cell">
                                        <?php if ($av !== ''): ?>
                                            <img src="<?= $this->e($av) ?>" alt="" class="avatar-sm">
                                        <?php else: ?>
                                            <span class="avatar-sm avatar-initials"><?= $this->e($uObj->initials()) ?></span>
                                        <?php endif; ?>
                                        <div>
                                            <a href="/admin/estadisticas/usuario/<?= (int) $u['id'] ?>"><strong><?= $this->e($u['display_name']) ?></strong></a>
                                            <div class="muted small">@<?= $this->e($u['username']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="muted mono small"><?= $this->e($u['email']) ?></td>
                                <td>
                                    <?php if (!empty($u['invitation_code'])): ?>
                                        <span class="badge badge-sm badge-ok" title="Campaña / Enlace de invitación">
                                            <i class="fa-solid fa-ticket" aria-hidden="true"></i> <?= $this->e($u['invitation_code']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="muted small">Directo / Orgánico</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="accent-sample-pill accent-pill-<?= $this->e($accent) ?>" title="Color: <?= $this->e($accent) ?>">
                                        <span class="accent-dot"></span>
                                        <span class="capitalize"><?= $this->e($accent) ?></span>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge badge-sm"><?= $this->e($font) ?></span>
                                </td>
                                <td class="mono">
                                    <strong><?= number_format($userMins, 1) ?></strong>
                                </td>
                                <td class="muted small mono">
                                    <?= substr((string) ($u['created_at'] ?? ''), 0, 10) ?>
                                </td>
                                <td>
                                    <a href="/admin/estadisticas/usuario/<?= (int) $u['id'] ?>" class="btn btn-ghost btn-sm" title="Ver telemetría detallada del usuario">
                                        <i class="fa-solid fa-chart-line" aria-hidden="true"></i>
                                        <span>Detalles</span>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Métricas por Artista, Álbum y Pista -->
    <div class="grid-3">
        <!-- Top Artistas -->
        <section class="card">
            <div class="card-head">
                <div class="card-head-split">
                    <h3><i class="fa-solid fa-microphone-lines accent-text" aria-hidden="true"></i> Por Artista</h3>
                    <a href="/admin/estadisticas/exportar?type=artists" class="btn btn-ghost btn-sm" download title="Exportar artistas a CSV">
                        <i class="fa-solid fa-download"></i>
                    </a>
                </div>
            </div>
            <?php if ($byArtist === []): ?>
                <p class="muted field-hint">Sin reproducciones registradas.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Artista</th>
                                <th class="mono">Plays</th>
                                <th class="mono">Minutos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($byArtist as $row): ?>
                                <tr>
                                    <td>
                                        <?php if (!empty($row['artist_id'])): ?>
                                            <a href="/artistas/<?= (int) $row['artist_id'] ?>"><strong><?= $this->e($row['artist_name']) ?></strong></a>
                                        <?php else: ?>
                                            <strong><?= $this->e($row['artist_name']) ?></strong>
                                        <?php endif; ?>
                                    </td>
                                    <td class="mono muted"><?= (int) ($row['total_plays'] ?? 0) ?></td>
                                    <td class="mono accent-text"><strong><?= number_format((float) ($row['total_minutes'] ?? 0), 1) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- Top Álbumes -->
        <section class="card">
            <div class="card-head">
                <div class="card-head-split">
                    <h3><i class="fa-solid fa-compact-disc accent-text" aria-hidden="true"></i> Por Álbum</h3>
                    <a href="/admin/estadisticas/exportar?type=albums" class="btn btn-ghost btn-sm" download title="Exportar álbumes a CSV">
                        <i class="fa-solid fa-download"></i>
                    </a>
                </div>
            </div>
            <?php if ($byAlbum === []): ?>
                <p class="muted field-hint">Sin reproducciones registradas.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Álbum</th>
                                <th class="mono">Plays</th>
                                <th class="mono">Minutos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($byAlbum as $row): ?>
                                <tr>
                                    <td>
                                        <?php if (!empty($row['album_id'])): ?>
                                            <a href="/albumes/<?= (int) $row['album_id'] ?>"><strong><?= $this->e($row['album_title']) ?></strong></a>
                                        <?php else: ?>
                                            <strong><?= $this->e($row['album_title']) ?></strong>
                                        <?php endif; ?>
                                        <div class="muted small"><?= $this->e($row['artist_name'] ?? '') ?></div>
                                    </td>
                                    <td class="mono muted"><?= (int) ($row['total_plays'] ?? 0) ?></td>
                                    <td class="mono accent-text"><strong><?= number_format((float) ($row['total_minutes'] ?? 0), 1) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- Top Canciones -->
        <section class="card">
            <div class="card-head">
                <div class="card-head-split">
                    <h3><i class="fa-solid fa-music accent-text" aria-hidden="true"></i> Por Canción</h3>
                    <a href="/admin/estadisticas/exportar?type=tracks" class="btn btn-ghost btn-sm" download title="Exportar pistas a CSV">
                        <i class="fa-solid fa-download"></i>
                    </a>
                </div>
            </div>
            <?php if ($byTrack === []): ?>
                <p class="muted field-hint">Sin reproducciones registradas.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Canción</th>
                                <th class="mono">Plays</th>
                                <th class="mono">Minutos</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($byTrack as $row): ?>
                                <tr>
                                    <td>
                                        <strong><?= $this->e($row['track_title']) ?></strong>
                                        <div class="muted small"><?= $this->e($row['artist_name'] ?? '') ?></div>
                                    </td>
                                    <td class="mono muted"><?= (int) ($row['total_plays'] ?? 0) ?></td>
                                    <td class="mono accent-text"><strong><?= number_format((float) ($row['total_minutes'] ?? 0), 1) ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
