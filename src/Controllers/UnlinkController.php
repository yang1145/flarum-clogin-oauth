<?php

declare(strict_types=1);

namespace Yang1145\Clogin\Controllers;

use Flarum\Http\RequestUtil;
use Flarum\User\LoginProvider;
use Illuminate\Support\Arr;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yang1145\Clogin\Providers;

/**
 * `POST /clogin/unlink`
 *
 * Removes one linked identity from the signed-in account. Refuses to remove the
 * last way into an account that has no password, so nobody locks themselves out.
 */
class UnlinkController extends AbstractCloginController
{
    protected function run(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();

        $body = $this->body($request);
        $type = (string) Arr::get($body, 'type', '');

        if (! Providers::isKnown($type)) {
            return new JsonResponse(['ok' => false, 'reason' => 'unknown_provider'], 422);
        }

        $exists = $this->linksOf($actor)->where('provider', $type)->exists();

        if (! $exists) {
            return new JsonResponse(['ok' => false, 'reason' => 'not_linked'], 404);
        }

        $hasPassword = $actor->password !== null && $actor->password !== '';

        if (! $hasPassword && $this->linksOf($actor)->count() <= 1) {
            return new JsonResponse(['ok' => false, 'reason' => 'last_login_method'], 409);
        }

        $this->linksOf($actor)->where('provider', $type)->delete();

        return new JsonResponse(['ok' => true, 'type' => $type]);
    }

    private function linksOf(\Flarum\User\User $actor): \Illuminate\Database\Eloquent\Builder
    {
        return LoginProvider::query()->where('user_id', $actor->id);
    }

    /**
     * Flarum's middleware may or may not have parsed a JSON body already.
     *
     * @return array<string, mixed>
     */
    private function body(ServerRequestInterface $request): array
    {
        $parsed = $request->getParsedBody();

        if (is_array($parsed)) {
            return $parsed;
        }

        if (is_string($parsed)) {
            $decoded = json_decode($parsed, true);

            if (is_array($decoded)) {
                return $decoded;
            }
        }

        $raw = (string) $request->getBody();
        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : [];
    }
}
