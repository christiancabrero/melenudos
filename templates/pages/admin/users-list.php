<?php
/**
 * Gestión de usuarios y cuentas de Melenudos (apartado dedicado en el menú).
 * Variables: $users (list<\App\Models\User>), $invitationLinks (list<\App\Models\InvitationLink>),
 * $currentUser (?\App\Models\User), $csrfToken (string).
 */
$adminUser = $currentUser;
?>
<div class="page admin-users-page">
    <header class="page-head">
        <div class="page-head-split">
            <div>
                <h1><i class="fa-solid fa-users text-accent" aria-hidden="true"></i> Gestión de Usuarios</h1>
                <p class="muted">Administra las cuentas de usuario, sus roles, accesos y campañas de invitación.</p>
            </div>
            <div class="hero-actions">
                <a href="#admin-create-user-modal" class="btn btn-sm js-open-user-modal">
                    <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
                    <span>Crear nuevo usuario</span>
                </a>
            </div>
        </div>
    </header>

    <!-- Listado principal de usuarios -->
    <section class="card">
        <div class="card-head">
            <div class="card-head-split">
                <h2>Cuentas registradas (<?= count($users) ?>)</h2>
                <span class="badge badge-subtle"><?= count($users) ?> <?= count($users) === 1 ? 'usuario' : 'usuarios' ?></span>
            </div>
        </div>

        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Usuario</th>
                        <th>Email</th>
                        <th>Rol</th>
                        <th>Estado</th>
                        <th>Invitación / Campaña</th>
                        <th>Estadísticas</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): $isSelf = ($adminUser !== null && $adminUser->id === $u->id); ?>
                    <tr class="selectable-item">
                        <td>
                            <div class="user-cell">
                                <?php $av = $u->avatarUrl(64); ?>
                                <?php if ($av !== ''): ?>
                                    <img src="<?= $this->e($av) ?>" alt="" class="avatar-sm">
                                <?php else: ?>
                                    <span class="avatar-sm avatar-initials"><?= $this->e($u->initials()) ?></span>
                                <?php endif; ?>
                                <div>
                                    <strong><?= $this->e($u->displayName) ?></strong>
                                    <?php if ($isSelf): ?><span class="badge">Tú</span><?php endif; ?>
                                    <div class="muted small">@<?= $this->e($u->username) ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <div><?= $this->e($u->email) ?></div>
                            <div class="muted small"><?= $u->emailVerified ? 'Email verificado' : 'Pendiente de verificar' ?></div>
                        </td>
                        <td>
                            <?php if ($isSelf): ?>
                                <span class="badge badge-accent mono"><?= $this->e($u->role) ?></span>
                            <?php else: ?>
                                <form method="post" action="/admin/usuarios/<?= (int) $u->id ?>/rol" class="inline-controls">
                                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                                    <select name="role" class="input-sm">
                                        <option value="guest" <?= $u->role === 'guest' ? 'selected' : '' ?>>guest (invitado)</option>
                                        <option value="member" <?= $u->role === 'member' ? 'selected' : '' ?>>member (miembro)</option>
                                        <option value="admin" <?= $u->role === 'admin' ? 'selected' : '' ?>>admin (administrador)</option>
                                    </select>
                                    <button type="submit" class="btn btn-ghost btn-sm" title="Guardar rol">
                                        <i class="fa-solid fa-check" aria-hidden="true"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($u->isLocked()): ?>
                                <span class="badge badge-warn">Bloqueado temporalmente</span>
                                <?php if (!$isSelf): ?>
                                    <form method="post" action="/admin/usuarios/<?= (int) $u->id ?>/desbloquear" class="inline-controls inline-form-compact">
                                        <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                                        <button type="submit" class="btn btn-ghost btn-sm">Desbloquear</button>
                                    </form>
                                <?php endif; ?>
                            <?php elseif (!$u->isActive): ?>
                                <span class="badge badge-danger">Inactivo / Pendiente</span>
                                <?php if (!$isSelf): ?>
                                    <form method="post" action="/admin/usuarios/<?= (int) $u->id ?>/estado" class="inline-controls inline-form-compact">
                                        <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                                        <input type="hidden" name="is_active" value="1">
                                        <button type="submit" class="btn btn-sm btn-primary">Aprobar / Activar</button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge badge-ok">Activo</span>
                                <?php if (!$isSelf): ?>
                                    <form method="post" action="/admin/usuarios/<?= (int) $u->id ?>/estado" class="inline-controls inline-form-compact">
                                        <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                                        <input type="hidden" name="is_active" value="0">
                                        <button type="submit" class="btn btn-ghost btn-sm btn-danger-ghost" title="Desactivar cuenta">Desactivar</button>
                                    </form>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if (!empty($u->invitationCode)): ?>
                                <span class="badge badge-accent mono"><i class="fa-solid fa-ticket" aria-hidden="true"></i> <?= $this->e($u->invitationCode) ?></span>
                            <?php else: ?>
                                <span class="muted small">Directo / Orgánico</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <a href="/admin/estadisticas/usuario/<?= (int) $u->id ?>" class="btn btn-ghost btn-sm" title="Ver telemetría y escuchas de este usuario">
                                <i class="fa-solid fa-chart-line text-accent" aria-hidden="true"></i>
                                <span>Escuchas</span>
                            </a>
                        </td>
                        <td>
                            <?php if (!$isSelf): ?>
                                <form method="post" action="/admin/usuarios/<?= (int) $u->id ?>/contrasena" class="inline-controls">
                                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                                    <input type="password" name="new_password" placeholder="Nueva clave…" minlength="10" required class="input-sm">
                                    <button type="submit" class="btn btn-ghost btn-sm" title="Cambiar contraseña de este usuario">
                                        <i class="fa-solid fa-key" aria-hidden="true"></i>
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="muted small">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <!-- Modal para crear usuario -->
    <div class="modal-backdrop" id="admin-create-user-modal" role="dialog" aria-modal="true" aria-labelledby="create-user-modal-title" hidden>
        <div class="modal-dialog">
            <header class="modal-head">
                <h3 id="create-user-modal-title"><i class="fa-solid fa-user-plus text-accent" aria-hidden="true"></i> Crear nuevo usuario</h3>
                <button type="button" class="icon-btn js-close-user-modal" aria-label="Cerrar modal">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </header>
            <form method="post" action="/admin/usuarios/crear" class="form-stack">
                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                <div class="form-field">
                    <label for="new-u-username">Nombre de usuario (login)</label>
                    <input type="text" id="new-u-username" name="username" required minlength="3" maxlength="32" placeholder="ej: melomano">
                </div>
                <div class="form-field">
                    <label for="new-u-email">Correo electrónico</label>
                    <input type="email" id="new-u-email" name="email" required placeholder="ej: usuario@ejemplo.com">
                </div>
                <div class="form-field">
                    <label for="new-u-display">Nombre visible</label>
                    <input type="text" id="new-u-display" name="display_name" maxlength="64" placeholder="ej: Juan Melodías">
                </div>
                <div class="form-field">
                    <label for="new-u-pass">Contraseña (mínimo 10 caracteres)</label>
                    <input type="password" id="new-u-pass" name="password" required minlength="10" autocomplete="new-password">
                </div>
                <div class="form-field">
                    <label for="new-u-role">Rol de acceso</label>
                    <select id="new-u-role" name="role">
                        <option value="member" selected>member (miembro con acceso estándar)</option>
                        <option value="guest">guest (invitado con posibles restricciones)</option>
                        <option value="admin">admin (administrador total)</option>
                    </select>
                </div>
                <div class="form-actions">
                    <button type="button" class="btn btn-ghost js-close-user-modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Crear cuenta</button>
                </div>
            </form>
        </div>
    </div>
</div>
