<?php

declare(strict_types=1);

namespace Yang1145\Clogin;

use Flarum\Settings\SettingsRepositoryInterface;

/**
 * The login methods Clogin knows about.
 *
 * Values match the `type` parameter of the Clogin connect endpoint.
 */
final class Providers
{
    /** Every login method the aggregator supports. */
    public const TYPES = [
        'qq',
        'wx',
        'alipay',
        'sina',
        'douyin',
        'bilibili',
        'google',
        'microsoft',
        'gitee',
        'github',
    ];

    /**
     * Methods enabled on a fresh install.
     *
     * Google and Microsoft are off by default because they are unreachable
     * from a large part of the audience this extension targets.
     */
    public const DEFAULTS_ON = [
        'qq',
        'wx',
        'alipay',
        'sina',
        'douyin',
        'bilibili',
        'gitee',
        'github',
    ];

    public const SETTING_PREFIX = 'clogin.provider.';

    public const LOCALE = 'yang1145-clogin-oauth';

    public static function isKnown(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    public static function isEnabled(SettingsRepositoryInterface $settings, string $type): bool
    {
        if (! self::isKnown($type)) {
            return false;
        }

        return self::isOn($settings->get(self::SETTING_PREFIX.$type));
    }

    /**
     * Nothing can work before an endpoint plus credentials exist.
     */
    public static function isConfigured(SettingsRepositoryInterface $settings): bool
    {
        $baseUrl = trim((string) $settings->get('clogin.base_url', ''));
        $appId = trim((string) $settings->get('clogin.appid', ''));
        $appKey = trim((string) $settings->get('clogin.appkey', ''));

        return $baseUrl !== ''
            && $appId !== ''
            && $appKey !== ''
            && preg_match('#^https?://#i', $baseUrl) === 1;
    }

    /**
     * @return list<string>
     */
    public static function enabled(SettingsRepositoryInterface $settings): array
    {
        return array_values(array_filter(
            self::TYPES,
            fn (string $type): bool => self::isEnabled($settings, $type)
        ));
    }

    /**
     * The provider list handed to the forum frontend.
     *
     * @return list<array{type: string, label: string}>
     */
    public static function publicList(SettingsRepositoryInterface $settings): array
    {
        // Nothing is shown in the forum before the admin filled in the endpoint
        // and credentials; the buttons would only lead to an error page.
        if (! self::isConfigured($settings)) {
            return [];
        }

        $list = [];
        $translator = resolve(\Flarum\Locale\Translator::class);

        foreach (self::enabled($settings) as $type) {
            $list[] = [
                'type' => $type,
                'label' => self::label($translator, $type),
            ];
        }

        return $list;
    }

    /**
     * Translated name of a login method, falling back to the raw type when no
     * translation exists for the active locale.
     */
    public static function label(\Flarum\Locale\Translator $translator, string $type): string
    {
        $key = self::labelKey($type);
        $label = (string) $translator->trans($key);

        if ($label === $key || $label === '') {
            return ucfirst($type);
        }

        return $label;
    }

    public static function labelKey(string $type): string
    {
        return self::LOCALE.'.forum.providers.'.$type;
    }

    /**
     * Flarum stores settings as strings, so accept the usual truthy spellings
     * as well as real booleans.
     */
    public static function isOn(mixed $value): bool
    {
        if ($value === true) {
            return true;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (! is_string($value)) {
            return false;
        }

        return in_array(strtolower($value), ['1', 'true', 'on', 'yes'], true);
    }
}
