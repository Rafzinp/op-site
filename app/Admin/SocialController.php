<?php
namespace Oslo\Admin;

use Oslo\Data\Media;
use Oslo\Data\SocialLinks;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Uploads\ImageStore;
use Oslo\Uploads\UploadError;

/** Social media links shown in the header and footer. */
final class SocialController
{
    private const NEW = ['id' => null, 'platform' => 'facebook', 'label' => '', 'url' => '', 'icon_path' => '', 'in_header' => 1, 'in_footer' => 1, 'enabled' => 1];

    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/social', fn (App $a) => Page::render($a, 'social', ['links' => (new SocialLinks($a->db))->all()], 'Social links'));
        $r->get('/admin/social/new', fn (App $a) => self::form($a, self::NEW));
        $r->post('/admin/social/new', fn (App $a, Request $q) => self::save($a, $q, self::NEW));
        $r->get('/admin/social/{id}', fn (App $a, Request $q, array $p) => ($link = (new SocialLinks($a->db))->find((int) $p['id']))
            ? self::form($a, $link) : $a->error($q, 404, 'Page not found.'));
        $r->post('/admin/social/{id}', fn (App $a, Request $q, array $p) => ($link = (new SocialLinks($a->db))->find((int) $p['id']))
            ? self::save($a, $q, $link) : $a->error($q, 404, 'Page not found.'));
        foreach (['toggle', 'up', 'down', 'delete'] as $action) {
            $r->post("/admin/social/{id}/$action", fn (App $a, Request $q, array $p) => self::change($a, $q, (int) $p['id'], $action));
        }
    }

    private static function form(App $app, array $link, array $errors = [], int $status = 200): Response
    {
        return Page::render($app, 'social-edit', ['l' => $link, 'errors' => $errors], $link['id'] ? 'Edit social link' : 'New social link', $status);
    }

    private static function save(App $app, Request $req, array $existing): Response
    {
        $v = ['platform' => $req->input('platform'), 'label' => $req->input('label'), 'url' => $req->input('url'),
            'icon_path' => $req->input('remove_icon') === '1' ? '' : $existing['icon_path']];
        foreach (['in_header', 'in_footer', 'enabled'] as $flag) {
            $v[$flag] = $req->input($flag) === '1' ? 1 : 0;
        }
        $errors = [];
        if (!isset(SocialLinks::PLATFORMS[$v['platform']])) {
            $errors['platform'] = 'Choose one from the list.';
        } elseif ($v['label'] === '' && $v['platform'] !== 'custom') {
            $v['label'] = SocialLinks::PLATFORMS[$v['platform']];
        }
        if ($v['label'] === '' || mb_strlen($v['label']) > 60) {
            $errors['label'] = $v['label'] === '' ? 'Give this link a name.' : 'Use 60 characters or fewer.';
        }
        if (strlen($v['url']) > 300 || !preg_match('#^https://[^\s\\\\<>"\']+$#', $v['url'])) {
            $errors['url'] = 'Use a full https:// address, up to 300 characters.';
        }
        $file = $req->files['icon'] ?? null;
        if (!$errors && ImageStore::wasSent($file)) {
            try {
                $v['icon_path'] = (new ImageStore($app->config->get('app.public')))->store($file, 'social');
                (new Media($app->db))->addImageFile($app->config->get('app.public'), $v['icon_path'], (string) ($file['name'] ?? ''));
            } catch (UploadError $e) {
                $errors['icon'] = $e->getMessage();
            }
        }
        if ($errors) {
            return self::form($app, $v + ['id' => $existing['id']], $errors, 422);
        }
        (new SocialLinks($app->db))->save($existing['id'] === null ? null : (int) $existing['id'], $v);
        return Page::done($app, 'Saved. The website shows the change now.', '/admin/social');
    }

    private static function change(App $app, Request $req, int $id, string $action): Response
    {
        $links = new SocialLinks($app->db);
        if (!$links->find($id)) {
            return $app->error($req, 404, 'Page not found.');
        }
        match ($action) {
            'toggle' => $links->toggle($id),
            'up' => $links->move($id, -1),
            'down' => $links->move($id, 1),
            'delete' => $links->delete($id),
        };
        return Page::done($app, $action === 'delete' ? 'Link deleted.' : 'Saved. The website shows the change now.', '/admin/social');
    }
}
