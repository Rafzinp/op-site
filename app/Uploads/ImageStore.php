<?php
namespace Oslo\Uploads;

/** Public images: checked by content, re-encoded to WebP, renamed. */
final class ImageStore
{
    private const MAX_BYTES = 8 * 1024 * 1024;
    private const MAX_INPUT_SIDE = 6000;
    private const MAX_OUTPUT_SIDE = 1200;
    private const TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    public function __construct(private string $publicDir) {}

    public static function wasSent(?array $file): bool
    {
        return $file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }

    /** One list of single uploads from either shape of $_FILES for a field that takes several files. */
    public static function sentFiles(mixed $field): array
    {
        if (!is_array($field)) {
            return [];
        }
        if (isset($field['name']) && is_array($field['name'])) {
            $out = [];
            foreach (array_keys($field['name']) as $i) {
                $out[] = ['name' => $field['name'][$i], 'type' => $field['type'][$i] ?? '', 'tmp_name' => $field['tmp_name'][$i] ?? '', 'error' => $field['error'][$i] ?? UPLOAD_ERR_NO_FILE, 'size' => $field['size'][$i] ?? 0];
            }
            $field = $out;
        } elseif (isset($field['name'])) {
            $field = [$field];
        }
        return array_values(array_filter($field, static fn ($f) => self::wasSent($f)));
    }

    /** @return string public path, e.g. /uploads/products/abc.webp */
    public function store(array $file, string $folder): string
    {
        UploadError::check($file, '8 MB');
        $path = $file['tmp_name'];
        if (filesize($path) > self::MAX_BYTES) {
            throw new UploadError('That file is too large. The limit is 8 MB.');
        }
        $info = @getimagesize($path);
        if (!$info || !in_array($info[2], self::TYPES, true)) {
            throw new UploadError('Use a JPG, PNG or WebP image.');
        }
        [$width, $height] = $info;
        if ($width > self::MAX_INPUT_SIDE || $height > self::MAX_INPUT_SIDE) {
            throw new UploadError('The image is too big. Keep each side to 6000 pixels or fewer.');
        }
        ini_set('memory_limit', '384M');
        $source = @imagecreatefromstring(file_get_contents($path));
        if (!$source) {
            throw new UploadError('That image could not be read.');
        }
        $scale = min(1, self::MAX_OUTPUT_SIDE / max($width, $height));
        [$w, $h] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
        $target = imagecreatetruecolor($w, $h);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $w, $h, $width, $height);

        $folder = preg_replace('/[^a-z]/', '', $folder);
        $dir = "{$this->publicDir}/uploads/$folder";
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create $dir");
        }
        $name = bin2hex(random_bytes(16)) . '.webp';
        if (!imagewebp($target, "$dir/$name", 82)) {
            throw new \RuntimeException('Could not save the image.');
        }
        return "/uploads/$folder/$name";
    }
}
