<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Services;

use App\Models\Setting;
use Core\Exceptions\Http\UnprocessableEntityException;

final class NewsletterConfigurationStore
{
    private const DEFAULTS = [
        'pages' => ['home'],
        'confirmation_ttl_hours' => 24,
        'unsubscribe_ttl_hours' => 720,
        'ip_limit_per_hour' => 10,
        'email_limit_per_hour' => 3,
    ];

    /** @return array{pages:list<string>, confirmation_ttl_hours:int, unsubscribe_ttl_hours:int, ip_limit_per_hour:int, email_limit_per_hour:int} */
    public function values(): array
    {
        $pages = $this->pages();
        return [
            'pages' => $pages,
            'confirmation_ttl_hours' => $this->integer('newsletter.confirmation_ttl_hours', 24, 1, 168),
            'unsubscribe_ttl_hours' => $this->integer('newsletter.unsubscribe_ttl_hours', 720, 24, 8760),
            'ip_limit_per_hour' => $this->integer('newsletter.ip_limit_per_hour', 10, 1, 100),
            'email_limit_per_hour' => $this->integer('newsletter.email_limit_per_hour', 3, 1, 100),
        ];
    }

    /** @param array<string,mixed> $input */
    public function save(array $input): void
    {
        $allowedPages = ['home', 'articles', 'catalog'];
        $pages = $input['pages'] ?? [];
        if (!is_array($pages)) {
            throw new UnprocessableEntityException(['pages' => ['Sélection invalide.']]);
        }
        $pages = array_values(array_unique(array_filter($pages, static fn(mixed $page): bool =>
            is_string($page) && in_array($page, $allowedPages, true)
        )));

        foreach (['confirmation_ttl_hours', 'unsubscribe_ttl_hours', 'ip_limit_per_hour', 'email_limit_per_hour'] as $key) {
            if (!is_numeric($input[$key] ?? null)) {
                throw new UnprocessableEntityException([$key => ['Valeur invalide.']]);
            }
        }

        $confirmation = (int) $input['confirmation_ttl_hours'];
        $unsubscribe = (int) $input['unsubscribe_ttl_hours'];
        $ipLimit = (int) $input['ip_limit_per_hour'];
        $emailLimit = (int) $input['email_limit_per_hour'];
        if ($confirmation < 1 || $confirmation > 168 || $unsubscribe < 24 || $unsubscribe > 8760
            || $ipLimit < 1 || $ipLimit > 100 || $emailLimit < 1 || $emailLimit > 100) {
            throw new UnprocessableEntityException(['configuration' => ['Les limites dépassent les plages autorisées.']]);
        }

        $values = [
            'newsletter.pages' => [json_encode($pages, JSON_UNESCAPED_SLASHES), 'json'],
            'newsletter.confirmation_ttl_hours' => [(string) $confirmation, 'integer'],
            'newsletter.unsubscribe_ttl_hours' => [(string) $unsubscribe, 'integer'],
            'newsletter.ip_limit_per_hour' => [(string) $ipLimit, 'integer'],
            'newsletter.email_limit_per_hour' => [(string) $emailLimit, 'integer'],
        ];
        foreach ($values as $key => [$value, $type]) {
            $setting = Setting::query()->where('key', '=', $key)->first();
            if ($setting instanceof Setting) {
                $setting->update(['value' => $value, 'type' => $type]);
            } else {
                Setting::create(['key' => $key, 'value' => $value, 'type' => $type]);
            }
        }
    }

    /** @return list<string> */
    private function pages(): array
    {
        $setting = Setting::query()->where('key', '=', 'newsletter.pages')->first();
        if (!$setting instanceof Setting) {
            return self::DEFAULTS['pages'];
        }
        $decoded = json_decode((string) $setting->getAttribute('value'), true);
        if (!is_array($decoded)) {
            return self::DEFAULTS['pages'];
        }
        return array_values(array_filter($decoded, static fn(mixed $page): bool => is_string($page)));
    }

    private function integer(string $key, int $default, int $minimum, int $maximum): int
    {
        $setting = Setting::query()->where('key', '=', $key)->first();
        if (!$setting instanceof Setting) {
            return $default;
        }
        $value = filter_var($setting->getAttribute('value'), FILTER_VALIDATE_INT);
        if ($value === false || $value < $minimum || $value > $maximum) {
            throw new \RuntimeException('Configuration newsletter invalide.');
        }
        return $value;
    }
}
