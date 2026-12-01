<?php
namespace Oslo\Security;

interface Session
{
    /** Reading never creates a session: a visitor who only browses gets no cookie. */
    public function get(string $key): mixed;
    public function set(string $key, mixed $value): void;
    public function remove(string $key): void;
    public function regenerate(): void;
    /** Ends the session and removes its cookie. */
    public function destroy(): void;
    public function id(): string;
}
