<?php

declare(strict_types=1);

namespace Yang1145\Clogin\Support;

use Carbon\Carbon;
use Flarum\Settings\SettingsRepositoryInterface;
use Flarum\User\Event\Registered;
use Flarum\User\Event\RegisteringFromProvider;
use Flarum\User\LoginProvider;
use Flarum\User\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

/**
 * Creates a local account the first time somebody logs in with Clogin.
 *
 * Clogin does not return an email address, and Flarum requires a unique one,
 * so a deterministic placeholder address is generated. The nickname is kept as
 * the display name while the username is sanitised to what Flarum accepts.
 */
class UserRegistrar
{
    public function __construct(
        private SettingsRepositoryInterface $settings
    ) {
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    public function register(string $provider, array $profile, ?User $actor = null): User
    {
        $identifier = (string) ($profile['social_uid'] ?? '');
        $nickname = is_string($profile['nickname'] ?? null) ? trim($profile['nickname']) : '';

        $user = new User();
        $user->username = $this->uniqueUsername($nickname, $provider, $identifier);
        $user->email = $this->uniqueEmail($provider, $identifier);
        $user->display_name = $nickname !== '' ? mb_substr($nickname, 0, 255) : null;
        $user->password = null;
        $user->is_email_confirmed = true;
        $user->joined_at = Carbon::now();

        $avatar = $profile['faceimg'] ?? null;

        if (is_string($avatar) && preg_match('#^https?://#i', $avatar) === 1) {
            $user->avatar_url = $avatar;
        }

        // Give extensions (badges, groups, welcome mails, ...) a chance to fill
        // in the account before it is written.
        event(new RegisteringFromProvider($user, $provider, $this->eventPayload($profile)));

        $this->save($user);

        $link = new LoginProvider();
        $link->user_id = $user->id;
        $link->provider = $provider;
        $link->identifier = $identifier;
        $link->last_login_at = Carbon::now();
        $link->save();

        event(new Registered($user, $actor));

        return $user;
    }

    /**
     * Link an existing account to a provider identity.
     */
    public function link(User $user, string $provider, string $identifier): LoginProvider
    {
        $link = new LoginProvider();
        $link->user_id = $user->id;
        $link->provider = $provider;
        $link->identifier = $identifier;
        $link->last_login_at = Carbon::now();
        $link->save();

        return $link;
    }

    private function save(User $user): void
    {
        try {
            $user->save();
        } catch (QueryException $exception) {
            // Some installations made `users.password` NOT NULL. The password of
            // an SSO-only account is never used, so fall back to an unguessable
            // random one instead of failing the login.
            $mentionsPassword = str_contains(strtolower($exception->getMessage()), 'password');

            if (! $mentionsPassword) {
                throw $exception;
            }

            $user->password = Str::random(64);
            $user->save();
        }
    }

    private function uniqueUsername(string $nickname, string $provider, string $identifier): string
    {
        $base = preg_replace('/[^\p{L}\p{N}_\-]+/u', '', $nickname) ?? '';
        $base = trim($base, '-_');

        if ($base === '') {
            $base = $provider;
        }

        if (mb_strlen($base) < 2) {
            $base .= '_'.substr(sha1($provider.'|'.$identifier), 0, 4);
        }

        $base = mb_substr($base, 0, 24);

        $candidate = $base;
        $attempt = 0;

        while (User::query()->where('username', $candidate)->exists()) {
            $attempt++;

            if ($attempt > 50) {
                $candidate = mb_substr($base, 0, 18).'_'.substr(bin2hex(random_bytes(4)), 0, 8);
                break;
            }

            $candidate = mb_substr($base, 0, 21).'-'.$attempt;
        }

        return $candidate;
    }

    private function uniqueEmail(string $provider, string $identifier): string
    {
        $domain = $this->emailDomain();
        $hash = substr(hash('sha256', $provider.'|'.$identifier), 0, 16);
        $localPart = 'clogin-'.$provider.'-'.$hash;
        $candidate = $localPart.'@'.$domain;
        $attempt = 0;

        while (User::query()->where('email', $candidate)->exists()) {
            $attempt++;
            $candidate = $localPart.'-'.$attempt.'@'.$domain;

            if ($attempt > 50) {
                $candidate = 'clogin-'.bin2hex(random_bytes(8)).'@'.$domain;
                break;
            }
        }

        return $candidate;
    }

    private function emailDomain(): string
    {
        $domain = strtolower((string) $this->settings->get('clogin.email_domain', 'clogin.local'));
        $domain = preg_replace('/[^a-z0-9.\-]/', '', $domain) ?? '';
        $domain = trim($domain, '.-');

        return $domain === '' ? 'clogin.local' : $domain;
    }

    /**
     * Do not hand the access token to event listeners.
     *
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    private function eventPayload(array $profile): array
    {
        unset($profile['access_token']);

        return array_intersect_key($profile, array_flip([
            'type', 'social_uid', 'nickname', 'faceimg', 'gender', 'location', 'ip',
        ]));
    }
}
