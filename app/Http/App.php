<?php
namespace Oslo\Http;

use Oslo\Config;
use Oslo\Mail\Message;
use Oslo\Mail\Outbox;
use Oslo\Mail\Senders;
use Oslo\Security\AdminAuth;
use Oslo\Security\Csrf;
use Oslo\Site\ContactController;
use Oslo\Security\Session;
use Oslo\View;
use PDO;

final class App
{
    public Router $router;
    /** Replaced in tests to move time forward. */
    public ?\Closure $clock = null;
    public View $view;

    public function __construct(public readonly Config $config, public readonly PDO $db, public readonly Session $session)
    {
        $this->router = new Router();
        $this->view = new View(dirname(__DIR__, 2) . '/templates');
        $this->view->share('app', $this);
        require dirname(__DIR__) . '/routes.php';
    }

    public function time(): int
    {
        return $this->clock ? ($this->clock)() : time();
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
            // inline styles remain in the page markup; all scripts are files on this site
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
                . "font-src https://fonts.gstatic.com; img-src 'self' data: blob:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'",
        ];
        if (str_starts_with((string) $this->config->get('app.url'), 'https://')) {
            $response->headers += ['Strict-Transport-Security' => 'max-age=31536000'];
        }
        return $response;
    }

    private function dispatch(Request $request): Response
    {
        if ($request->method === 'POST') {
            // PHP empties $_POST when the body exceeds post_max_size: say so instead of blaming the token
            if ((int) ($request->server['CONTENT_LENGTH'] ?? 0) > self::bytes(ini_get('post_max_size')) && !$request->post && !$request->files) {
                $limit = str_starts_with($request->path, '/admin') ? 'Images can be up to 8 MB.' : 'Files can be up to 20 MB.';
                return $this->error($request, 413, "That upload is too large. $limit");
            }
            $token = $request->post['_csrf'] ?? $request->server['HTTP_X_CSRF_TOKEN'] ?? null;
            if (!Csrf::check($this->session, is_string($token) ? $token : null)) {
                // an admin whose session has gone is sent to sign in, not to an error page
                if (str_starts_with($request->path, '/admin') && (new AdminAuth($this))->user() === null
                    && !str_starts_with($request->path, '/admin/setup')
                    && !in_array($request->path, ['/admin/login', '/admin/forgot', '/admin/set-password'], true)) {
                    $this->session->set('flash', 'Your session ended, so nothing was changed. Sign in and try again.');
                    return Response::redirect('/admin/login', 303);
                }
                // give a typed contact message back instead of an error page
                return $request->path === '/contact.html'
                    ? ContactController::expired($this, $request)
                    : $this->error($request, 419, 'Your session has expired. Reload the page and try again.');
            }
        }
        $path = rtrim($request->path, '/') ?: '/';
        if (($path === '/admin' || str_starts_with($path, '/admin/'))
            && !in_array($path, ['/admin/login', '/admin/forgot', '/admin/set-password', '/admin/setup', '/admin/setup/database', '/admin/setup/import'], true)
            && (new AdminAuth($this))->user() === null) {
            if ($request->method === 'POST') {
                $this->session->set('flash', 'Your session ended, so nothing was changed. Sign in and try again.');
            }
            return Response::redirect('/admin/login');
        }
        $match = $this->router->match($request->method, $request->path);
        return $match === null
            ? $this->error($request, 404, 'Page not found.')
            : $match[0]($this, $request, $match[1]);
    }

    private bool $mailWaiting = false;

    /** Queue now; sending happens after the visitor has the response, so a slow mail server cannot hold it up. */
    public function mail(Message ...$messages): void
    {
        $outbox = new Outbox($this->db);
        foreach ($messages as $message) {
            $outbox->queue($message);
        }
        $this->deferMail();
    }

    public function deferMail(): void
    {
        $this->mailWaiting = true;
    }

    /** Called by index.php once the response is on its way. Anything left over waits for cron. */
    public function afterResponse(): void
    {
        if (!$this->mailWaiting) {
            return;
        }
        $this->mailWaiting = false;
        try {
            (new Outbox($this->db))->flush(Senders::fromConfig($this->config), 5, 15);
        } catch (\Throwable $e) {
            $this->log($e);
        }
    }

    public function url(string $path): string
    {
        return rtrim((string) $this->config->get('app.url'), '/') . $path;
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
        $file = $dir . '/app.log';
        if (is_file($file) && filesize($file) > 5 * 1024 * 1024) {
            rename($file, "$file.1");   // keeps one older file
        }
        clearstatcache(true, $file);
        error_log(sprintf("[%s] %s: %s in %s:%d\n", gmdate('c'), $e::class, $e->getMessage(), $e->getFile(), $e->getLine()), 3, $file);
    }
}
