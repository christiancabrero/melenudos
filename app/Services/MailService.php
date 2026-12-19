<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Logger;
use App\Models\User;
use Closure;

/**
 * Envío de correo electrónico (verificación de cuenta y recuperación de contraseña).
 *
 * Política de transporte:
 *  - Por defecto usa `sendmail` local.
 *  - Si `MAIL_TRANSPORT=smtp` pero no existen datos de servidor (`SMTP_HOST` vacío)
 *    o falla la conexión SMTP, usa automáticamente `sendmail` local como fallback.
 */
final class MailService
{
    /** @var array<string,mixed> */
    private array $config;

    /** @var list<array{to:string,subject:string,body:string,transport:string}> */
    private array $outbox = [];

    /**
     * @param array<string,mixed>|null $configOverride configuración directa para pruebas
     * @param Closure(string,string,string,string):bool|null $sendmailRunner reemplazo de sendmail en pruebas
     * @param Closure(string,string,string,array<string,mixed>):bool|null $smtpRunner reemplazo de SMTP en pruebas
     */
    public function __construct(
        Config $appConfig,
        private readonly Logger $logger,
        ?array $configOverride = null,
        private readonly ?Closure $sendmailRunner = null,
        private readonly ?Closure $smtpRunner = null,
    ) {
        $this->config = $configOverride ?? (array) $appConfig->get('mail', []);
    }

    /**
     * Determina qué transporte se usará efectivamente.
     * Si se pidió `smtp` pero faltan datos (`SMTP_HOST` vacío), hace fallback a `sendmail`.
     */
    public function effectiveTransport(): string
    {
        $requested = strtolower((string) ($this->config['transport'] ?? 'sendmail'));
        if ($requested === 'memory') {
            return 'memory';
        }
        if ($requested === 'smtp' && $this->hasSmtpCredentials()) {
            return 'smtp';
        }
        return 'sendmail';
    }

    public function hasSmtpCredentials(): bool
    {
        $smtp = (array) ($this->config['smtp'] ?? []);
        $host = trim((string) ($smtp['host'] ?? ''));
        $port = (int) ($smtp['port'] ?? 587);
        return $host !== '' && $port > 0 && $port <= 65535;
    }

    public function send(string $to, string $subject, string $textBody): bool
    {
        $to = $this->sanitizeAddress($to);
        $subject = $this->sanitizeHeader($subject);
        if ($to === '' || filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Dirección de correo de destino no válida.');
        }

        $transport = $this->effectiveTransport();
        $sent = false;

        if ($transport === 'memory') {
            $sent = true;
        } elseif ($transport === 'smtp') {
            try {
                $sent = $this->sendViaSmtp($to, $subject, $textBody);
            } catch (\Throwable $e) {
                $this->logger->warning('Fallo en envío SMTP; aplicando fallback a sendmail local', [
                    'to' => $to,
                    'error' => $e->getMessage(),
                ]);
                $sent = false;
            }
            if (!$sent) {
                $transport = 'sendmail';
                $sent = $this->sendViaSendmail($to, $subject, $textBody);
            }
        } else {
            $sent = $this->sendViaSendmail($to, $subject, $textBody);
        }

        $this->outbox[] = [
            'to' => $to,
            'subject' => $subject,
            'body' => $textBody,
            'transport' => $transport,
        ];

        $this->logger->info('Correo procesado', [
            'to' => $to,
            'subject' => $subject,
            'transport' => $transport,
            'sent' => $sent,
        ]);

        return $sent;
    }

    public function sendVerificationEmail(User $user, string $verifyUrl): bool
    {
        $subject = 'Verifica tu correo en Melenudos';
        $body = "Hola, {$user->displayName}:\n\n"
            . "Tu cuenta ({$user->username}) se ha creado en Melenudos.\n"
            . "Para confirmar tu dirección de correo electrónico, abre el siguiente enlace:\n\n"
            . "{$verifyUrl}\n\n"
            . "Este enlace caduca en 24 horas. Si no has solicitado esta cuenta, puedes ignorar este mensaje.\n";

        return $this->send($user->email, $subject, $body);
    }

    public function sendPasswordResetEmail(User $user, string $resetUrl): bool
    {
        $subject = 'Recuperación de contraseña en Melenudos';
        $body = "Hola, {$user->displayName}:\n\n"
            . "Hemos recibido una solicitud para restablecer la contraseña de tu cuenta ({$user->username}).\n"
            . "Puedes elegir una contraseña nueva desde el siguiente enlace:\n\n"
            . "{$resetUrl}\n\n"
            . "Este enlace caduca en 1 hora. Si no has solicitado el cambio, ignora este mensaje.\n";

        return $this->send($user->email, $subject, $body);
    }

    /** @return list<array{to:string,subject:string,body:string,transport:string}> */
    public function outbox(): array
    {
        return $this->outbox;
    }

    public function clearOutbox(): void
    {
        $this->outbox = [];
    }

