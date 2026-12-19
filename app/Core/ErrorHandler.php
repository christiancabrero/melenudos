<?php

declare(strict_types=1);

namespace App\Core;

use ErrorException;
use Throwable;

/**
 * Gestión centralizada de errores.
 *
 * - El usuario NUNCA ve mensajes técnicos: solo un texto genérico y un código de referencia.
 * - El detalle completo va al log privado con ese mismo código.
 * - Solo con `APP_DEBUG=true` y `APP_ENV=development` se añade el detalle a la respuesta.
 */
final class ErrorHandler
{
    public function __construct(
        private readonly Logger $logger,
        private readonly PageRenderer $pages,
        private readonly bool $debug,
    ) {
    }

    /** Convierte avisos/errores PHP en excepciones y captura lo no capturado. */
    public function register(): void
    {
        set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            if ($severity === E_DEPRECATED || $severity === E_USER_DEPRECATED) {
                $this->logger->warning('PHP deprecated: ' . $message, ['at' => $file . ':' . $line]);
                return true;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        set_exception_handler(function (Throwable $e): void {
            $this->handleUncaught($e);
        });

        register_shutdown_function(function (): void {
            $err = error_get_last();
            if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                $this->handleUncaught(new ErrorException($err['message'], 0, $err['type'], $err['file'], $err['line']));
            }
        });
    }

    /** Convierte una excepción en la respuesta adecuada (HTML o JSON). */
    public function render(Throwable $e, Request $request): Response
    {
        if ($e instanceof HttpException) {
            $status = $e->status;
            $message = $e->getMessage();
            $headers = $e->headers;
            if ($status === 403 || $status === 401 || $status === 429) {
                $this->logger->warning("HTTP {$status}: {$message}", $this->requestContext($request));
            }
        } else {
            $status = 500;
            $message = 'Ha ocurrido un error inesperado. Ya lo hemos anotado.';
            $headers = [];
            $this->logger->error('Excepción no controlada', $this->requestContext($request) + ['exception' => $e]);
        }

        $reference = $this->logger->requestId();
        $detail = $this->debug ? [
            'class' => $e::class,
            'message' => $e->getMessage(),
            'at' => $e->getFile() . ':' . $e->getLine(),
        ] : null;

        try {
            if ($request->wantsJson()) {
                $payload = ['error' => ['status' => $status, 'message' => $message, 'reference' => $reference]];
                if ($detail !== null && $status >= 500) {
                    $payload['error']['debug'] = $detail;
                }
                $response = Response::json($payload, $status);
            } else {
                $response = $this->pages->render('pages/error', [
                    'title' => $status === 404 ? 'No encontrado' : 'Error',
                    'status' => $status,
                    'message' => $message,
                    'reference' => $reference,
                    'detail' => $status >= 500 ? $detail : null,
                ], $status);
            }
        } catch (Throwable $renderError) {
            $this->logger->critical('Fallo al renderizar la página de error', ['exception' => $renderError]);
            $response = Response::text("Error {$status}. Referencia: {$reference}", $status);
        }

        foreach ($headers as $name => $value) {
            $response->header($name, $value);
        }
        return $response;
    }

    private function handleUncaught(Throwable $e): void
    {
        $this->logger->critical('Excepción fuera del ciclo de petición', ['exception' => $e]);
        $ref = $this->logger->requestId();

        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Error: {$e->getMessage()}\n");
            if ($this->debug) {
                fwrite(STDERR, $e->getTraceAsString() . "\n");
            }
            exit(1);
        }
        if (!headers_sent()) {
            http_response_code(500);
            header('Content-Type: text/plain; charset=utf-8');
        }
        echo "Error 500. Referencia: {$ref}\n";
    }

    /** @return array<string,mixed> */
    private function requestContext(Request $request): array
    {
        return [
            'method' => $request->method(),
            'path' => $request->path(),
            'ip' => $request->ip(),
            'ua' => $request->userAgent(),
        ];
    }
}
