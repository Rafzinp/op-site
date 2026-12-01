<?php
namespace Oslo\Http;

final class Response
{
    public function __construct(public int $status = 200, public array $headers = [], public string $body = '', public ?string $file = null) {}

    public static function html(string $body, int $status = 200): self
    {
        return new self($status, ['Content-Type' => 'text/html; charset=utf-8'], $body);
    }

    public static function redirect(string $to, int $status = 302): self
    {
        return new self($status, ['Location' => $to]);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self($status, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'],
            json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("$name: $value");
        }
        if ($this->file !== null) {
            readfile($this->file);
            return;
        }
        // with the length known, the browser has the whole reply even while the script keeps working
        header('Content-Length: ' . strlen($this->body));
        echo $this->body;
        while (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();
    }
}
