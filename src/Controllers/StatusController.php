<?php

declare(strict_types=1);

namespace Yang1145\Clogin\Controllers;

use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Yang1145\Clogin\Providers;

/**
 * `GET /clogin/status`
 *
 * Tells the account settings page which methods are enabled and which ones the
 * signed-in user has already linked.
 */
class StatusController extends AbstractCloginController
{
    protected function run(ServerRequestInterface $request): ResponseInterface
    {
        $actor = RequestUtil::getActor($request);
        $actor->assertRegistered();

        if (! Providers::isConfigured($this->settings)) {
            return new JsonResponse(['providers' => [], 'hasPassword' => $actor->password !== null && $actor->password !== '']);
        }

        $linked = array_map('strval', $actor->loginProviders()->pluck('provider')->all());

        $providers = [];

        foreach (Providers::enabled($this->settings) as $type) {
            $providers[] = [
                'type' => $type,
                'label' => Providers::label($this->translator, $type),
                'linked' => in_array($type, $linked, true),
            ];
        }

        return new JsonResponse([
            'providers' => $providers,
            'hasPassword' => $actor->password !== null && $actor->password !== '',
        ]);
    }
}
