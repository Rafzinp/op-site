<?php
namespace Oslo\Http;

use Oslo\Config;
use Oslo\Data\Activity;
use Oslo\Data\Admins;
use Oslo\Data\Redirects;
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
    /** Unsaved changes being previewed: path, and sections or text. @var ?array<string,mixed> */
    public ?array $preview = null;
    /** The address being served, without a trailing slash. Used by the admin menu to mark the current page. */
    public string $path = '/';
    /** Replaced in tests so no call leaves the machine. */
    public ?\Oslo\Google\Http $http = null;

    public function http(): \Oslo\Google\Http
    {
        return $this->http ??= new \Oslo\Google\CurlHttp();
    }

    public function __construct(public readonly Config $config, public readonly PDO $db, public readonly Session $session)
    {
        $this->router = new Router();
        $this->view = new View(dirname(__DIR__, 2) . '/templates');
        $this->view->share('app', $this);
        require dirname(__DIR__) . '/routes.php';
    }

    /**
     * The content security policy. Outside tools are allowed only when they are switched on in the admin.
     * $features: ga4, gtm, clarity, pixel (true), nonce (string) and hosts (list) for custom code.
     * @param array<string,mixed> $features
     */
    public static function csp(array $features = []): string
    {
        $script = $connect = $img = [];
        $google = ['connect' => ['https://*.google-analytics.com', 'https://*.analytics.google.com', 'https://*.googletagmanager.com'], 'img' => ['https://*.google-analytics.com', 'https://*.googletagmanager.com']];
        if (!empty($features['ga4']) || !empty($features['gtm'])) {
            array_push($script, 'https://www.googletagmanager.com');
            array_push($connect, ...$google['connect']);
            array_push($img, ...$google['img']);
        }
        if (!empty($features['clarity'])) {
            array_push($script, 'https://www.clarity.ms', 'https://scripts.clarity.ms');
            array_push($connect, 'https://*.clarity.ms');
            array_push($img, 'https://*.clarity.ms', 'https://c.bing.com');
        }
        if (!empty($features['pixel'])) {
            array_push($script, 'https://connect.facebook.net');
            array_push($connect, 'https://www.facebook.com', 'https://connect.facebook.net');
            array_push($img, 'https://www.facebook.com');
        }
        if (!empty($features['nonce'])) {
            $script[] = "'nonce-{$features['nonce']}'";
            array_push($script, ...array_map(static fn ($h) => "https://$h", $features['hosts'] ?? []));
            $connect[] = 'https:';
            $img[] = 'https:';
        }
        $list = static fn (array $items): string => $items ? ' ' . implode(' ', array_unique($items)) : '';
        return "default-src 'self'; script-src 'self'{$list($script)}; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
            . "font-src https://fonts.gstatic.com; img-src 'self' data: blob:{$list($img)}; connect-src 'self'{$list($connect)}; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";
    }

    public function time(): int
    {
        return $this->clock ? ($this->clock)() : time();
    }

    public function handle(Request $request): Response
    {
        $this->path = rtrim($request->path, '/') ?: '/';
        // who is signed in is read before the action: signing out ends the session
        $actor = $request->method === 'POST' && str_starts_with($request->path, '/admin') ? $this->session->get('admin_id') : null;
        try {
            $response = $this->dispatch($request);
        } catch (\Throwable $e) {
            $this->log($e);
            $response = $this->error($request, 500, 'Something went wrong. Please try again.');
        }
        if ($request->method === 'POST' && str_starts_with($request->path, '/admin')) {
            $this->recordActivity($request, $response, is_int($actor) ? $actor : null);
        }
        $response->headers += [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            // inline styles remain in the page markup; all scripts are files on this site
            'Content-Security-Policy' => self::csp(),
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
            && ($admin = (new AdminAuth($this))->user()) === null) {
            if ($request->method === 'POST') {
                $this->session->set('flash', 'Your session ended, so nothing was changed. Sign in and try again.');
            }
            return Response::redirect('/admin/login');
        }
        // a signed-in person needs the right role for the address: an address nobody listed needs an administrator
        if (isset($admin) && $admin !== null && !\Oslo\Security\Permissions::allows($admin, $request->method, $path)) {
            return \Oslo\Admin\Page::render($this, 'forbidden', [], 'No access', 403);
        }
        if (($request->method === 'GET' || $request->method === 'HEAD') && $path !== '/admin' && !str_starts_with($path, '/admin/')) {
            $redirects = new Redirects($this->db);
            if ($redirect = $redirects->find($path)) {
                $redirects->hit((int) $redirect['id']);
                return Response::redirect($redirect['to_url'], (int) $redirect['code']);
            }
        }
        $match = $this->router->match($request->method, $request->path);
        if ($match === null && ($custom = \Oslo\Site\PageController::custom($this, $request)) !== null) {
            return $custom;
        }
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
            (new Outbox($this->db))->flush(Senders::fromConfig($this->config, $this->db), 5, 15);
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
        if ($status === 404 && $request->method === 'GET' && !str_starts_with($request->path, '/admin')) {
            try {
                (new Redirects($this->db))->miss($request->path);
            } catch (\Throwable $e) {
                $this->log($e);
            }
        }
        if ($request->wantsJson()) {
            return Response::json(['errors' => ['form' => $message]], $status);
        }
        return Response::html($this->view->render('error', ['message' => $message]), $status);
    }

    /** Writes the admin activity entry for a form that succeeded (it answered with a redirect). Never breaks the request. */
    private function recordActivity(Request $request, Response $response, ?int $actor): void
    {
        try {
            $login = rtrim($request->path, '/') === '/admin/login';
            if (!in_array($response->status, [301, 302, 303, 307], true) || (($response->headers['Location'] ?? '') === '/admin/login' && !str_ends_with($request->path, '/logout'))) {
                return;
            }
            $event = Activity::describe(rtrim($request->path, '/'), $request->post);
            $id = $login ? $this->session->get('admin_id') : $actor;
            if ($event === null || !is_int($id)) {
                return;
            }
            $admin = (new Admins($this->db))->find($id);
            (new Activity($this->db))->record($id, $admin['name'] ?? '', ...$event);
        } catch (\Throwable $e) {
            $this->log($e);
        }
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
