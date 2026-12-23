<?php

declare(strict_types=1);

namespace Yang1145\Clogin;

use GuzzleHttp\Client as GuzzleClient;
use Throwable;

/**
 * Thin client for the Clogin aggregator (`connect.php`).
 *
 * Every request carries the appkey, so it must only ever be issued from the
 * server: the browser never sees the appkey.
 */
class CloginClient
{
    private string $endpoint;

    public function __construct(
        private string $baseUrl,
        private string $appId,
        private string $appKey
    ) {
        $this->endpoint = rtrim($this->baseUrl, '/').'/connect.php';
    }

    /**
     * Step 1 of the flow: ask the aggregator where to send the browser.
     *
     * @return array{url: string, qrcode?: string|null, type?: string}
     */
    public function loginAddress(string $type, string $redirectUri): array
    {
        $data = $this->request([
            'act' => 'login',
            'appid' => $this->appId,
            'appkey' => $this->appKey,
            'type' => $type,
            'redirect_uri' => $redirectUri,
        ]);

        $url = $data['url'] ?? null;

        if (! is_string($url) || preg_match('#^https?://#i', $url) !== 1) {
            throw new CloginException('invalid_response');
        }

        return [
            'url' => $url,
            'qrcode' => is_string($data['qrcode'] ?? null) ? $data['qrcode'] : null,
            'type' => is_string($data['type'] ?? null) ? $data['type'] : $type,
        ];
    }

    /**
     * Step 4 of the flow: exchange the authorization code for the profile.
     *
     * @return array<string, mixed>
     */
    public function callbackProfile(string $type, string $code): array
    {
        $data = $this->request([
            'act' => 'callback',
            'appid' => $this->appId,
            'appkey' => $this->appKey,
            'type' => $type,
            'code' => $code,
        ]);

        $identifier = $data['social_uid'] ?? null;

        if (! is_string($identifier) || $identifier === '') {
            throw new CloginException('missing_uid');
        }

        return $data;
    }

    /**
     * Re-read a profile later on, identified by its social_uid.
     *
     * @return array<string, mixed>
     */
    public function queryProfile(string $type, string $socialUid): array
    {
        return $this->request([
            'act' => 'query',
            'appid' => $this->appId,
            'appkey' => $this->appKey,
            'type' => $type,
            'social_uid' => $socialUid,
        ]);
    }

    /**
     * @param  array<string, string>  $params
     * @return array<string, mixed>
     */
    protected function request(array $params): array
    {
        $body = $this->fetch($this->endpoint.'?'.http_build_query($params));
        $decoded = json_decode($body, true);

        if (! is_array($decoded)) {
            throw new CloginException('invalid_response');
        }

        $code = $decoded['code'] ?? null;

        // The aggregator returns `0` (int) on success; some deployments send the string "0".
        if ($code !== 0 && $code !== '0') {
            $message = $decoded['msg'] ?? null;

            throw new CloginException(
                'upstream_error',
                is_string($message) && $message !== '' ? $message : null
            );
        }

        return $decoded;
    }

    protected function fetch(string $url): string
    {
        $userAgent = 'Flarum-Clogin-OAuth/1.0 (+https://flarum.org)';

        if (class_exists(GuzzleClient::class)) {
            try {
                $client = new GuzzleClient([
                    'timeout' => 15,
                    'connect_timeout' => 8,
                    'http_errors' => false,
                    'allow_redirects' => false,
                ]);

                $response = $client->request('GET', $url, [
                    'headers' => [
                        'User-Agent' => $userAgent,
                        'Accept' => 'application/json',
                    ],
                ]);

                return (string) $response->getBody();
            } catch (Throwable) {
                // Fall through to the transports below.
            }
        }

        if (function_exists('curl_init')) {
            $handle = curl_init($url);

            if ($handle !== false) {
                curl_setopt_array($handle, [
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => 8,
                    CURLOPT_TIMEOUT => 15,
                    CURLOPT_USERAGENT => $userAgent,
                    CURLOPT_HTTPHEADER => ['Accept: application/json'],
                    CURLOPT_SSL_VERIFYPEER => true,
                    CURLOPT_SSL_VERIFYHOST => 2,
                ]);

                $result = curl_exec($handle);
                $failed = $result === false;
                curl_close($handle);

                if (! $failed && is_string($result)) {
                    return $result;
                }
            }
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 15,
                'ignore_errors' => true,
                'header' => "Accept: application/json\r\nUser-Agent: {$userAgent}\r\n",
            ],
        ]);

        $result = @file_get_contents($url, false, $context);

        if (! is_string($result)) {
            throw new CloginException('network_error');
        }

        return $result;
    }
}
