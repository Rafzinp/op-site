<?php
namespace Oslo;

final class View
{
    /** @var array<string,mixed> values every template can read */
    private array $shared = [];

    public function __construct(private string $dir) {}

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    public function render(string $template, array $data = []): string
    {
        $__file = $this->dir . '/' . $template . '.php';
        if (!is_file($__file)) {
            throw new \RuntimeException("Template not found: $template");
        }
        $view = $this;
        extract($this->shared, EXTR_SKIP);
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $__file;
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return ob_get_clean();
    }

    /** A public page inside the shared layout. */
    public function page(string $template, array $data, array $meta): string
    {
        return $this->render('layout', $meta + ['content' => $this->render($template, $data)]);
    }
}
