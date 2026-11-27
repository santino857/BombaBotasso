<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class MercadoPago extends BaseConfig
{
    public string $publicKey = '';
    public string $accessToken = '';
    public string $webhookSecret = '';
    public string $currency = 'ARS';
    public string $apiBaseUrl = 'https://api.mercadopago.com';

    public function __construct()
    {
        parent::__construct();

        $this->publicKey = $this->readEnv('MP_PUBLIC_KEY', $this->publicKey);
        $this->accessToken = $this->readEnv('MP_ACCESS_TOKEN', $this->accessToken);
        $this->webhookSecret = $this->readEnv('MP_WEBHOOK_SECRET', $this->webhookSecret);
    }

    public function isSandbox(): bool
    {
        return str_starts_with($this->accessToken, 'TEST-');
    }

    public function isConfigured(): bool
    {
        return trim($this->accessToken) !== '';
    }

    private function readEnv(string $key, string $default = ''): string
    {
        $value = getenv($key);
        if ($value === false || $value === '') {
            $value = $_ENV[$key] ?? $_SERVER[$key] ?? $default;
        }
        return trim((string) $value);
    }
}
