<?php
namespace Oslo\Admin;

use Oslo\Data\Media;
use Oslo\Http\App;
use Oslo\Http\Request;
use Oslo\Http\Response;
use Oslo\Uploads\DocumentStore;
use Oslo\Uploads\ImageStore;
use Oslo\Uploads\UploadError;

/** Images and documents used across the site. */
final class MediaController
{
    private const MAX_FILES = 20;

    public static function routes(App $app): void
    {
        $r = $app->router;
        $r->get('/admin/media', self::index(...));
        $r->post('/admin/media', self::upload(...));
        $r->post('/admin/media/{id}/delete', self::delete(...));
    }

    private static function index(App $app, Request $req): Response
    {
        $media = new Media($app->db);
        $media->sync($app->config->get('app.public'));
        $kind = array_key_exists($req->param('kind'), Media::KINDS) ? $req->param('kind') : 'all';
        $q = mb_substr($req->param('q'), 0, 100);
        return Page::render($app, 'media', $media->page($kind, $q, (int) $req->param('page')) + ['kind' => $kind, 'q' => $q, 'counts' => $media->counts($q)], 'Media library');
    }

    private static function upload(App $app, Request $req): Response
    {
        $files = ImageStore::sentFiles($req->files['files'] ?? ($req->files['file'] ?? null));
        if (!$files) {
            return Page::done($app, 'Choose one or more files to upload.', '/admin/media');
        }
        $public = $app->config->get('app.public');
        $images = new ImageStore($public);
        $documents = new DocumentStore($public);
        $media = new Media($app->db);
        $done = 0;
        $skipped = [];
        foreach (array_slice($files, 0, self::MAX_FILES) as $file) {
            $name = basename(str_replace('\\', '/', (string) ($file['name'] ?? 'file')));
            try {
                if (self::isImage($file)) {
                    $path = $images->store($file, 'media');
                    $media->addImageFile($public, $path, $name);
                } else {
                    $d = $documents->store($file);
                    $media->add($d['path'], $d['name'], 'document', $d['mime'], $d['size']);
                }
                $done++;
            } catch (UploadError $e) {
                $skipped[] = mb_substr($name, 0, 60) . ': ' . $e->getMessage();
            }
        }
        if (count($files) > self::MAX_FILES) {
            $skipped[] = 'Only ' . self::MAX_FILES . ' files can be uploaded at once.';
        }
        $message = ($done === 1 ? '1 file uploaded.' : "$done files uploaded.") . ($skipped ? ' Not uploaded: ' . implode(' ', $skipped) : '');
        return Page::done($app, $message, '/admin/media');
    }

    /** Pictures go through the image checks; everything else is judged as a document. */
    private static function isImage(array $file): bool
    {
        $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'svg', 'avif', 'heic'], true);
    }

    private static function delete(App $app, Request $req, array $p): Response
    {
        $media = new Media($app->db);
        $item = $media->find((int) $p['id']);
        if (!$item) {
            return $app->error($req, 404, 'Page not found.');
        }
        if ($used = $media->usedBy($item['path'])) {
            return Page::done($app, 'This file is in use by ' . implode(', ', array_slice($used, 0, 3)) . (count($used) > 3 ? ' and more' : '') . '. Change those first, then delete it.', '/admin/media');
        }
        $file = $app->config->get('app.public') . $item['path'];
        // only files inside the uploads folder can be removed, whatever the database says
        if (str_starts_with($item['path'], '/uploads/') && !str_contains($item['path'], '..') && is_file($file)) {
            unlink($file);
        }
        $media->delete((int) $item['id']);
        return Page::done($app, 'File deleted.', '/admin/media');
    }
}