    private function sendViaSendmail(string $to, string $subject, string $textBody): bool
    {
        $from = $this->sanitizeAddress((string) ($this->config['from'] ?? 'no-reply@melenudos.com'));
        $fromName = $this->sanitizeHeader((string) ($this->config['from_name'] ?? 'Melenudos'));
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $headers = implode("\r\n", [
            "From: {$encodedFromName} <{$from}>",
            'Reply-To: ' . $from,
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
            'X-Mailer: Melenudos',
        ]);

        if ($this->sendmailRunner !== null) {
            return (bool) ($this->sendmailRunner)($to, $encodedSubject, $textBody, $headers);
        }

        $cmd = trim((string) ($this->config['sendmail_path'] ?? '/usr/sbin/sendmail -t -i'));
        $bin = strtok($cmd, ' ') ?: '/usr/sbin/sendmail';

        if (is_executable($bin)) {
            $rawMessage = "To: {$to}\r\nSubject: {$encodedSubject}\r\n{$headers}\r\n\r\n"
                . str_replace("\n", "\r\n", str_replace("\r\n", "\n", $textBody)) . "\r\n";
            $descriptors = [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = @proc_open($cmd, $descriptors, $pipes);
            if (is_resource($proc)) {
                fwrite($pipes[0], $rawMessage);
                fclose($pipes[0]);
                stream_get_contents($pipes[1]);
                fclose($pipes[1]);
                $err = trim((string) stream_get_contents($pipes[2]));
                fclose($pipes[2]);
                $exit = proc_close($proc);
                if ($exit === 0) {
                    return true;
                }
                $this->logger->warning('sendmail devolvió código no cero', ['exit' => $exit, 'stderr' => $err]);
                return false;
            }
        }

        return @mail($to, $encodedSubject, $textBody, $headers);
    }

    private function sendViaSmtp(string $to, string $subject, string $textBody): bool
    {
        $smtp = (array) ($this->config['smtp'] ?? []);
        if ($this->smtpRunner !== null) {
            return (bool) ($this->smtpRunner)($to, $subject, $textBody, $smtp);
        }

        $host = trim((string) ($smtp['host'] ?? ''));
        $port = (int) ($smtp['port'] ?? 587);
        $encryption = strtolower((string) ($smtp['encryption'] ?? 'tls'));
        $timeout = max(2, (int) ($smtp['timeout'] ?? 10));
        $user = (string) ($smtp['user'] ?? '');
        $pass = (string) ($smtp['pass'] ?? '');
        $from = $this->sanitizeAddress((string) ($this->config['from'] ?? 'no-reply@melenudos.com'));
        $fromName = $this->sanitizeHeader((string) ($this->config['from_name'] ?? 'Melenudos'));

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client($remote, $errno, $errstr, $timeout);
        if (!is_resource($socket)) {
            throw new \RuntimeException("No se pudo conectar a SMTP {$host}:{$port} ({$errstr})");
        }
        stream_set_timeout($socket, $timeout);

        try {
            $this->expectSmtp($socket, [220]);
            $this->writeSmtp($socket, 'EHLO melenudos.local');
            $this->expectSmtp($socket, [250]);

            if ($encryption === 'tls') {
                $this->writeSmtp($socket, 'STARTTLS');
                $this->expectSmtp($socket, [220]);
                if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new \RuntimeException('No se pudo negociar STARTTLS con el servidor SMTP.');
                }
                $this->writeSmtp($socket, 'EHLO melenudos.local');
                $this->expectSmtp($socket, [250]);
            }

            if ($user !== '') {
                $this->writeSmtp($socket, 'AUTH LOGIN');
                $this->expectSmtp($socket, [334]);
                $this->writeSmtp($socket, base64_encode($user));
                $this->expectSmtp($socket, [334]);
                $this->writeSmtp($socket, base64_encode($pass));
                $this->expectSmtp($socket, [235]);
            }

            $this->writeSmtp($socket, "MAIL FROM:<{$from}>");
            $this->expectSmtp($socket, [250]);
            $this->writeSmtp($socket, "RCPT TO:<{$to}>");
            $this->expectSmtp($socket, [250, 251]);
            $this->writeSmtp($socket, 'DATA');
            $this->expectSmtp($socket, [354]);

            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
            $normalizedBody = str_replace("\r\n", "\n", $textBody);
            // Dot-stuffing según RFC 5321
            $dotStuffed = preg_replace('/^\./m', '..', $normalizedBody) ?? $normalizedBody;
            $data = implode("\r\n", [
                'Date: ' . gmdate('r'),
                "From: {$encodedFromName} <{$from}>",
                "To: <{$to}>",
                "Subject: {$encodedSubject}",
                'MIME-Version: 1.0',
                'Content-Type: text/plain; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
                '',
                str_replace("\n", "\r\n", $dotStuffed),
                '.',
            ]);
            $this->writeSmtp($socket, $data);
            $this->expectSmtp($socket, [250]);
            $this->writeSmtp($socket, 'QUIT');
            return true;
        } finally {
            fclose($socket);
        }
    }

    /** @param resource $socket */
    private function writeSmtp($socket, string $line): void
    {
        fwrite($socket, $line . "\r\n");
    }

    /**
     * @param resource $socket
     * @param list<int> $expectedCodes
     */
    private function expectSmtp($socket, array $expectedCodes): void
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            throw new \RuntimeException('Respuesta SMTP inesperada: ' . trim($response));
        }
    }

    private function sanitizeHeader(string $value): string
    {
        return trim(str_replace(["\r", "\n", "\0"], '', $value));
    }

    private function sanitizeAddress(string $email): string
    {
        return strtolower(trim(str_replace(["\r", "\n", "\0", '<', '>', ' '], '', $email)));
    }
}
