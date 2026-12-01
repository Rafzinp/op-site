<?php
namespace Oslo\Http;

use Oslo\Config;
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
        $match = $this->router->match($request->method, $request->path);
        return $match === null
            ? $this->error($request, 404, 'Page not found.')
            : $match[0]($this, $request, $match[1]);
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
