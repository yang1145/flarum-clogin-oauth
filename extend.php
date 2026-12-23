<?php

declare(strict_types=1);

use Flarum\Extend;
use Flarum\Settings\SettingsRepositoryInterface;
use Yang1145\Clogin\Controllers\CallbackController;
use Yang1145\Clogin\Controllers\LoginController;
use Yang1145\Clogin\Controllers\StatusController;
use Yang1145\Clogin\Controllers\UnlinkController;
use Yang1145\Clogin\Providers;

$settings = (new Extend\Settings())
    ->default('clogin.base_url', 'https://auth.qimingidc.cn')
    ->default('clogin.appid', '')
    ->default('clogin.appkey', '')
    ->default('clogin.auto_register', true)
    ->default('clogin.remember', true)
    ->default('clogin.email_domain', 'clogin.local')
    ->serializeToForum('cloginProviders', 'clogin.base_url', function () {
        return Providers::publicList(resolve(SettingsRepositoryInterface::class));
    });

foreach (Providers::TYPES as $type) {
    $settings->default('clogin.provider.'.$type, in_array($type, Providers::DEFAULTS_ON, true));
}

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->css(__DIR__.'/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\Routes('forum'))
        ->get('/clogin/login/{type}', 'clogin.login', LoginController::class)
        ->get('/clogin/callback/{state}', 'clogin.callback', CallbackController::class)
        ->get('/clogin/status', 'clogin.status', StatusController::class)
        ->post('/clogin/unlink', 'clogin.unlink', UnlinkController::class),

    $settings,
];
