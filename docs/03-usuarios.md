# 03 · Sistema de usuarios (Fase 2 · Módulo 1)

## 1. Resumen funcional

El módulo de usuarios proporciona gestión multiusuario completa con:

- **Asistente de primer arranque (`/instalacion`):** cuando la tabla `users` no contiene ninguna cuenta, `SetupMiddleware` redirige automáticamente cualquier petición web a `/instalacion` para crear el primer administrador y su contraseña, bloqueando la ruta permanentemente tras completarse.
- **Autenticación segura (`/acceso`, `/salir`):** inicio de sesión por nombre de usuario o correo electrónico, hashing de contraseñas con **Argon2id** (`password_hash` / `password_verify` / `password_needs_rehash`), regeneración del ID de sesión (`Session::regenerate`), rotación del token CSRF (`Csrf::rotate`) y protección contra enumeración por tiempos mediante verificación sobre hash señuelo.
- **Limitación de intentos:** doble barrera frente a fuerza bruta:
  1. Por dirección IP en `login_throttles` (`ThrottleRepository` + `RateLimitMiddleware`).
  2. Por cuenta en `users.login_attempts` y `users.locked_until` (bloqueo temporal tras 5 fallos, desbloqueable desde Administración).
- **Registro público (`/registro`):** habilitable o deshabilitable en caliente desde Administración (`SettingsService::getBool('registration_enabled')`).
- **Verificación de correo y recuperación de contraseña (`/verificar-email`, `/recuperar-contrasena`, `/restablecer-contrasena`):** tokens aleatorios de 256 bits (`random_bytes(32)`), almacenados en base de datos únicamente como su resumen SHA-256 con fecha de caducidad en UTC.
- **Entrega de correo (`MailService`):** usa `sendmail` local por defecto y aplica **fallback automático a `sendmail` local** si `MAIL_TRANSPORT=smtp` no tiene servidor configurado (`SMTP_HOST` vacío) o si la conexión SMTP falla.
- **Perfil, avatar, preferencias y privacidad (`/perfil`):**
  - Edición de `username` único, `display_name`, `email` (con reenvío de verificación si cambia) y opción `use_gravatar`.
  - Subida de avatar personalizado validado con `getimagesize`, recortado al centro y recodificado a JPEG limpio de 256×256 mediante GD en `storage/avatars/` (elimina metadatos EXIF o cargas maliciosas).
  - Preferencias individuales (`user_preferences`): vista por defecto (`visual` Spotify / `technical` Cog), calidad de streaming, metadatos técnicos visibles, volumen inicial, modo de repetición y aleatorio.
  - Privacidad Playflow (`user_privacy`): actividad reciente, canción en escucha, «Escuchar lo mismo» y estadísticas.
- **Roles y administración (`/admin`):** roles `admin`, `member` y `guest`; panel administrativo protegido por `AuthMiddleware` + `RoleMiddleware` con protección para impedir desactivar o degradar al último administrador activo.
- **Preparación OAuth:** tabla `user_identities`, modelo `UserIdentity`, métodos en `UserRepository` e interfaz `App\Services\Auth\OAuthProviderInterface`.

## 2. Mapa de rutas de la Fase 2

| Método | Ruta | Controlador | Middleware |
|---|---|---|---|
| `GET` | `/instalacion` | `SetupController::show` | `SetupMiddleware` |
| `POST` | `/instalacion` | `SetupController::store` | `SetupMiddleware`, `CsrfMiddleware` |
| `GET` | `/acceso` | `AuthController::showLogin` | `GuestMiddleware` |
| `POST` | `/acceso` | `AuthController::login` | `GuestMiddleware`, `RateLimitMiddleware` |
| `POST` | `/salir` | `AuthController::logout` | `CsrfMiddleware` |
| `GET` | `/registro` | `AuthController::showRegister` | `GuestMiddleware` |
| `POST` | `/registro` | `AuthController::register` | `GuestMiddleware`, `RateLimitMiddleware` |
| `GET` | `/verificar-email` | `AuthController::verifyEmail` | — |
| `POST` | `/verificar-email/reenviar` | `AuthController::resendVerification` | `AuthMiddleware`, `RateLimitMiddleware` |
| `GET` | `/recuperar-contrasena` | `AuthController::showForgot` | `GuestMiddleware` |
| `POST` | `/recuperar-contrasena` | `AuthController::sendResetLink` | `GuestMiddleware`, `RateLimitMiddleware` |
| `GET` | `/restablecer-contrasena` | `AuthController::showReset` | `GuestMiddleware` |
| `POST` | `/restablecer-contrasena` | `AuthController::resetPassword` | `GuestMiddleware`, `RateLimitMiddleware` |
| `GET` | `/perfil` | `UserController::show` | `AuthMiddleware` |
| `POST` | `/perfil/datos` | `UserController::updateProfile` | `AuthMiddleware` |
| `POST` | `/perfil/contrasena` | `UserController::updatePassword` | `AuthMiddleware` |
| `POST` | `/perfil/avatar` | `UserController::updateAvatar` | `AuthMiddleware` |
| `POST` | `/perfil/avatar/eliminar` | `UserController::deleteAvatar` | `AuthMiddleware` |
| `GET` | `/perfil/avatar/{id}` | `UserController::avatar` | — |
| `POST` | `/perfil/preferencias` | `UserController::updatePreferences` | `AuthMiddleware` |
| `POST` | `/perfil/privacidad` | `UserController::updatePrivacy` | `AuthMiddleware` |
| `GET` | `/admin` | `AdminController::index` | `AuthMiddleware`, `RoleMiddleware` |
| `POST` | `/admin/ajustes` | `AdminController::updateSettings` | `AuthMiddleware`, `RoleMiddleware` |
| `POST` | `/admin/usuarios/crear` | `AdminController::createUser` | `AuthMiddleware`, `RoleMiddleware` |
| `POST` | `/admin/usuarios/{id}/rol` | `AdminController::updateRole` | `AuthMiddleware`, `RoleMiddleware` |
| `POST` | `/admin/usuarios/{id}/estado` | `AdminController::updateStatus` | `AuthMiddleware`, `RoleMiddleware` |
| `POST` | `/admin/usuarios/{id}/desbloquear` | `AdminController::unlockUser` | `AuthMiddleware`, `RoleMiddleware` |
| `POST` | `/admin/usuarios/{id}/contrasena` | `AdminController::resetUserPassword` | `AuthMiddleware`, `RoleMiddleware` |
