<?php

declare(strict_types=1);

namespace Yang1145\Clogin\Controllers;

use Flarum\Http\RememberAccessToken;
use Flarum\Http\Rememberer;
use Flarum\Http\RequestUtil;
use Flarum\Http\SessionAuthenticator;
use Flarum\Http\UrlGenerator;
use Flarum\Locale\Translator;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\LoginProvider;
use Flarum\User\User;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yang1145\Clogin\CloginException;
use Yang1145\Clogin\Providers;
use Yang1145\Clogin\Support\UserRegistrar;

/**
 * `GET /clogin/callback/{state}?type=..&code=..`
 *
 * Validates the state we stored when the flow started, exchanges the code for
 * a profile and then logs the visitor in (or links the profile to the account
 * that is already signed in).
 */
class CallbackController extends AbstractCloginController
{
    public function __construct(
        SettingsRepositoryInterface $settings,
        UrlGenerator $url,
        Translator $translator,
        private SessionAuthenticator $auth,
        private Rememberer $rememberer,
        private UserRegistrar $registrar
    ) {
        parent::__construct($settings, $url, $translator);
    }

    protected function run(ServerRequestInterface $request): ResponseInterface
    {
        $session = $request->getAttribute('session');

        if (! is_object($session) || ! method_exists($session, 'pull')) {
            throw new CloginException('session_unavailable');
        }

        $query = $request->getQueryParams();
        $state = (string) Arr::get($query, 'state', '');
        $auth = $session->pull(self::SESSION_KEY);

        if (! is_array($auth) || ! isset($auth['state'], $auth['type'])) {
            throw new CloginException('state_missing');
        }

        if ($state === '' || ! hash_equals((string) $auth['state'], $state)) {
            throw new CloginException('state_mismatch');
        }

        if (time() - (int) ($auth['time'] ?? 0) > self::STATE_TTL) {
            throw new CloginException('state_expired');
        }

        $type = (string) $auth['type'];

        if (! Providers::isKnown($type) || ! Providers::isEnabled($this->settings, $type)) {
            throw new CloginException('provider_disabled');
        }

        $returnedType = Arr::get($query, 'type');

        if (is_string($returnedType) && $returnedType !== '' && $returnedType !== $type) {
            throw new CloginException('type_mismatch');
        }

        $code = Arr::get($query, 'code');

        if (! is_string($code) || $code === '') {
            throw new CloginException('missing_code');
        }

        $profile = $this->client()->callbackProfile($type, $code);
        $identifier = (string) $profile['social_uid'];
        $actor = RequestUtil::getActor($request);
        $redirect = $this->safeRedirect($auth['redirect'] ?? null);

        if (($auth['intent'] ?? 'login') === 'bind') {
            return $this->bind($actor, $type, $identifier, $redirect);
        }

        return $this->login($session, $type, $identifier, $profile, $redirect);
    }

    private function bind(
        User $actor,
        string $type,
        string $identifier,
        string $redirect
    ): ResponseInterface {
        if ($actor->isGuest()) {
            throw new CloginException('not_logged_in');
        }

        $existing = LoginProvider::query()
            ->where('provider', $type)
            ->where('identifier', $identifier)
            ->first();

        if ($existing !== null) {
            if ((int) $existing->user_id === (int) $actor->id) {
                return new RedirectResponse($this->appendQuery($redirect, 'clogin_link', 'already'), 302);
            }

            throw new CloginException('already_bound_other');
        }

        $this->registrar->link($actor, $type, $identifier);

        return new RedirectResponse(
            $this->appendQuery($redirect, 'clogin_link', $type),
            302
        );
    }

    private function login(
        object $session,
        string $type,
        string $identifier,
        array $profile,
        string $redirect
    ): ResponseInterface {
        $user = LoginProvider::logIn($type, $identifier);

        if ($user === null) {
            if (! $this->autoRegisterEnabled()) {
                throw new CloginException('signup_disabled');
            }

            // A "login" intent is only recorded for guests, so the new account
            // is attributed to nobody (the same as Flarum's own sign-up).
            $user = $this->registrar->register($type, $profile, null);
        } else {
            $this->syncAvatar($user, $profile);
        }

        $token = RememberAccessToken::generate($user->id);

        if (! $token->exists) {
            $token->save();
        }

        $this->auth->logIn($session, $token);

        $response = new RedirectResponse($redirect, 302);

        if ($this->rememberEnabled()) {
            $response = $this->rememberer->remember($response, $token);
        }

        return $response;
    }

    /**
     * Keep a profile picture in sync while the account has not uploaded one.
     *
     * @param  array<string, mixed>  $profile
     */
    private function syncAvatar(User $user, array $profile): void
    {
        $avatar = $profile['faceimg'] ?? null;

        if ($user->avatar_url || ! is_string($avatar) || preg_match('#^https?://#i', $avatar) !== 1) {
            return;
        }

        $user->avatar_url = $avatar;
        $user->save();
    }

    private function appendQuery(string $url, string $key, string $value): string
    {
        $separator = str_contains($url, '?') ? '&' : '?';

        return $url.$separator.http_build_query([$key => $value]);
    }
}
