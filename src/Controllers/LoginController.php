<?php

declare(strict_types=1);

namespace Yang1145\Clogin\Controllers;

use Flarum\Http\RequestUtil;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\RedirectResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yang1145\Clogin\CloginException;
use Yang1145\Clogin\Providers;

/**
 * `GET /clogin/login/{type}`
 *
 * Starts the flow. The aggregator call happens server-side so that the appkey
 * never reaches the browser; the visitor is then redirected to the provider.
 */
class LoginController extends AbstractCloginController
{
    protected function run(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $type = (string) Arr::get($query, 'type', '');

        if (! Providers::isKnown($type)) {
            throw new CloginException('unknown_provider');
        }

        if (! Providers::isEnabled($this->settings, $type)) {
            throw new CloginException('provider_disabled');
        }

        $session = $request->getAttribute('session');

        if (! is_object($session) || ! method_exists($session, 'put')) {
            throw new CloginException('session_unavailable');
        }

        $actor = RequestUtil::getActor($request);
        $state = bin2hex(random_bytes(32));
        $redirect = $this->safeRedirect(Arr::get($query, 'redirect'));

        $session->put(self::SESSION_KEY, [
            'state' => $state,
            'type' => $type,
            'intent' => $actor->isGuest() ? 'login' : 'bind',
            'redirect' => $redirect,
            'time' => time(),
        ]);

        $redirectUri = $this->url->to('forum')->route('clogin.callback', ['state' => $state]);
        $address = $this->client()->loginAddress($type, $redirectUri);

        return new RedirectResponse($address['url'], 302);
    }
}
