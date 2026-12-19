<?php

declare(strict_types=1);

namespace App\Services\Auth;

/**
 * Contrato para proveedores de autenticación externa (OAuth 2.0 / OpenID Connect).
 *
 * Preparado en la Fase 2 según los requisitos del Módulo 1; se implementarán
 * adaptadores concretos en fases futuras sin alterar el modelo `users` ni `user_identities`.
 */
interface OAuthProviderInterface
{
    /** Identificador único del proveedor (p. ej. 'google', 'github', 'apple'). */
    public function name(): string;

    /** Construye la URL de autorización a la que redirigir al navegador. */
    public function authorizationUrl(string $state, string $redirectUri): string;

    /**
     * Intercambia el código de autorización por los datos del perfil externo.
     *
     * @return array{provider_user_id:string,email:?string,display_name:?string,metadata?:array<string,mixed>}
     */
    public function fetchIdentity(string $code, string $redirectUri): array;
}
