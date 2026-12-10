<?php

namespace App\Services\Wallet;

use App\Models\LoyaltyCard;
use Firebase\JWT\JWT;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Google Wallet API (tarjetas de fidelización), autenticada como cuenta de
 * servicio con OAuth 2.0 JWT bearer, igual que la carga de facturación. La
 * cuenta de servicio debe estar agregada como usuario del emisor en la
 * consola de Google Pay & Wallet. Las credenciales solo viven en el
 * servidor: al navegador únicamente llega el enlace firmado.
 *
 * El objeto de cada paciente se crea por API antes de entregar el enlace,
 * así el JWT solo referencia su id y el saldo se puede actualizar después
 * sin que el paciente vuelva a agregar la tarjeta.
 */
class GoogleWalletIssuer implements WalletIssuer
{
    private const API = 'https://walletobjects.googleapis.com/walletobjects/v1/';

    private const SCOPE = 'https://www.googleapis.com/auth/wallet_object.issuer';

    private const SAVE_URL = 'https://pay.google.com/gp/v/save/';

    public function syncClass(): void
    {
        $payload = $this->classPayload();
        $id = rawurlencode($payload['id']);

        $response = $this->request()->get(self::API.'loyaltyClass/'.$id);

        if ($response->status() === 404) {
            $response = $this->request()->post(self::API.'loyaltyClass', $payload);
        } elseif ($response->successful()) {
            $response = $this->request()->patch(self::API.'loyaltyClass/'.$id, $payload);
        }

        $this->ensureSuccessful($response, 'sincronizar la clase de la tarjeta');
    }

    public function syncObject(LoyaltyCard $card): void
    {
        $payload = $this->objectPayload($card);
        $id = rawurlencode($payload['id']);

        $response = $this->request()->patch(self::API.'loyaltyObject/'.$id, $payload);

        if ($response->status() === 404) {
            $response = $this->request()->post(self::API.'loyaltyObject', $payload);
        }

        $this->ensureSuccessful($response, 'sincronizar la tarjeta del paciente');

        $card->update([
            'wallet_object_id' => $payload['id'],
            'wallet_synced_at' => now(),
        ]);
    }

    public function saveUrl(LoyaltyCard $card): string
    {
        $credentials = $this->credentials();

        $jwt = JWT::encode([
            'iss' => $credentials['client_email'],
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => time(),
            'origins' => [config('app.url')],
            'payload' => [
                'loyaltyObjects' => [['id' => $this->objectId($card)]],
            ],
        ], $credentials['private_key'], 'RS256');

        return self::SAVE_URL.$jwt;
    }

    /** @return array<string, mixed> */
    public function classPayload(): array
    {
        $config = config('services.google_wallet');

        $payload = [
            'id' => $this->issuerId().'.'.$config['class_suffix'],
            'issuerName' => $config['issuer_name'],
            'programName' => $config['program_name'],
            'programLogo' => $this->image($config['logo_url'], $config['issuer_name']),
            'hexBackgroundColor' => $config['background_color'],
            'countryCode' => 'CO',
            'reviewStatus' => 'UNDER_REVIEW',
            'multipleDevicesAndHoldersAllowedStatus' => 'ONE_USER_ALL_DEVICES',
        ];

        if ($config['hero_url']) {
            $payload['heroImage'] = $this->image($config['hero_url'], $config['program_name']);
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    public function objectPayload(LoyaltyCard $card): array
    {
        $card->loadMissing('patient');
        $patient = $card->patient;

        return [
            'id' => $this->objectId($card),
            'classId' => $this->issuerId().'.'.config('services.google_wallet.class_suffix'),
            'state' => $card->isActive() ? 'ACTIVE' : 'INACTIVE',
            'accountId' => $card->membershipNumber(),
            'accountName' => $patient->fullName(),
            'loyaltyPoints' => [
                'label' => 'Puntos',
                'balance' => ['int' => $card->isActive() ? $patient->pointsBalance() : 0],
            ],
            'barcode' => [
                'type' => 'QR_CODE',
                'value' => $card->publicUrl(),
                'alternateText' => $card->membershipNumber(),
            ],
            'linksModuleData' => [
                'uris' => [[
                    'uri' => $card->publicUrl(),
                    'description' => 'Ver saldo, vencimientos y movimientos',
                    'id' => 'consulta',
                ]],
            ],
        ];
    }

    /** Ignora ids de otro emisor o del driver stub (p. ej. «stub.paciente-12»). */
    private function objectId(LoyaltyCard $card): string
    {
        $prefix = $this->issuerId().'.';

        if ($card->wallet_object_id !== null && str_starts_with($card->wallet_object_id, $prefix)) {
            return $card->wallet_object_id;
        }

        return $prefix.$card->walletObjectSuffix();
    }

    private function issuerId(): string
    {
        $issuerId = config('services.google_wallet.issuer_id');

        if (! $issuerId) {
            throw new WalletException('GOOGLE_WALLET_ISSUER_ID no está configurado.');
        }

        return (string) $issuerId;
    }

    /** @return array{sourceUri: array{uri: string}, contentDescription: array{defaultValue: array{language: string, value: string}}} */
    private function image(string $uri, string $description): array
    {
        return [
            'sourceUri' => ['uri' => $uri],
            'contentDescription' => ['defaultValue' => ['language' => 'es', 'value' => $description]],
        ];
    }

    private function request(): PendingRequest
    {
        return Http::withToken($this->accessToken())->acceptJson()->timeout(30)->retry(2, 500, throw: false);
    }

    private function accessToken(): string
    {
        $credentials = $this->credentials();

        return Cache::remember('google-wallet.token.'.md5($credentials['client_email']), 3000, function () use ($credentials) {
            $now = time();
            $assertion = JWT::encode([
                'iss' => $credentials['client_email'],
                'scope' => self::SCOPE,
                'aud' => $credentials['token_uri'],
                'iat' => $now,
                'exp' => $now + 3600,
            ], $credentials['private_key'], 'RS256');

            $response = Http::asForm()->timeout(15)->post($credentials['token_uri'], [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $assertion,
            ]);
            $this->ensureSuccessful($response, 'autenticar la cuenta de servicio');

            return $response->json('access_token');
        });
    }

    /** @return array{client_email: string, private_key: string, token_uri: string} */
    private function credentials(): array
    {
        $path = config('services.google_wallet.credentials');

        if (! $path || ! is_readable($path)) {
            throw new WalletException('No se encuentra el JSON de la cuenta de servicio de Google Wallet (GOOGLE_WALLET_CREDENTIALS).');
        }

        $json = json_decode((string) file_get_contents($path), true);

        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            throw new WalletException('El JSON de la cuenta de servicio de Google Wallet no es válido.');
        }

        return [
            'client_email' => $json['client_email'],
            'private_key' => $json['private_key'],
            'token_uri' => $json['token_uri'] ?? 'https://oauth2.googleapis.com/token',
        ];
    }

    private function ensureSuccessful(Response $response, string $action): void
    {
        if ($response->successful()) {
            return;
        }

        $reason = match ($response->status()) {
            403 => 'sin permiso: agrega la cuenta de servicio como usuario del emisor en la consola de Google Pay & Wallet',
            default => 'HTTP '.$response->status().' '.($response->json('error.message') ?? $response->json('error_description') ?? ''),
        };

        throw new WalletException("No se pudo {$action} ({$reason}).");
    }
}
