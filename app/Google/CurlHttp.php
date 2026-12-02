<?php
namespace Oslo\Google;

/** Talks to Google over HTTPS: with curl when the host has it, otherwise with PHP streams. */
final class CurlHttp implements Http
{
    public function request(string $method, string $url, array $headers, string $body): array
    {
        if (!str_starts_with($url, 'https://')) {
            throw new GoogleError('Only secure addresses are used for Google.');
        }
        if (function_exists('curl_init')) {
            $c = curl_init($url);
            curl_setopt_array($c, [
                CURLOPT_CUSTOMREQUEST => $method, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
            ]);
            $response = curl_exec($c);
            $status = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
            $error = curl_error($c);
            curl_close($c);
            if ($response === false) {
                throw new GoogleError('Could not reach Google' . ($error !== '' ? " ($error)" : '') . '.');
            }
            return ['status' => $status, 'body' => (string) $response];
        }
        $context = stream_context_create(['http' => ['method' => $method, 'header' => implode("\r\n", $headers), 'content' => $body, 'timeout' => 20, 'ignore_errors' => true, 'follow_location' => 0]]);
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            throw new GoogleError('Could not reach Google.');
        }
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            }
        }
        return ['status' => $status, 'body' => $response];
    }
}
