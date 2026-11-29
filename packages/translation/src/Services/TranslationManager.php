<?php

declare(strict_types=1);

namespace NM\Services\Translation\Services;

use Core\Translation\LocaleManager;
use Core\Translation\TranslatorInterface;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use NM\Services\Translation\Contracts\ContentTranslationSourceInterface;

final class TranslationManager
{
    /**
     * @param array<string, array{name?: string, native_name?: string, direction?: string, active?: bool}> $locales
     */
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly LocaleManager $locales,
        private readonly TranslationSourceRegistry $sources,
        private readonly string $default,
        private readonly array $localeDefinitions,
    ) {
    }

    /**
     * @param array<string, string|int|float> $variables
     */
    public function translate(string $key, array $variables = [], ?string $locale = null): string
    {
        return $this->translator->get($key, $variables, $locale);
    }

    /**
     * @param array<string, string|int|float> $variables
     */
    public function translatePlural(
        string $key,
        int|float $count,
        array $variables = [],
        ?string $locale = null,
    ): string {
        $locale ??= $this->currentLanguage();
        $variables['count'] = $variables['count'] ?? $count;
        $pluralKey = $key . '.' . $this->pluralCategory($count, $locale);

        if ($this->translator->has($pluralKey, $locale)) {
            return $this->translator->get($pluralKey, $variables, $locale);
        }

        $otherKey = $key . '.other';
        return $this->translator->has($otherKey, $locale)
            ? $this->translator->get($otherKey, $variables, $locale)
            : $this->translator->get($key, $variables, $locale);
    }

    public function hasTranslation(string $key, ?string $locale = null): bool
    {
        return $this->translator->has($key, $locale);
    }

    public function currentLanguage(): string
    {
        return $this->translator->getLocale();
    }

    /**
     * @return array<string, array{name?: string, native_name?: string, direction?: string, active?: bool}>
     */
    public function availableLanguages(): array
    {
        return array_filter(
            $this->localeDefinitions,
            static fn(array $definition): bool => ($definition['active'] ?? false) === true,
        );
    }

    public function defaultLanguage(): string
    {
        return $this->default;
    }

    public function setLanguage(string $locale): void
    {
        $this->locales->set($locale);
    }

    public function translateContent(
        string $entity,
        int|string $id,
        string $field,
        ?string $locale = null,
    ): ?string {
        $locale ??= $this->currentLanguage();
        $translation = $this->contentFromSources($entity, $id, $field, $locale);
        if ($translation !== null || $locale === $this->default) {
            return $translation;
        }

        return $this->contentFromSources($entity, $id, $field, $this->default);
    }

    private function contentFromSources(
        string $entity,
        int|string $id,
        string $field,
        string $locale,
    ): ?string {
        foreach ($this->sources->sources() as $source) {
            if ($source instanceof ContentTranslationSourceInterface
                && ($translation = $source->getContent($entity, $id, $field, $locale)) !== null) {
                return $translation;
            }
        }

        return null;
    }

    public function formatDate(DateTimeInterface|string $date, ?string $pattern = null, ?string $locale = null): string
    {
        $locale ??= $this->currentLanguage();
        $dateTime = is_string($date) ? new DateTimeImmutable($date) : $date;

        if (class_exists(\IntlDateFormatter::class)) {
            $timezone = $dateTime->getTimezone();
            $formatter = new \IntlDateFormatter(
                $locale,
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::NONE,
                $timezone instanceof \DateTimeZone ? $timezone->getName() : date_default_timezone_get(),
                null,
                $pattern,
            );
            $formatted = $formatter->format($dateTime);
            if ($formatted !== false) {
                return $formatted;
            }
        }

        return $dateTime->format($pattern ?? 'Y-m-d');
    }

    public function formatNumber(int|float $number, int $decimals = 0, ?string $locale = null): string
    {
        if ($decimals < 0 || $decimals > 10) {
            throw new InvalidArgumentException('Le nombre de décimales doit être compris entre 0 et 10.');
        }
        $locale ??= $this->currentLanguage();

        if (class_exists(\NumberFormatter::class)) {
            $formatter = new \NumberFormatter($locale, \NumberFormatter::DECIMAL);
            $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimals);
            $formatted = $formatter->format($number);
            if ($formatted !== false) {
                return $formatted;
            }
        }

        $decimalPoint = str_starts_with($locale, 'fr') ? ',' : '.';
        $thousandsSeparator = str_starts_with($locale, 'fr') ? "\u{202F}" : ',';
        return number_format($number, $decimals, $decimalPoint, $thousandsSeparator);
    }

    public function formatCurrency(
        int|float $amount,
        string $currency,
        ?string $locale = null,
        int $decimals = 2,
    ): string {
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException('Le code de devise doit contenir trois lettres majuscules.');
        }
        if ($decimals < 0 || $decimals > 10) {
            throw new InvalidArgumentException('Le nombre de décimales doit être compris entre 0 et 10.');
        }
        $locale ??= $this->currentLanguage();

        if (class_exists(\NumberFormatter::class)) {
            $formatter = new \NumberFormatter($locale, \NumberFormatter::CURRENCY);
            $formatter->setAttribute(\NumberFormatter::FRACTION_DIGITS, $decimals);
            $formatted = $formatter->formatCurrency($amount, $currency);
            if ($formatted !== false) {
                return $formatted;
            }
        }

        return $this->formatNumber($amount, $decimals, $locale) . ' ' . $currency;
    }

    private function pluralCategory(int|float $count, string $locale): string
    {
        $number = abs((int) $count);
        if ((float) abs($count) !== (float) $number) {
            return 'other';
        }
        if (str_starts_with($locale, 'ar')) {
            if ($number === 0) {
                return 'zero';
            }
            if ($number === 1) {
                return 'one';
            }
            if ($number === 2) {
                return 'two';
            }
            $modulo = $number % 100;
            if ($modulo >= 3 && $modulo <= 10) {
                return 'few';
            }
            if ($modulo >= 11 && $modulo <= 99) {
                return 'many';
            }

            return 'other';
        }

        if (str_starts_with($locale, 'fr')) {
            return $number <= 1 ? 'one' : 'other';
        }

        return $number === 1 ? 'one' : 'other';
    }
}
