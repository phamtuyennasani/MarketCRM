<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Gateways;

use App\Support\Clock\Clock;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Firebase Cloud Messaging (FCM) HTTP v1 gateway using Google Service Account
 * RS256 OAuth2 JWT assertions (no third-party Firebase SDK dependency required).
 */
final class FcmHttpV1PushGateway implements PushGateway
{
    private const string SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';

    public function __construct(private Clock $clock) {}

    /** @param array{notification: array{title: string, body: string}, data: array<string, string>} $payload */
    public function send(PushAddress $address, array $payload, int $ttlSeconds): string
    {
        $credentials = $this->loadCredentials();
        $projectId = $credentials['project_id'];
        if ($address->project !== $projectId) {
            throw new PushFailure('CONFIGURATION_ERROR');
        }

        $accessToken = $this->accessToken($credentials);
        $ttl = max(0, $ttlSeconds);
        $expiresAt = $this->clock->now()->getTimestamp() + $ttl;
        $endpoint = str_replace('{project}', rawurlencode($projectId), $this->endpointTemplate());
        $channelId = $this->stringConfig('notifications.fcm.android_channel_id', 'marketcrm_alerts');

        $body = [
            'message' => [
                'token' => $address->fid,
                'notification' => [
                    'title' => $payload['notification']['title'],
                    'body' => $payload['notification']['body'],
                ],
                'data' => $payload['data'],
                'android' => [
                    'priority' => 'HIGH',
                    'ttl' => $ttl.'s',
                    'notification' => [
                        'channel_id' => $channelId,
                    ],
                ],
                'apns' => [
                    'headers' => [
                        'apns-priority' => '10',
                        'apns-expiration' => (string) $expiresAt,
                    ],
                    'payload' => [
                        'aps' => [
                            'sound' => 'default',
                        ],
                    ],
                ],
            ],
        ];

        try {
            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->asJson()
                ->timeout($this->timeoutSeconds())
                ->post($endpoint, $body);
        } catch (ConnectionException) {
            throw new PushFailure('TIMEOUT');
        }

        if ($response->successful()) {
            $name = $response->json('name');
            if (! is_string($name) || trim($name) === '') {
                throw new PushFailure('INVALID_PROVIDER_RESPONSE', $response->status());
            }

            return $name;
        }

        $this->handleErrorResponse($response, $credentials);
    }

    /**
     * Non-sensitive configuration health snapshot for Admin monitoring.
     *
     * @return array{push_enabled: bool, push_driver: string, project: string, environment: string, fcm_project_id: string, credentials_configured: bool, dispatch_after_commit: bool}
     */
    public function status(): array
    {
        $configured = false;
        try {
            $this->loadCredentials();
            $configured = true;
        } catch (PushFailure) {
            $configured = false;
        }

        return [
            'push_enabled' => (bool) config('notifications.push_enabled', false),
            'push_driver' => $this->stringConfig('notifications.push_driver', 'disabled'),
            'project' => $this->stringConfig('notifications.project', 'marketcrm-local'),
            'environment' => $this->stringConfig('notifications.environment', 'local'),
            'fcm_project_id' => $this->stringConfig('notifications.fcm.project_id', ''),
            'credentials_configured' => $configured,
            'dispatch_after_commit' => (bool) config('notifications.dispatch_after_commit', false),
        ];
    }

