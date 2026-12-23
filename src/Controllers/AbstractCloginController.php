<?php

declare(strict_types=1);

namespace Yang1145\Clogin\Controllers;

use Flarum\Http\UrlGenerator;
use Flarum\Locale\Translator;
use Flarum\Settings\SettingsRepositoryInterface;
use Laminas\Diactoros\Response\HtmlResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Yang1145\Clogin\CloginClient;
use Yang1145\Clogin\CloginException;
use Yang1145\Clogin\Providers;

/**
 * Shared plumbing: configuration lookup, error pages and the redirect allowlist.
 */
abstract class AbstractCloginController implements RequestHandlerInterface
{
    public const SESSION_KEY = 'clogin.auth';

    /** How long a started login may take before the state is considered stale. */
    public const STATE_TTL = 900;

    public function __construct(
        protected SettingsRepositoryInterface $settings,
        protected UrlGenerator $url,
        protected Translator $translator
    ) {
    }

    final public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            return $this->run($request);
        } catch (CloginException $exception) {
            return $this->errorPage($exception->errorKey, $exception->detail);
        }
    }

    abstract protected function run(ServerRequestInterface $request): ResponseInterface;

    protected function client(): CloginClient
    {
        $baseUrl = trim((string) $this->settings->get('clogin.base_url', ''));
        $appId = trim((string) $this->settings->get('clogin.appid', ''));
        $appKey = trim((string) $this->settings->get('clogin.appkey', ''));

        if ($baseUrl === '' || $appId === '' || $appKey === '') {
            throw new CloginException('not_configured');
        }

        if (preg_match('#^https?://#i', $baseUrl) !== 1) {
            throw new CloginException('not_configured');
        }

        return new CloginClient($baseUrl, $appId, $appKey);
    }

    protected function autoRegisterEnabled(): bool
    {
        return Providers::isOn($this->settings->get('clogin.auto_register', true));
    }

    protected function rememberEnabled(): bool
    {
        return Providers::isOn($this->settings->get('clogin.remember', true));
    }

    /**
     * Only same-origin relative paths are accepted, so `?redirect=` cannot be
     * turned into an open redirect.
     */
    protected function safeRedirect(mixed $value, string $fallback = '/'): string
    {
        if (! is_string($value) || $value === '') {
            return $fallback;
        }

        if (! str_starts_with($value, '/')) {
            return $fallback;
        }

        if (str_starts_with($value, '//') || str_contains($value, '\\')) {
            return $fallback;
        }

        return $value;
    }

    protected function errorPage(string $key, ?string $detail = null): ResponseInterface
    {
        $translationKey = Providers::LOCALE.'.forum.errors.'.$key;
        $message = (string) $this->translator->trans($translationKey);

        if ($message === $translationKey || $message === '') {
            $message = 'Clogin login failed ('.$key.').';
        }

        try {
            $backUrl = htmlspecialchars((string) $this->url->to('forum')->base(), ENT_QUOTES);
        } catch (\Throwable) {
            $backUrl = '/';
        }
        $backLabel = htmlspecialchars(
            (string) $this->translator->trans(Providers::LOCALE.'.forum.errors.back_button'),
            ENT_QUOTES
        );
        $safeMessage = htmlspecialchars($message, ENT_QUOTES);
        $safeDetail = $detail !== null && $detail !== ''
            ? '<p class="clogin-detail">'.htmlspecialchars($detail, ENT_QUOTES).'</p>'
            : '';

        $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{$safeMessage}</title>
<style>
body{margin:0;font:16px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;background:#f5f6f8;color:#222}
.clogin-wrap{max-width:420px;margin:12vh auto;padding:28px 24px;background:#fff;border-radius:8px;box-shadow:0 2px 12px rgba(0,0,0,.08);text-align:center}
.clogin-title{font-size:18px;font-weight:600;margin:0 0 12px}
.clogin-detail{color:#666;font-size:14px;margin:0 0 16px}
.clogin-back{display:inline-block;margin-top:8px;padding:8px 18px;border-radius:6px;background:#0f6fde;color:#fff;text-decoration:none}
</style>
</head>
<body>
<div class="clogin-wrap">
<p class="clogin-title">{$safeMessage}</p>
{$safeDetail}
<a class="clogin-back" href="{$backUrl}" rel="nofollow">{$backLabel}</a>
</div>
</body>
</html>
HTML;

        return new HtmlResponse($html, 200, [
            'Cache-Control' => 'no-store, max-age=0',
        ]);
    }
}
