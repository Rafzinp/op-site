<?php
namespace Oslo\Http;

use Oslo\Config;
use Oslo\Security\Csrf;
use Oslo\Security\Session;
use Oslo\View;
use PDO;

final class App
{
    public Router $router;
    public View $view;

    public function __construct(public readonly Config $config, public readonly PDO $db, public readonly Session $session)
    {
        $this->router = new Router();
        $this->view = new View(dirname(__DIR__, 2) . '/templates');
        $this->view->share('app', $this);
        require dirname(__DIR__) . '/routes.php';
    }

    public function handle(Request $request): Response
    {
        try {
            $response = $this->dispatch($request);
        } catch (\Throwable $e) {
            $this->log($e);
            $response = $this->error($request, 500, 'Something went wrong. Please try again.');
        }
        $response->headers += [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];
        return $response;
    }

    private function dispatch(Request $request): Response
    {
        if ($request->method === 'POST') {
            // PHP empties $_POST when the body exceeds post_max_size: say so instead of blaming the token
            if ((int) ($request->server['CONTENT_LENGTH'] ?? 0) > self::bytes(ini_get('post_max_size')) && !$request->post && !$request->files) {
                return $this->error($request, 413, 'That upload is too large. Files can be up to 20 MB.');
            }
            $token = $request->post['_csrf'] ?? $request->server['HTTP_X_CSRF_TOKEN'] ?? null;
            if (!Csrf::check($this->session, is_string($token) ? $token : null)) {
                return $this->error($request, 419, 'Your session has expired. Reload the page and try again.');
            }
        }
        $match = $this->router->match($request->method, $request->path);
        return $match === null
            ? $this->error($request, 404, 'Page not found.')
            : $match[0]($this, $request, $match[1]);
    }

    private static function bytes(string $v): int
    {
        $n = (int) $v;
        return match (strtoupper(substr(trim($v), -1))) { 'G' => $n << 30, 'M' => $n << 20, 'K' => $n << 10, default => $n };
    }

    public function error(Request $request, int $status, string $message): Response
    {
        if ($request->wantsJson()) {
            return Response::json(['errors' => ['form' => $message]], $status);
        }
        return Response::html($this->view->render('error', ['message' => $message]), $status);
    }

    public function log(\Throwable $e): void
    {
        $dir = $this->config->get('app.storage') . '/logs';
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        error_log(sprintf("[%s] %s: %s in %s:%d\n", gmdate('c'), $e::class, $e->getMessage(), $e->getFile(), $e->getLine()), 3, $dir . '/app.log');
    }
}
