<?php
namespace Oslo;

final class Config
{
    private function __construct(private array $values) {}

    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    /** A copy with these mail values on top of the file's. */
    public function withMail(array $mail): self
    {
        $values = $this->values;
        $values['mail'] = $mail + ($values['mail'] ?? []);
        return new self($values);
    }

    public static function load(string $path): self
    {
        if (!is_file($path)) {
            throw new \RuntimeException("Config file not found: $path");
        }
        return new self(require $path);
    }

    /** Names of what is wrong, for the log. Values are never included. @return string[] */
    public function problems(): array
    {
        $bad = [];
        if ((string) $this->get('db.dsn', '') === '') {
            $bad[] = 'db.dsn is empty';
        }
        $url = (string) $this->get('app.url', '');
        if (!preg_match('#^https?://[^/]+$#', $url)) {
            $bad[] = 'app.url must be a full address with no trailing slash';
        }
        if (strlen((string) $this->get('app.key', '')) < 32) {
            $bad[] = 'app.key must be at least 32 random characters';
        }
        $token = (string) $this->get('app.setup_token', '');
        if ($token !== '' && strlen($token) < 16) {
            $bad[] = 'app.setup_token must be empty or at least 16 characters';
        }
        $storage = realpath((string) $this->get('app.storage', '')) ?: '';
        $public = realpath((string) $this->get('app.public', '')) ?: '';
        if ($storage === '') {
            $bad[] = 'app.storage is not a folder';
        }
        if ($public === '') {
            $bad[] = 'app.public is not a folder';
        }
        if ($storage !== '' && $public !== '' && str_starts_with($storage . '/', $public . '/')) {
            $bad[] = 'app.storage must not be inside the web root';
        }
        $driver = $this->get('mail.driver', 'file');
        if (!in_array($driver, ['file', 'smtp'], true)) {
            $bad[] = 'mail.driver must be "smtp" or "file"';
        } elseif ($driver === 'smtp' && ((string) $this->get('mail.host', '') === '' || (string) $this->get('mail.from', '') === '')) {
            $bad[] = 'mail.host and mail.from are required for smtp';
        }
        return $bad;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $node = $this->values;
        foreach (explode('.', $key) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) {
                return $default;
            }
            $node = $node[$part];
        }
        return $node;
    }
}
