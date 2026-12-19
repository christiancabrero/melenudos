<?php
/**
 * Vista de salas de Playflow (Fase 6).
 * Variables: $sessions, $mySessions, $communitySessions, $currentUser, $csrfToken.
 */
?>
<div class="page-container playflow-container">
    <div class="page-header flex-header">
        <div>
            <h1 class="page-title"><i class="fa-solid fa-tower-broadcast text-accent"></i> Playflow</h1>
            <p class="page-subtitle text-muted">Escucha compartida en tiempo real y sincronización entre dispositivos y familiares.</p>
        </div>
        <div class="header-actions">
            <?php if ($currentUser !== null): ?>
                <button type="button" class="btn btn-primary" id="open-create-playflow-modal">
                    <i class="fa-solid fa-plus"></i> Crear sala
                </button>
            <?php else: ?>
                <a href="/acceso?redirect=/playflow" class="btn btn-primary">
                    <i class="fa-solid fa-right-to-bracket"></i> Inicia sesión para crear
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($currentUser === null): ?>
        <div class="alert alert-info playflow-guest-banner">
            <i class="fa-solid fa-circle-info"></i>
            <span>Estás explorando Playflow en <strong>modo consulta</strong>. Puedes ver las salas activas, su cola y miembros; para transmitir, escuchar sincronizado en vivo o chatear, <a href="/acceso?redirect=/playflow">inicia sesión</a>.</span>
        </div>
    <?php endif; ?>

    <!-- Banner informativo de Playflow -->
    <div class="playflow-info-card">
        <div class="info-content">
            <div class="info-badge"><i class="fa-solid fa-bolt"></i> Sincronización SSE</div>
            <h2 class="info-title">Música en sincronía perfecta sin saltos</h2>
            <p class="info-desc">
                Crea una sala y comparte el enlace con amigos o dispositivos en tu hogar.
                El anfitrión DJ controla la cola y la reproducción, y todos los miembros escuchan el mismo milisegundo en tiempo real.
            </p>
        </div>
        <div class="info-graphic" aria-hidden="true">
            <i class="fa-solid fa-headphones-simple"></i>
        </div>
    </div>

    <?php if ($currentUser !== null): ?>
        <!-- Apartado 1: Mis salas -->
        <section class="section-block">
            <div class="section-header">
                <h2 class="section-title"><i class="fa-solid fa-crown text-accent"></i> Mis salas</h2>
                <span class="badge badge-subtle"><?= count($mySessions) ?> <?= count($mySessions) === 1 ? 'sala' : 'salas' ?></span>
            </div>

            <?php if ($mySessions === []): ?>
                <div class="empty-state empty-state-compact">
                    <div class="empty-state-icon">
                        <i class="fa-solid fa-tower-broadcast"></i>
                    </div>
                    <h3>No tienes ninguna sala activa</h3>
                    <p class="text-muted">Inicia tu propia sala para emitir tu música y compartirla con oyentes en tiempo real.</p>
                    <button type="button" class="btn btn-primary btn-sm" id="empty-create-playflow-btn">
                        <i class="fa-solid fa-plus"></i> Iniciar una sala
                    </button>
                </div>
            <?php else: ?>
                <div class="media-grid playflow-grid">
                    <?php foreach ($mySessions as $session): ?>
                        <article class="card playflow-card" data-token="<?= $this->e($session->token) ?>">
                            <div class="card-cover-wrapper playflow-cover">
                                <div class="playflow-icon-halo">
                                    <i class="fa-solid fa-tower-broadcast"></i>
                                </div>
                                <?php if ($session->isPlaying): ?>
                                    <span class="live-pill"><span class="live-dot"></span> EN VIVO</span>
                                <?php else: ?>
                                    <span class="live-pill paused-pill"><i class="fa-solid fa-pause"></i> EN PAUSA</span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body">
                                <div class="playflow-card-head-row">
                                    <h3 class="card-title" title="<?= $this->e($session->name) ?>">
                                        <?= $this->e($session->name) ?>
                                    </h3>
                                    <span class="playflow-listeners-badge" title="<?= (int) $session->activeListenersCount ?> oyentes activos">
                                        <i class="fa-solid fa-users"></i> <?= (int) $session->activeListenersCount ?>
                                    </span>
                                </div>
                                <p class="card-subtitle text-muted">
                                    <i class="fa-solid fa-crown text-accent"></i> Eres el anfitrión DJ
                                </p>
                                <div class="playflow-card-actions">
                                    <a href="/playflow/<?= $this->e($session->token) ?>" class="btn btn-sm btn-primary">
                                        <i class="fa-solid fa-headphones"></i> Entrar a la sala
                                    </a>
                                    <form method="post" action="/playflow/<?= $this->e($session->token) ?>/cerrar" class="inline-form js-close-playflow-form">
                                        <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                                        <button type="submit" class="btn btn-sm btn-ghost" title="Finalizar sesión">
                                            <i class="fa-solid fa-power-off"></i>
                                        </button>
                                    </form>
                                    <form method="post" action="/playflow/<?= $this->e($session->token) ?>/eliminar" class="inline-form js-delete-playflow-form" data-confirm="¿Seguro que deseas eliminar definitivamente esta sala?">
                                        <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                                        <button type="submit" class="btn btn-sm btn-ghost btn-danger-ghost" title="Eliminar sala definitivamente">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- Apartado 2: Salas de la comunidad activas -->
    <section class="section-block">
        <div class="section-header">
            <h2 class="section-title"><i class="fa-solid fa-users"></i> Salas de la comunidad activas</h2>
            <span class="badge badge-subtle"><?= count($communitySessions) ?> <?= count($communitySessions) === 1 ? 'sala' : 'salas' ?></span>
        </div>

        <?php if ($communitySessions === []): ?>
            <div class="empty-state">
                <div class="empty-state-icon">
                    <i class="fa-solid fa-tower-broadcast"></i>
                </div>
                <h3>No hay otras salas comunitarias activas</h3>
                <p class="text-muted">Actualmente no hay más usuarios transmitiendo música en Playflow.</p>
                <?php if ($currentUser !== null && $mySessions === []): ?>
                    <button type="button" class="btn btn-primary" id="open-create-playflow-modal-2">
                        <i class="fa-solid fa-plus"></i> Crear la primera sala
                    </button>
                <?php elseif ($currentUser === null): ?>
                    <a href="/acceso?redirect=/playflow" class="btn btn-primary">
                        <i class="fa-solid fa-right-to-bracket"></i> Iniciar sesión
                    </a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="media-grid playflow-grid">
                <?php foreach ($communitySessions as $session): ?>
                    <article class="card playflow-card" data-token="<?= $this->e($session->token) ?>">
                        <div class="card-cover-wrapper playflow-cover">
                            <div class="playflow-icon-halo">
                                <i class="fa-solid fa-tower-broadcast"></i>
                            </div>
                            <?php if ($session->isPlaying): ?>
                                <span class="live-pill"><span class="live-dot"></span> EN VIVO</span>
                            <?php else: ?>
                                <span class="live-pill paused-pill"><i class="fa-solid fa-pause"></i> EN PAUSA</span>
                            <?php endif; ?>
                        </div>
                        <div class="card-body">
                            <div class="playflow-card-head-row">
                                <h3 class="card-title" title="<?= $this->e($session->name) ?>">
                                    <?= $this->e($session->name) ?>
                                </h3>
                                <span class="playflow-listeners-badge" title="<?= (int) $session->activeListenersCount ?> oyentes activos">
                                    <i class="fa-solid fa-users"></i> <?= (int) $session->activeListenersCount ?>
                                </span>
                            </div>
                            <p class="card-subtitle text-muted">
                                <i class="fa-solid fa-user"></i> Anfitrión: <strong><?= $this->e($session->hostName ?? 'Desconocido') ?></strong>
                            </p>
                            <div class="playflow-card-actions">
                                <a href="/playflow/<?= $this->e($session->token) ?>" class="btn btn-sm btn-primary <?= ($currentUser !== null && $currentUser->isAdmin()) ? '' : 'w-100' ?>">
                                    <i class="fa-solid fa-headphones"></i> <?= $currentUser !== null ? 'Entrar a la sala' : 'Ver sala (consulta)' ?>
                                </a>
                                <?php if ($currentUser !== null && $currentUser->isAdmin()): ?>
                                    <form method="post" action="/playflow/<?= $this->e($session->token) ?>/cerrar" class="inline-form js-close-playflow-form">
                                        <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                                        <button type="submit" class="btn btn-sm btn-ghost" title="Finalizar sala (admin)">
                                            <i class="fa-solid fa-power-off"></i>
                                        </button>
                                    </form>
                                    <form method="post" action="/playflow/<?= $this->e($session->token) ?>/eliminar" class="inline-form js-delete-playflow-form" data-confirm="¿Seguro que deseas eliminar definitivamente esta sala?">
                                        <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                                        <button type="submit" class="btn btn-sm btn-ghost btn-danger-ghost" title="Eliminar sala definitivamente (admin)">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<!-- Modal para crear nueva sala -->
