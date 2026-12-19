<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use App\Core\Logger;
use App\Services\MailService;
use Tests\TestCase;

final class MailServiceTest extends TestCase
{
    private function makeLogger(): Logger
    {
        return new Logger($this->tmpDir(), 'debug');
    }

    private function makeConfig(): Config
    {
        return new Config(dirname(__DIR__, 2) . '/config', dirname(__DIR__, 2));
    }

    public function testDefaultTransportIsSendmail(): void
    {
        $calledSendmail = false;
        $mail = new MailService(
            $this->makeConfig(),
            $this->makeLogger(),
            ['transport' => 'sendmail', 'from' => 'no-reply@melenudos.com', 'from_name' => 'Melenudos'],
            function (string $to, string $subject, string $body, string $headers) use (&$calledSendmail): bool {
                $calledSendmail = true;
                $this->assertSame('usuario@melenudos.com', $to);
                $this->assertStringContainsString('Hola mundo', $body);
                $this->assertStringContainsString('From:', $headers);
                return true;
            }
        );

        $this->assertSame('sendmail', $mail->effectiveTransport());
        $this->assertTrue($mail->send('usuario@melenudos.com', 'Asunto de prueba', 'Hola mundo'));
        $this->assertTrue($calledSendmail);
        $this->assertCount(1, $mail->outbox());
        $this->assertSame('sendmail', $mail->outbox()[0]['transport']);
    }

    public function testFallsBackToSendmailWhenSmtpTransportHasNoHost(): void
    {
        $calledSendmail = false;
        $mail = new MailService(
            $this->makeConfig(),
            $this->makeLogger(),
            [
                'transport' => 'smtp',
                'from' => 'no-reply@melenudos.com',
                'smtp' => ['host' => '', 'port' => 587],
            ],
            function () use (&$calledSendmail): bool {
                $calledSendmail = true;
                return true;
            }
        );

        $this->assertFalse($mail->hasSmtpCredentials());
        $this->assertSame('sendmail', $mail->effectiveTransport());
        $this->assertTrue($mail->send('test@melenudos.com', 'Prueba', 'Cuerpo'));
        $this->assertTrue($calledSendmail);
    }

    public function testFallsBackToSendmailWhenSmtpConnectionFails(): void
    {
        $smtpAttempted = false;
        $sendmailFallback = false;

        $mail = new MailService(
            $this->makeConfig(),
            $this->makeLogger(),
            [
                'transport' => 'smtp',
                'from' => 'no-reply@melenudos.com',
                'smtp' => ['host' => 'smtp.melenudos.local', 'port' => 587],
            ],
            function () use (&$sendmailFallback): bool {
                $sendmailFallback = true;
                return true;
            },
            function () use (&$smtpAttempted): bool {
                $smtpAttempted = true;
                throw new \RuntimeException('Conexión rechazada');
            }
        );

        $this->assertTrue($mail->hasSmtpCredentials());
        $this->assertSame('smtp', $mail->effectiveTransport());
        $this->assertTrue($mail->send('test@melenudos.com', 'Prueba fallback', 'Cuerpo'));
        $this->assertTrue($smtpAttempted);
        $this->assertTrue($sendmailFallback);
        $this->assertSame('sendmail', $mail->outbox()[0]['transport']);
    }

    public function testHeaderSanitizationStripsCrlf(): void
    {
        $capturedSubject = '';
        $mail = new MailService(
            $this->makeConfig(),
            $this->makeLogger(),
            ['transport' => 'sendmail', 'from' => 'no-reply@melenudos.com'],
            function (string $to, string $subject) use (&$capturedSubject): bool {
                $capturedSubject = $subject;
                return true;
            }
        );

        $mail->send('user@melenudos.com', "Hola\r\nBcc: atacante@evil.com", 'Texto');
        $this->assertSame('HolaBcc: atacante@evil.com', $mail->outbox()[0]['subject']);
        $this->assertStringNotContainsString("\r", $capturedSubject);
        $this->assertStringNotContainsString("\n", $capturedSubject);
    }
}
