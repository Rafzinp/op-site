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
        $content = $this->render($template, $data);
        // added text and sections go right inside <main>: the intro and top sections first, the rest at the end
        $text = static fn (string $key, string $class): string => ($meta[$key] ?? '') !== '' ? '<section class="ps ' . $class . '"><div class="ps-body">' . $meta[$key] . '</div></section>' : '';
        $top = $text('intro_html', 'ps-intro') . ($meta['top_html'] ?? '');
        $bottom = $text('extra_html', 'ps-extra') . ($meta['bottom_html'] ?? '');
        if ($top !== '') {
            $content = preg_match('/<main\b[^>]*>/', $content) ? (string) preg_replace('/(<main\b[^>]*>)/', '$1' . strtr($top, ['\\' => '\\\\', '$' => '\\$']), $content, 1) : $top . $content;
        }
        if ($bottom !== '') {
            $end = strrpos($content, '</main>');
            $content = $end !== false ? substr($content, 0, $end) . $bottom . substr($content, $end) : $content . $bottom;
        }
        if (!empty($meta['preview'])) {
            $content .= '<p class="ps-preview" role="status">Preview of unsaved changes. Visitors do not see this.</p>';
        }
        return $this->render('layout', $meta + ['content' => $content, 'sections' => $top . $bottom !== '' || !empty($meta['has_sections']) || !empty($meta['preview'])]);
    }
}
