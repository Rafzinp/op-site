<?php
namespace Oslo\Security;

final class Csrf
{
    public static function token(Session $session): string
    {
        $token = $session->get('csrf');
        if (!is_string($token)) {
            $token = bin2hex(random_bytes(32));
            $session->set('csrf', $token);
        }
        return $token;
    }

    public static function check(Session $session, ?string $given): bool
    {
        $token = $session->get('csrf');
        return is_string($token) && is_string($given) && hash_equals($token, $given);
    }
}
