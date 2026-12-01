<?php
namespace Oslo\Security;

/** In-memory session for tests. */
final class ArraySession implements Session
{
    public bool $started = false;
    public bool $destroyed = false;
    private array $data = [];
    private string $id;

    public function __construct()
    {
        $this->id = bin2hex(random_bytes(8));
    }

    public function get(string $key): mixed { return $this->data[$key] ?? null; }
    public function set(string $key, mixed $value): void { $this->started = true; $this->data[$key] = $value; }
    public function remove(string $key): void { unset($this->data[$key]); }
    public function regenerate(): void { $this->id = bin2hex(random_bytes(8)); }
    public function destroy(): void { $this->destroyed = true; $this->data = []; $this->regenerate(); }
    public function id(): string { return $this->id; }
}