    /**
     * @return array{project_id: string, client_email: string, private_key: string, token_uri: string}
     */
    private function loadCredentials(): array
    {
        $raw = $this->readRawCredentials();
        if ($raw === null) {
            throw new PushFailure('CONFIGURATION_ERROR');
        }
        try {
            $decoded = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new PushFailure('CONFIGURATION_ERROR');
        }
        if (! is_array($decoded)) {
            throw new PushFailure('CONFIGURATION_ERROR');
        }
        $configuredProject = trim($this->stringConfig('notifications.fcm.project_id', ''));
        $jsonProject = is_string($decoded['project_id'] ?? null) ? trim($decoded['project_id']) : '';
        $projectId = $configuredProject !== '' ? $configuredProject : $jsonProject;
        $clientEmail = is_string($decoded['client_email'] ?? null) ? trim($decoded['client_email']) : '';
        $privateKey = is_string($decoded['private_key'] ?? null) ? $decoded['private_key'] : '';
        $tokenUri = is_string($decoded['token_uri'] ?? null) && trim($decoded['token_uri']) !== ''
            ? trim($decoded['token_uri'])
            : $this->stringConfig('notifications.fcm.token_uri', 'https://oauth2.googleapis.com/token');

        if ($projectId === '' || $clientEmail === '' || $privateKey === '' || ! str_contains($privateKey, 'PRIVATE KEY')) {
            throw new PushFailure('CONFIGURATION_ERROR');
        }

        return [
            'project_id' => $projectId,
            'client_email' => $clientEmail,
            'private_key' => $privateKey,
            'token_uri' => $tokenUri,
        ];
    }

    private function readRawCredentials(): ?string
    {
        $inline = trim($this->stringConfig('notifications.fcm.credentials_json', ''));
        if ($inline !== '') {
            if (str_starts_with($inline, '{')) {
                return $inline;
            }
            $b64 = base64_decode($inline, true);

            return is_string($b64) && str_starts_with(ltrim($b64), '{') ? $b64 : null;
        }

        $path = trim($this->stringConfig('notifications.fcm.credentials_path', ''));
        if ($path === '') {
            return null;
        }
        if (! is_file($path)) {
            $relative = base_path($path);
            if (! is_file($relative)) {
                return null;
            }
            $path = $relative;
        }
        $contents = @file_get_contents($path);

        return is_string($contents) && trim($contents) !== '' ? $contents : null;
    }

    /** @param array{project_id: string, client_email: string, private_key: string, token_uri: string} $credentials */
    private function accessToken(array $credentials): string
    {
        $cacheKey = $this->tokenCacheKey($credentials);
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $jwt = $this->buildSignedJwt($credentials);

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout($this->timeoutSeconds())
                ->post($credentials['token_uri'], [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);
        } catch (ConnectionException) {
            throw new PushFailure('TIMEOUT');
        }

        if (! $response->successful()) {
            $status = $response->status();
            if (in_array($status, [400, 401, 403], true)) {
                throw new PushFailure('CONFIGURATION_ERROR', $status);
            }
            throw new PushFailure('OAUTH_UNAVAILABLE', $status, $this->retryAfterSeconds($response));
        }

        $token = $response->json('access_token');
        $expiresIn = $response->json('expires_in');
        if (! is_string($token) || $token === '') {
            throw new PushFailure('CONFIGURATION_ERROR', $response->status());
        }

        $ttl = is_int($expiresIn) ? max(60, $expiresIn - 120) : 3000;
        Cache::put($cacheKey, $token, $ttl);

        return $token;
    }

