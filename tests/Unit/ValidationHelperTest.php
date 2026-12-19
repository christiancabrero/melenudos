<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Helpers\ValidationHelper;
use Tests\TestCase;

final class ValidationHelperTest extends TestCase
{
    public function testUsernameValidation(): void
    {
        $this->assertNull(ValidationHelper::validateUsername('alex_rock'));
        $this->assertNull(ValidationHelper::validateUsername('rock_user.01-es'));

        $this->assertNotNull(ValidationHelper::validateUsername('ab'));
        $this->assertNotNull(ValidationHelper::validateUsername('.malinicio'));
        $this->assertNotNull(ValidationHelper::validateUsername('malfinal-'));
        $this->assertNotNull(ValidationHelper::validateUsername('con espacios'));
        $this->assertNotNull(ValidationHelper::validateUsername(str_repeat('a', 33)));
    }

    public function testEmailValidationAndHeaderInjectionProtection(): void
    {
        $this->assertNull(ValidationHelper::validateEmail('user@melenudos.com'));
        $this->assertNotNull(ValidationHelper::validateEmail(''));
        $this->assertNotNull(ValidationHelper::validateEmail('no-es-un-correo'));
        $this->assertNotNull(ValidationHelper::validateEmail("user@melenudos.com\r\nBcc:otro@sitio.com"));
    }

    public function testDisplayNameValidation(): void
    {
        $this->assertNull(ValidationHelper::validateDisplayName('Alex Melenudo'));
        $this->assertNotNull(ValidationHelper::validateDisplayName('A'));
        $this->assertNotNull(ValidationHelper::validateDisplayName("Nombre\x07ConControl"));
    }

    public function testPasswordValidation(): void
    {
        $this->assertNull(ValidationHelper::validatePassword('ClaveSegura123!', 'ClaveSegura123!', 10));
        $this->assertNotNull(ValidationHelper::validatePassword('corta123', 'corta123', 10));
        $this->assertNotNull(ValidationHelper::validatePassword('ClaveSegura123!', 'OtraDistinta123!', 10));
    }

    public function testSafeRedirectPathPreventsOpenRedirects(): void
    {
        $this->assertSame('/biblioteca', ValidationHelper::safeRedirectPath('/biblioteca'));
        $this->assertSame('/perfil', ValidationHelper::safeRedirectPath('/perfil'));
        $this->assertSame('/', ValidationHelper::safeRedirectPath('//evil.example.com'));
        $this->assertSame('/', ValidationHelper::safeRedirectPath('https://evil.example.com'));
        $this->assertSame('/', ValidationHelper::safeRedirectPath('/\\evil.example.com'));
        $this->assertSame('/', ValidationHelper::safeRedirectPath("/biblioteca\r\nSet-Cookie: x=1"));
        $this->assertSame('/', ValidationHelper::safeRedirectPath('/acceso'));
        $this->assertSame('/', ValidationHelper::safeRedirectPath('/salir'));
        $this->assertSame('/', ValidationHelper::safeRedirectPath('/instalacion'));
    }
}
