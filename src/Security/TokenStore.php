<?php
declare(strict_types=1);
namespace App\Security;

use App\Infrastructure\StateStore;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use League\OAuth2\Client\Token\AccessTokenInterface;
use Symfony\Component\Lock\LockFactory;

final class TokenStore
{
    public function __construct(private StateStore $store, private ClientRegistry $clients, private LockFactory $lockFactory, private string $appSecret) {}

    public function save(AccessTokenInterface $token): void
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $json = json_encode(['access_token' => $token->getToken(), 'refresh_token' => $token->getRefreshToken(), 'expires' => $token->getExpires()], JSON_THROW_ON_ERROR);
        $this->store->set('oauth.tokens', base64_encode($nonce.sodium_crypto_secretbox($json, $nonce, hash('sha256', $this->appSecret, true))));
    }

    public function accessToken(): string
    {
        $lock = $this->lockFactory->createLock('trakt-token-refresh', 60);
        $lock->acquire(true);
        try {
            $encoded = $this->store->get('oauth.tokens');
            if (!is_string($encoded)) { throw new \App\Exception\UserFacingException('Bitte erneut mit Trakt anmelden.'); }
            $bytes = base64_decode($encoded, true);
            if ($bytes === false || strlen($bytes) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
                throw new \App\Exception\UserFacingException('Die gespeicherte Anmeldung ist ungültig. Bitte erneut anmelden.');
            }
            $plain = sodium_crypto_secretbox_open(substr($bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), hash('sha256', $this->appSecret, true));
            if ($plain === false) { throw new \App\Exception\UserFacingException('Die Anmeldung kann nicht entschlüsselt werden. Bitte erneut anmelden.'); }
            $token = json_decode($plain, true, 512, JSON_THROW_ON_ERROR);
            if (($token['expires'] ?? 0) > time() + 120) { return $token['access_token']; }
            try {
                $new = $this->clients->getClient('trakt')->refreshAccessToken($token['refresh_token']);
                $this->save($new);
                return $new->getToken();
            } catch (\Throwable) {
                // Never log upstream token responses or retry a single-use refresh token.
                $this->store->delete('oauth.tokens');
                throw new \App\Exception\UserFacingException('Die Trakt-Anmeldung ist abgelaufen. Bitte erneut anmelden.');
            }
        } finally { $lock->release(); }
    }
}
