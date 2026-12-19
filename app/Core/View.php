<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Motor de plantillas con PHP nativo (sin dependencias).
 *
 * - Plantillas en `templates/` (`layouts/`, `components/`, `pages/`), sin extensión: `pages/home`.
 * - Dentro de una plantilla `$this` es esta clase: `$this->e($x)` escapa para HTML,
 *   `$this->partial('components/x', [...])` incluye un componente.
 * - Las variables compartidas (`share()`) están disponibles en todas las plantillas.
 * - `page()` renderiza una página dentro de un layout, o solo el fragmento si el cliente
 *   hace navegación interna (cabecera `X-Melenudos-Partial`).
 */
final class View
{
    /** @var array<string,mixed> */
    private array $shared = [];

    public function __construct(private readonly string $templatesPath)
    {
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /** Escapa para contexto HTML y atributos. */
    public function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string,mixed> $data */
    public function render(string $template, array $data = []): string
    {
        $file = $this->resolve($template);
        $vars = array_merge($this->shared, $data);

        $level = ob_get_level();
        ob_start();
        try {
            (function () use ($file, $vars): void {
                extract($vars, EXTR_SKIP);
                include $file;
            })->call($this);
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $e;
        }
    }

    /** @param array<string,mixed> $data */
    public function partial(string $template, array $data = []): string
    {
        return $this->render($template, $data);
    }

    /**
     * Renderiza una página. `$data['title']` es el título de la página.
     *
     * @param array<string,mixed> $data
     */
    public function page(string $template, array $data, bool $partial, string $layout = 'layouts/main'): string
    {
        $flashHtml = '';
        if (!empty($data['flash']) && is_array($data['flash'])) {
            $flashHtml = $this->render('components/flash', ['flash' => $data['flash']]);
        }
        $content = $flashHtml . $this->render($template, $data);
        if ($partial) {
            return $content;
        }
        return $this->render($layout, array_merge($data, ['content' => $content]));
    }

    private function resolve(string $template): string
    {
        if (!preg_match('#^[a-z0-9_]+(?:[/-][a-z0-9_]+)*$#i', $template)) {
            throw new \InvalidArgumentException("Nombre de plantilla no válido: {$template}");
        }
        $file = $this->templatesPath . DIRECTORY_SEPARATOR . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("No existe la plantilla: {$template}");
        }
        return $file;
    }
}