<div class="modal-backdrop" id="create-playflow-modal" hidden aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="playflow-modal-title">
    <div class="modal modal-md">
        <div class="modal-header">
            <h2 class="modal-title" id="playflow-modal-title">
                <i class="fa-solid fa-tower-broadcast text-accent"></i> Crear sala de Playflow
            </h2>
            <button type="button" class="icon-btn modal-close-btn" id="close-playflow-modal-btn" aria-label="Cerrar modal">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <form id="create-playflow-form" action="/playflow/crear" method="POST">
            <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
            <div class="modal-body">
                <div class="form-group">
                    <label for="playflow-name-input" class="form-label">Nombre de la sala</label>
                    <input type="text"
                           id="playflow-name-input"
                           name="name"
                           class="form-control"
                           maxlength="100"
                           required
                           placeholder="Ej: Sesión Melómana Nocturna"
                           value="<?= $currentUser !== null ? 'Sala de ' . $this->e($currentUser->displayName) : 'Sala compartida' ?>">
                    <span class="form-hint">Tus amigos y familiares verán este nombre al conectarse.</span>
                </div>
                <div class="form-group">
                    <label class="form-check-label">
                        <input type="checkbox" name="import_queue" id="playflow-import-queue" checked value="1">
                        Importar la cola de reproducción actual a la sala
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" id="cancel-playflow-modal-btn">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="submit-playflow-btn">
                    <i class="fa-solid fa-tower-broadcast"></i> Iniciar sala
                </button>
            </div>
        </form>
    </div>
</div>