    /** @param array{project_id: string, client_email: string, private_key: string, token_uri: string} $credentials */
    private function buildSignedJwt(array $credentials): string
    {
        $now = $this->clock->now()->getTimestamp();
        $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $this->base64UrlEncode(json_encode([
            'iss' => $credentials['client_email'],
            'sub' => $credentials['client_email'],
            'scope' => self::SCOPE,
            'aud' => $credentials['token_uri'],
            'iat' => $now,
            'exp' => $now + 3600,
        ], JSON_THROW_ON_ERROR));

        $signingInput = $header.'.'.$claims;
        $signature = '';
        $key = @openssl_pkey_get_private($credentials['private_key']);
        if ($key === false || ! openssl_sign($signingInput, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new PushFailure('CONFIGURATION_ERROR');
        }

        return $signingInput.'.'.$this->base64UrlEncode($signature);
    }

    /** @param array{project_id: string, client_email: string, private_key: string, token_uri: string} $credentials */
    private function handleErrorResponse(Response $response, array $credentials): never
    {
        $status = $response->status();
        $retryAfter = $this->retryAfterSeconds($response);
        $error = $response->json('error');
        $fcmCode = $this->extractFcmErrorCode(is_array($error) ? $error : []);
        $message = is_array($error) && is_string($error['message'] ?? null) ? $error['message'] : '';

        if (in_array($status, [401, 403], true) || in_array($fcmCode, ['THIRD_PARTY_AUTH_ERROR', 'SENDER_ID_MISMATCH'], true)) {
            Cache::forget($this->tokenCacheKey($credentials));
            throw new PushFailure($fcmCode !== '' ? $fcmCode : 'CONFIGURATION_ERROR', $status);
        }

        if ($fcmCode === 'UNREGISTERED') {
            throw new PushFailure('UNREGISTERED', $status, invalidAddress: true);
        }

        if ($status === 404) {
            // A missing project or endpoint does not prove the installation token is invalid.
            throw new PushFailure('CONFIGURATION_ERROR', $status);
        }

        if ($status === 400 || $fcmCode === 'INVALID_ARGUMENT') {
            $invalidAddress = $this->indicatesInvalidToken(is_array($error) ? $error : [], $message);
            throw new PushFailure('INVALID_ARGUMENT', $status, invalidAddress: $invalidAddress);
        }

        if ($status === 429 || $fcmCode === 'QUOTA_EXCEEDED') {
            throw new PushFailure('QUOTA_EXCEEDED', 429, $retryAfter);
        }

        throw new PushFailure($fcmCode !== '' ? $fcmCode : 'UNAVAILABLE', $status, $retryAfter);
    }

    /** @param array<string, mixed> $error */
    private function extractFcmErrorCode(array $error): string
    {
        $details = $error['details'] ?? null;
        if (is_array($details)) {
            foreach ($details as $detail) {
                if (is_array($detail) && is_string($detail['errorCode'] ?? null) && $detail['errorCode'] !== '') {
                    return strtoupper($detail['errorCode']);
                }
            }
        }
        $statusText = $error['status'] ?? null;

        return is_string($statusText) && $statusText !== '' ? strtoupper($statusText) : '';
    }

    /** @param array<string, mixed> $error */
    private function indicatesInvalidToken(array $error, string $message): bool
    {
        if (stripos($message, 'registration token') !== false || stripos($message, 'not a valid fcm') !== false) {
            return true;
        }
        $details = $error['details'] ?? null;
        if (! is_array($details)) {
            return false;
        }
        foreach ($details as $detail) {
            if (! is_array($detail) || ! is_array($detail['fieldViolations'] ?? null)) {
                continue;
            }
            foreach ($detail['fieldViolations'] as $violation) {
                if (is_array($violation) && ($violation['field'] ?? null) === 'message.token') {
                    return true;
                }
            }
        }

        return false;
    }

    private function retryAfterSeconds(Response $response): ?int
    {
        $header = $response->header('Retry-After');
        if ($header === '') {
            return null;
        }
        if (ctype_digit(trim($header))) {
            return max(0, (int) trim($header));
        }
        $parsed = DateTimeImmutable::createFromFormat(DATE_RFC7231, trim($header));
        if ($parsed !== false) {
            return max(0, $parsed->getTimestamp() - $this->clock->now()->getTimestamp());
        }

        return null;
    }

    /** @param array{project_id: string, client_email: string, private_key: string, token_uri: string} $credentials */
    private function tokenCacheKey(array $credentials): string
    {
        return 'notifications:fcm:oauth2:'.hash('sha256', $credentials['project_id'].'|'.$credentials['client_email'].'|'.$credentials['token_uri']);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private function endpointTemplate(): string
    {
        return $this->stringConfig('notifications.fcm.endpoint', 'https://fcm.googleapis.com/v1/projects/{project}/messages:send');
    }

    private function timeoutSeconds(): int
    {
        $value = config('notifications.fcm.timeout_seconds', 10);

        return is_numeric($value) ? max(1, min(60, (int) $value)) : 10;
    }

    private function stringConfig(string $key, string $default): string
    {
        $value = config($key, $default);

        return is_string($value) ? $value : $default;
    }
}
