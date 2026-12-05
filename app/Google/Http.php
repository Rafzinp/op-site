<?php
namespace Oslo\Google;

interface Http
{
    /**
     * @param list<string> $headers "Name: value" lines
     * @return array{status: int, body: string}
     * @throws GoogleError when Google cannot be reached
     */
    public function request(string $method, string $url, array $headers, string $body): array;
}
