<?php
declare(strict_types=1);
namespace App\Security;

use Symfony\Component\Security\Core\User\UserInterface;

final class Account implements UserInterface
{
    public function __construct(public readonly string $username, public readonly string $uuid) {}
    public function getUserIdentifier(): string { return $this->uuid; }
    public function getRoles(): array { return ['ROLE_USER']; }
    public function eraseCredentials(): void {}
}
