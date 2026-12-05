<?php
namespace Oslo\Uploads;

/** Documents for the media library: only a short list of types, checked by content, stored under a random name. */
final class DocumentStore
{
    public const MAX_BYTES = 15 * 1024 * 1024;
    private const OOXML = ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'];
    /** extension => [allowed content types] */
    private const TYPES = [
        'pdf' => ['application/pdf'],
        'txt' => ['text/plain'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', ...self::OOXML],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', ...self::OOXML],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', ...self::OOXML],
    ];

    public function __construct(private string $publicDir) {}

    /** @return array{path: string, name: string, mime: string, size: int} */
    public function store(array $file): array
    {
        UploadError::check($file, '15 MB');
        $tmp = (string) $file['tmp_name'];
        $size = (int) filesize($tmp);
        if ($size > self::MAX_BYTES) {
            throw new UploadError('That file is too large. The limit is 15 MB.');
        }
        $name = $this->cleanName((string) ($file['name'] ?? 'document'));
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!isset(self::TYPES[$ext])) {
            throw new UploadError('Use a PDF, Word, Excel, PowerPoint, CSV or text file.');
        }
        if ($size === 0) {
            throw new UploadError('That file is empty.');
        }
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $head = (string) file_get_contents($tmp, false, null, 0, 65536);
        if (in_array($ext, ['txt', 'csv'], true)) {
            // very short text files are reported as "octet-stream": plain UTF-8 text is what counts
            $ok = (in_array($mime, self::TYPES[$ext], true) || $mime === 'application/octet-stream') && !str_contains($head, "\0") && mb_check_encoding($head, 'UTF-8');
            $mime = $ok ? 'text/plain' : $mime;
        } else {
            $ok = in_array($mime, self::TYPES[$ext], true) && (!in_array($ext, ['docx', 'xlsx', 'pptx'], true) || str_starts_with($head, "PK\x03\x04"));
        }
        if (!$ok) {
            throw new UploadError("That does not look like a real .$ext file.");
        }
        $dir = $this->publicDir . '/uploads/files';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create $dir");
        }
        $stored = bin2hex(random_bytes(16)) . ".$ext";
        if (!copy($tmp, "$dir/$stored")) {
            throw new \RuntimeException('Could not save the file.');
        }
        return ['path' => "/uploads/files/$stored", 'name' => $name, 'mime' => $mime, 'size' => $size];
    }

    /** The name a person sees: no folders, no control characters, a sensible length. */
    private function cleanName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F<>"|?*]+/u', '', $name) ?? '';
        $name = mb_substr(trim($name), -120);
        return $name !== '' ? $name : 'document';
    }
}
