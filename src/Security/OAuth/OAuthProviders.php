<?php

namespace App\Security\OAuth;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Google is used as an OpenID Connect provider; Facebook through OAuth 2 and
 * the Graph API. Google's ID token is read from the token endpoint response,
 * received directly from Google over TLS, which OpenID Connect Core (3.1.3.7)
 * accepts in place of checking its signature. Its issuer, audience, expiry
 * and nonce are still checked.
 */
final class OAuthProviders
{
    public const ALL = ['google' => 'Google', 'facebook' => 'Facebook'];

    /** @param array<string, array<string, string>> $config */
    public function __construct(
        private HttpClientInterface $http,
        private UrlGeneratorInterface $urls,
        private array $config,
    ) {
    }

    /** @return array<string, string> provider key => label, only those configured */
    public function enabled(): array
    {
        return array_filter(self::ALL, fn (string $label, string $key): bool => $this->isEnabled($key), ARRAY_FILTER_USE_BOTH);
    }

    public function isEnabled(string $provider): bool
    {
        $c = $this->config[$provider] ?? [];
        foreach (['client_id', 'client_secret'] as $key) {
            if (trim((string) ($c[$key] ?? '')) === '') {
                return false;
            }
        }

        return isset(self::ALL[$provider]);
    }

    public function redirectUri(string $provider): string
    {
        return $this->urls->generate('oauth_check', ['provider' => $provider], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    public function authorizationUrl(string $provider, string $state, string $nonce, string $verifier): string
    {
        $c = $this->config[$provider];
        $base = ['client_id' => $c['client_id'], 'redirect_uri' => $this->redirectUri($provider), 'response_type' => 'code', 'state' => $state];
        $pkce = ['code_challenge' => OAuthStateStore::b64(hash('sha256', $verifier, true)), 'code_challenge_method' => 'S256'];

        [$endpoint, $params] = match ($provider) {
            'google' => ['https://accounts.google.com/o/oauth2/v2/auth',
                $base + $pkce + ['scope' => 'openid email profile', 'nonce' => $nonce, 'prompt' => 'select_account']],
            'facebook' => ['https://www.facebook.com/dialog/oauth',
                $base + ['scope' => 'email,public_profile']],
        };

        return $endpoint.'?'.http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    /** Exchanges the authorization code and returns who signed in. */
    public function fetchProfile(string $provider, string $code, string $verifier, string $nonce): OAuthProfile
    {
        if ($code === '') {
            throw new OAuthException(sprintf('No authorization code from %s.', $provider));
        }
        $c = $this->config[$provider];
        $redirect = $this->redirectUri($provider);

        try {
            return match ($provider) {
                'google' => $this->google($c, $code, $redirect, $verifier, $nonce),
                'facebook' => $this->facebook($c, $code, $redirect),
            };
        } catch (HttpException $e) {
            // Network errors quote the URL: drop its query, which may carry a token.
            $reason = preg_replace('/\?[^\s"\']*/', '?…', $e->getMessage()) ?? 'request failed';
            throw new OAuthException(sprintf('%s request failed: %s', $provider, $reason), 0, $e);
        }
    }

    /** @param array<string, string> $c */
    private function google(array $c, string $code, string $redirect, string $verifier, string $nonce): OAuthProfile
    {
        $token = $this->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirect,
            'client_id' => $c['client_id'], 'client_secret' => $c['client_secret'], 'code_verifier' => $verifier,
        ]);
        $claims = $this->idToken($token, $c['client_id'], $nonce,
            static fn (string $iss): bool => in_array($iss, ['https://accounts.google.com', 'accounts.google.com'], true));

        // Google only vouches for who owns a Gmail address or one of a Workspace domain (hd);
        // other addresses on a Google account were verified once and may have changed hands since.
        $email = is_string($claims['email'] ?? null) ? strtolower($claims['email']) : '';
        $authoritative = str_ends_with($email, '@gmail.com') || str_ends_with($email, '@googlemail.com')
            || (is_string($claims['hd'] ?? null) && $claims['hd'] !== '');

        return OAuthProfile::create('google', (string) ($claims['sub'] ?? ''), $claims['email'] ?? null,
            ($claims['email_verified'] ?? false) === true, $claims['name'] ?? null, $claims['picture'] ?? null, $authoritative);
    }

    /** @param array<string, string> $c */
    private function facebook(array $c, string $code, string $redirect): OAuthProfile
    {
        // POST, so the app secret is not part of a URL that could end up in a log.
        $token = $this->post('https://graph.facebook.com/oauth/access_token', [
            'client_id' => $c['client_id'], 'client_secret' => $c['client_secret'], 'redirect_uri' => $redirect, 'code' => $code,
        ]);
        $accessToken = (string) ($token['access_token'] ?? '');
        if ($accessToken === '') {
            throw new OAuthException('Facebook returned no access token.');
        }
        $me = $this->get('https://graph.facebook.com/me', [
            'fields' => 'id,name,email,picture.width(256).height(256)',
            'appsecret_proof' => hash_hmac('sha256', $accessToken, $c['client_secret']),
        ], ['Authorization' => 'Bearer '.$accessToken]);

        // Facebook returns an email its owner confirmed at some point, but does not promise it is
        // still theirs: good for a new account, not for joining an existing one.
        return OAuthProfile::create('facebook', (string) ($me['id'] ?? ''), $me['email'] ?? null, true,
            $me['name'] ?? null, $me['picture']['data']['url'] ?? null, false);
    }

    /**
     * @param array<string, mixed>     $token
     * @param callable(string): bool $issuerOk
     *
     * @return array<string, mixed>
     */
    private function idToken(array $token, string $clientId, string $nonce, callable $issuerOk): array
    {
        $parts = explode('.', (string) ($token['id_token'] ?? ''));
        $claims = count($parts) === 3 ? json_decode(OAuthStateStore::unb64($parts[1]), true) : null;
        if (!is_array($claims)) {
            throw new OAuthException('Missing or malformed ID token.');
        }

        $aud = $claims['aud'] ?? null;
        $now = time();
        $problems = array_filter([
            'issuer' => !is_string($claims['iss'] ?? null) || !$issuerOk($claims['iss']),
            'audience' => !(is_array($aud) ? in_array($clientId, $aud, true) : $aud === $clientId),
            // With several audiences, the token must have been issued to us (OIDC Core 3.1.3.7).
            'authorized-party' => (is_array($aud) && count($aud) > 1 || isset($claims['azp'])) && ($claims['azp'] ?? null) !== $clientId,
            'expiry' => !is_numeric($claims['exp'] ?? null) || $claims['exp'] < $now - 60,
            'issued-at' => is_numeric($claims['iat'] ?? null) && $claims['iat'] > $now + 300,
            'nonce' => !hash_equals($nonce, (string) ($claims['nonce'] ?? '')),
        ]);
        if ($problems !== []) {
            throw new OAuthException('ID token rejected: '.implode(', ', array_keys($problems)));
        }

        return $claims;
    }

    /**
     * @param array<string, string> $body
     *
     * @return array<string, mixed>
     */
    private function post(string $url, array $body): array
    {
        return $this->decode($this->http->request('POST', $url, [
            'body' => $body, 'timeout' => 10, 'headers' => ['Accept' => 'application/json'],
        ]), $url);
    }

    /**
     * @param array<string, string> $query
     * @param array<string, string> $headers
     *
     * @return array<string, mixed>
     */
    private function get(string $url, array $query, array $headers = []): array
    {
        return $this->decode($this->http->request('GET', $url, [
            'query' => $query, 'timeout' => 10, 'headers' => ['Accept' => 'application/json'] + $headers,
        ]), $url);
    }

    /** @return array<string, mixed> */
    private function decode(\Symfony\Contracts\HttpClient\ResponseInterface $response, string $url): array
    {
        $status = $response->getStatusCode();
        $data = json_decode($response->getContent(false), true);
        if ($status !== 200 || !is_array($data)) {
            $detail = is_array($data) ? json_encode($data['error'] ?? $data) : 'non-JSON response';
            throw new OAuthException(sprintf('%s answered HTTP %d: %s', parse_url($url, PHP_URL_HOST), $status, $detail));
        }

        return $data;
    }
}
