<?php
namespace Oslo;

final class Config
{
    private function __construct(private array $values) {}

    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public static function load(string $path): self
    {
        if (!is_file($path)) {
            throw new \RuntimeException("Config file not found: $path");
        }
        return new self(require $path);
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
