<?php
declare(strict_types=1);
namespace App\Security;

use App\Infrastructure\StateStore;
use App\Trakt\TraktClient;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Security\Authenticator\OAuth2Authenticator;
use Symfony\Component\HttpFoundation\{Request, Response, RedirectResponse};
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\{AuthenticationException, CustomUserMessageAuthenticationException};
use Symfony\Component\Security\Http\Authenticator\Passport\{Passport, SelfValidatingPassport};
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

final class TraktAuthenticator extends OAuth2Authenticator implements AuthenticationEntryPointInterface
{
    public function __construct(private ClientRegistry $clients, private TraktClient $trakt, private AccountPolicy $policy, private StateStore $store, private TokenStore $tokens) {}
    public function supports(Request $request): ?bool { return $request->attributes->get('_route') === 'auth_trakt_check'; }

    public function authenticate(Request $request): Passport
    {
        $session = $request->getSession();
        $verifier = $session->remove('trakt.pkce');
        if (!is_string($verifier) || $verifier === '') {
            throw new CustomUserMessageAuthenticationException('Die Anmeldung ist abgelaufen. Bitte erneut versuchen.');
        }
        $client = $this->clients->getClient('trakt');
        $client->getOAuth2Provider()->setPkceCode($verifier);
        try {
            $token = $this->fetchAccessToken($client);
            $settings = $this->trakt->settings($token->getToken());
            $account = $this->policy->verify($settings, $this->store->get('account.uuid'));
            $this->store->set('account.uuid', $account->uuid);
            $this->tokens->save($token);
        } catch (AuthenticationException $e) { throw $e; }
        catch (\Throwable) { throw new CustomUserMessageAuthenticationException('Die Verbindung zu Trakt ist fehlgeschlagen. Bitte erneut versuchen.'); }
        finally { $session->remove('knpu.oauth2_client_state'); }
        return new SelfValidatingPassport(new UserBadge($account->uuid, static fn () => $account));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response { return new RedirectResponse('/'); }
    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        $request->getSession()->getFlashBag()->add('error', $exception instanceof CustomUserMessageAuthenticationException ? $exception->getMessageKey() : 'Die Anmeldung ist fehlgeschlagen. Bitte erneut versuchen.');
        return new RedirectResponse('/login');
    }
    public function start(Request $request, ?AuthenticationException $authException = null): Response { return new RedirectResponse('/login'); }
}
