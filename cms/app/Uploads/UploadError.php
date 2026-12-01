<?php
namespace Oslo\Uploads;

/** The message is safe to show to the person uploading. */
final class UploadError extends \RuntimeException
{
    /** Turns PHP's own upload error codes into a message; null when the file arrived. */
    public static function check(array $file, string $limit): void
    {
        $code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if (is_array($code)) {
            throw new self('Upload one file only.');
        }
        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            throw new self("That file is too large. The limit is $limit.");
        }
        if ($code !== UPLOAD_ERR_OK || !is_file((string) ($file['tmp_name'] ?? ''))) {
            throw new self('The file did not upload. Please try again.');
        }
    }
}
