<?php
namespace Oslo\Uploads;

/** Customer artwork. Kept outside the web root; only signed-in admins can download it. */
final class ArtworkStore
{
    private const MAX_BYTES = 20 * 1024 * 1024;
    /** extension => content types it may really contain (Illustrator files are PDF or PostScript inside) */
    private const TYPES = ['pdf' => ['application/pdf'], 'ai' => ['application/pdf', 'application/postscript'], 'png' => ['image/png']];

    public function __construct(private string $storageDir) {}

    /** @return array{path: string, original_name: string, mime: string, size: int} */
    public function store(array $file): array
    {
        UploadError::check($file, '20 MB');
        $size = (int) filesize($file['tmp_name']);
        if ($size > self::MAX_BYTES) {
            throw new UploadError('That file is too large. The limit is 20 MB.');
        }
        $name = mb_substr(preg_replace('/[\x00-\x1F\x7F]+/u', '', basename(mb_scrub((string) ($file['name'] ?? 'artwork')))), -150);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
        if (!isset(self::TYPES[$extension]) || !in_array($mime, self::TYPES[$extension], true)) {
            throw new UploadError('Send a PDF, AI or PNG file.');
        }
        $dir = $this->storageDir . '/artwork';
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create $dir");
        }
        $path = bin2hex(random_bytes(16)) . ".$extension";
        $moved = is_uploaded_file($file['tmp_name']) ? move_uploaded_file($file['tmp_name'], "$dir/$path") : copy($file['tmp_name'], "$dir/$path");
        if (!$moved) {
            throw new \RuntimeException('Could not save the artwork.');
        }
        chmod("$dir/$path", 0600);
        return ['path' => $path, 'original_name' => $name, 'mime' => $mime, 'size' => $size];
    }

    public function path(string $stored): string
    {
        return $this->storageDir . '/artwork/' . basename($stored);
    }

    public function delete(?string $stored): void
    {
        if ($stored && is_file($this->path($stored))) {
            unlink($this->path($stored));
        }
    }
}
