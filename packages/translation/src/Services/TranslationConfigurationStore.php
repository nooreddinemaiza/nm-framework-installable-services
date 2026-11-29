<?php

declare(strict_types=1);

namespace NM\Services\Translation\Services;

use App\Models\Setting;
use InvalidArgumentException;
use JsonException;
use RuntimeException;

final class TranslationConfigurationStore
{
    private ?array $cachedValues = null;

    /**
     * @param array{
     *   default_locale: string,
     *   fallback_locale: string,
     *   locales: array<string, array{name?: string, native_name?: string, direction?: string, active?: bool}>
     * } $defaults
     */
    public function __construct(private readonly array $defaults)
    {
    }

    /**
     * @return array{default_locale: string, fallback_locale: string, locales: array<string, array<string, mixed>>}
     */
    public function values(): array
    {
        if ($this->cachedValues !== null) {
            return $this->cachedValues;
        }

        $setting = Setting::query()->where('key', '=', 'translation.configuration')->first();
        if (!$setting instanceof Setting) {
            return $this->cachedValues = $this->defaults;
        }

        try {
            $stored = json_decode(
                (string) $setting->getAttribute('value'),
                true,
                16,
                JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new RuntimeException('La configuration enregistrée du service de traduction est invalide.', 0, $exception);
        }

        if (!is_array($stored)) {
            throw new RuntimeException('La configuration enregistrée du service de traduction doit être un objet.');
        }

        $configuration = $this->defaults;
        $configuration['default_locale'] = $stored['default_locale'] ?? $configuration['default_locale'];
        $configuration['fallback_locale'] = $stored['fallback_locale'] ?? $configuration['fallback_locale'];
        $this->assertLocaleConfiguration($configuration);

        return $this->cachedValues = $configuration;
    }

    /**
     * @return array{default_locale: string, fallback_locale: string, locales: array<string, array<string, mixed>>}
     */
    public function save(string $defaultLocale, string $fallbackLocale): array
    {
        $configuration = $this->defaults;
        if (!isset($configuration['locales'][$defaultLocale])
            || !isset($configuration['locales'][$fallbackLocale])
            || ($configuration['locales'][$defaultLocale]['active'] ?? false) !== true
            || ($configuration['locales'][$fallbackLocale]['active'] ?? false) !== true) {
            throw new InvalidArgumentException('La langue par défaut et la langue de repli doivent être actives.');
        }

        $persisted = [
            'default_locale' => $defaultLocale,
            'fallback_locale' => $fallbackLocale,
        ];
        $json = json_encode($persisted, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $setting = Setting::query()->where('key', '=', 'translation.configuration')->first();

        if ($setting instanceof Setting) {
            $setting->update(['value' => $json, 'type' => 'json']);
        } else {
            Setting::create([
                'key' => 'translation.configuration',
                'value' => $json,
                'type' => 'json',
            ]);
        }

        $this->cachedValues = array_replace($configuration, $persisted);

        return $this->cachedValues;
    }

    /**
     * @param array<string, mixed> $configuration
     */
    private function assertLocaleConfiguration(array $configuration): void
    {
        $defaultLocale = $configuration['default_locale'] ?? null;
        $fallbackLocale = $configuration['fallback_locale'] ?? null;
        $locales = $configuration['locales'] ?? null;

        if (!is_string($defaultLocale)
            || !is_string($fallbackLocale)
            || !is_array($locales)
            || !isset($locales[$defaultLocale], $locales[$fallbackLocale])
            || ($locales[$defaultLocale]['active'] ?? false) !== true
            || ($locales[$fallbackLocale]['active'] ?? false) !== true) {
            throw new RuntimeException('Les langues par défaut et de repli enregistrées ne sont pas valides.');
        }
    }
}
