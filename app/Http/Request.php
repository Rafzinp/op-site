<?php
namespace Oslo\Http;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $post = [],
        public readonly array $files = [],
        public readonly array $server = [],
    ) {}

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        return new self($_SERVER['REQUEST_METHOD'] ?? 'GET', rawurldecode($path), $_GET, $_POST, $_FILES, $_SERVER);
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }

    /** A posted value as a trimmed string; arrays and missing keys give ''. */
    public function input(string $key): string
    {
        $v = $this->post[$key] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    public function param(string $key): string
    {
        $v = $this->query[$key] ?? '';
        return is_string($v) ? trim($v) : '';
    }

    public function wantsJson(): bool
    {
        return str_starts_with($this->path, '/api/');
    }
}
