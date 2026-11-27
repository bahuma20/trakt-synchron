<?php
declare(strict_types=1);
namespace App\Security;

use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

final class AccountPolicy
{
    public function __construct(private string $allowedUsername, private string $allowedUuid) {}

    public function verify(array $settings, ?string $pinnedUuid): Account
    {
        $name = $settings['user']['username'] ?? '';
        $uuid = $settings['user']['ids']['uuid'] ?? '';
        if ($name !== $this->allowedUsername || !is_string($uuid) || $uuid === ''
            || ($this->allowedUuid !== '' && !hash_equals($this->allowedUuid, $uuid))
            || ($pinnedUuid !== null && !hash_equals($pinnedUuid, $uuid))) {
            throw new CustomUserMessageAuthenticationException('Dieser Trakt-Account ist nicht freigegeben.');
        }
        return new Account($name, $uuid);
    }
}
