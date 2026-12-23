<?php

class SupabaseRestClient
{
    private string $baseUrl;
    private string $apiKey;

    public function __construct(?array $configuration = null)
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('The PHP cURL extension is required for Supabase REST requests.');
        }

        $configuration = $configuration ?? $this->loadConfiguration();
        $url = trim((string)($configuration['url'] ?? ''));
        $apiKey = trim((string)($configuration['service_role_key'] ?? ''));
        $parts = parse_url($url);

        if ($url === '' || $apiKey === '' || !is_array($parts)
            || strtolower($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])) {
            throw new RuntimeException('Configure a valid HTTPS Supabase URL and service-role key in the PHP environment or database/supabase-config.php.');
        }

        $this->baseUrl = rtrim($url, '/');
        $this->apiKey = $apiKey;
    }

    public function table(string $table, string $method = 'GET', ?array $data = null, array $filters = []): array
    {
        if (!preg_match('/^[a-z][a-z0-9_]*$/i', $table)) {
            throw new InvalidArgumentException('Invalid Supabase table name.');
        }

        $response = $this->send('/rest/v1/' . rawurlencode($table), $method, $data, $filters);
        if (!is_array($response)) {
            throw new RuntimeException('Supabase returned an unexpected table response.');
        }
        return $response;
    }

    public function rpc(string $function, array $arguments = []): mixed
    {
        if (!preg_match('/^[a-z_][a-z0-9_]*$/i', $function)) {
            throw new InvalidArgumentException('Invalid Supabase RPC function name.');
        }

        return $this->send('/rest/v1/rpc/' . rawurlencode($function), 'POST', $arguments);
    }

    private function send(string $path, string $method, ?array $data, array $filters = []): mixed
    {
        $method = strtoupper($method);
        if (!in_array($method, ['GET', 'POST', 'PATCH', 'DELETE'], true)) {
            throw new InvalidArgumentException('Unsupported Supabase REST method.');
        }

        $query = http_build_query($filters, '', '&', PHP_QUERY_RFC3986);
        $url = $this->baseUrl . $path . ($query !== '' ? '?' . $query : '');
        $headers = [
            'apikey: ' . $this->apiKey,
            'Authorization: Bearer ' . $this->apiKey,
            'Accept: application/json'
        ];
        if ($data !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if ($method !== 'GET') {
            $headers[] = 'Prefer: return=representation';
        }

        $handle = curl_init($url);
        if ($handle === false) {
            throw new RuntimeException('Could not initialize a Supabase REST request.');
        }

        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CUSTOMREQUEST => $method
        ];
        if ($data !== null) {
            try {
                $options[CURLOPT_POSTFIELDS] = json_encode($data, JSON_THROW_ON_ERROR);
            } catch (JsonException $error) {
                curl_close($handle);
                throw new InvalidArgumentException('Supabase request data could not be encoded as JSON.', 0, $error);
            }
        }
        if (!curl_setopt_array($handle, $options)) {
            curl_close($handle);
            throw new RuntimeException('Could not configure the Supabase REST request.');
        }

        $body = curl_exec($handle);
        $status = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $curlError = curl_error($handle);
        curl_close($handle);

        if ($body === false) {
            throw new RuntimeException('Supabase REST request failed: ' . ($curlError ?: 'unknown cURL error'));
        }
        if ($status < 200 || $status >= 300) {
            $details = $this->errorDetails($body);
            throw new RuntimeException("Supabase REST request failed with HTTP $status: $details");
        }
        if ($body === '') {
            return [];
        }

        try {
            return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException('Supabase returned invalid JSON.', 0, $error);
        }
    }

    private function errorDetails(string $body): string
    {
        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            return 'The server returned an unreadable error response.';
        }

        if (is_array($decoded)) {
            foreach (['message', 'hint', 'details'] as $field) {
                if (isset($decoded[$field]) && is_string($decoded[$field]) && $decoded[$field] !== '') {
                    return $decoded[$field];
                }
            }
        }
        return 'The server rejected the request.';
    }

    private function loadConfiguration(): array
    {
        $configPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'supabase-config.php';
        $localConfiguration = [];
        if (is_file($configPath)) {
            $loadedConfiguration = require $configPath;
            if (!is_array($loadedConfiguration)) {
                throw new RuntimeException('database/supabase-config.php must return an array.');
            }
            $localConfiguration = $loadedConfiguration;
        }

        $url = $this->environmentValue('ZA_SUPABASE_URL');
        $key = $this->environmentValue('ZA_SUPABASE_SERVICE_ROLE_KEY');

        return [
            'url' => $url !== '' ? $url : ($localConfiguration['url'] ?? ''),
            'service_role_key' => $key !== '' ? $key : ($localConfiguration['service_role_key'] ?? '')
        ];
    }

    private function environmentValue(string $name): string
    {
        $value = $_ENV[$name] ?? getenv($name);
        return is_string($value) ? trim($value) : '';
    }
}
