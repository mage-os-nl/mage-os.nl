<?php declare(strict_types=1);

namespace MageOsNl;

use InvalidArgumentException;
use RuntimeException;

class Eventbrite
{
    public function __construct(private string $token)
    {
        if (trim($token) === '' || strpbrk($token, "\r\n") !== false) {
            throw new InvalidArgumentException('A valid Eventbrite OAuth token is required.');
        }
    }

    public function canConnect(): bool
    {
        $response = $this->request('users/me/');
        return $response['code'] >= 200 && $response['code'] < 300;
    }

    public function makeRequest(string $verb, string $endpoint): array
    {
        if (strtolower($verb) !== 'get') {
            throw new InvalidArgumentException('Only GET requests are supported.');
        }

        $response = $this->request($endpoint);
        if ($response['code'] < 200 || $response['code'] >= 300) {
            throw new RuntimeException('Eventbrite returned HTTP ' . $response['code'] . '.');
        }

        return $response;
    }

    private function request(string $endpoint): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Authorization: Bearer {$this->token}\r\nAccept: application/json\r\n",
                'timeout' => 30,
                'ignore_errors' => true,
                'follow_location' => 0,
            ],
        ]);
        $stream = @fopen('https://www.eventbriteapi.com/v3/' . $endpoint, 'r', false, $context);
        if ($stream === false) {
            throw new RuntimeException('Unable to connect to Eventbrite.');
        }

        try {
            $headers = stream_get_meta_data($stream)['wrapper_data'] ?? [];
            $body = stream_get_contents($stream);
        } finally {
            fclose($stream);
        }

        $code = 0;
        foreach ($headers as $header) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $header, $match)) {
                $code = (int) $match[1];
            }
        }
        if ($body === false || $code === 0) {
            throw new RuntimeException('Invalid response from Eventbrite.');
        }

        $data = json_decode($body, true);
        if ($code >= 200 && $code < 300 && (!is_array($data) || json_last_error() !== JSON_ERROR_NONE)) {
            throw new RuntimeException('Invalid JSON response from Eventbrite.');
        }

        return ['code' => $code, 'headers' => $headers, 'body' => $data];
    }
}
