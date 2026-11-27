<?php
declare(strict_types=1);
namespace App\Security;

use App\Infrastructure\StateStore;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class AccountProvider implements UserProviderInterface
{
    public function __construct(private StateStore $store, private string $allowedUsername, private string $allowedUuid) {}
    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $pinned = $this->store->get('account.uuid');
        if ($identifier !== $pinned || ($this->allowedUuid !== '' && $identifier !== $this->allowedUuid)) {
            throw new UserNotFoundException();
        }
        return new Account($this->allowedUsername, $identifier);
    }
    public function refreshUser(UserInterface $user): UserInterface { return $this->loadUserByIdentifier($user->getUserIdentifier()); }
    public function supportsClass(string $class): bool { return $class === Account::class; }
}
