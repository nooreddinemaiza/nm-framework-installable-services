<?php

declare(strict_types=1);

namespace NM\Services\Translation\Services;

use InvalidArgumentException;
use NM\Services\Translation\Contracts\TranslationSourceInterface;

final class TranslationSourceRegistry
{
    /** @var list<array{source: TranslationSourceInterface, priority: int, namespace: ?string}> */
    private array $sources = [];

    /** @var array<string, TranslationSourceInterface> */
    private array $namespaces = [];

    public function register(
        TranslationSourceInterface $source,
        int $priority = 0,
        ?string $namespace = null,
    ): void {
        if ($namespace !== null) {
            $this->validateNamespace($namespace);
            if (isset($this->namespaces[$namespace])) {
                throw new InvalidArgumentException("L’espace de noms de traduction [{$namespace}] est déjà enregistré.");
            }
            $this->namespaces[$namespace] = $source;
        }

        $this->sources[] = [
            'source' => $source,
            'priority' => $priority,
            'namespace' => $namespace,
        ];
        usort(
            $this->sources,
            static fn(array $left, array $right): int => $right['priority'] <=> $left['priority'],
        );
    }

    /**
     * @return list<TranslationSourceInterface>
     */
    public function sources(): array
    {
        return array_column($this->sources, 'source');
    }

    /**
     * @return list<TranslationSourceInterface>
     */
    public function publicSources(): array
    {
        return array_values(array_map(
            static fn(array $entry): TranslationSourceInterface => $entry['source'],
            array_filter($this->sources, static fn(array $entry): bool => $entry['namespace'] === null),
        ));
    }

    public function sourceForNamespace(string $namespace): ?TranslationSourceInterface
    {
        return $this->namespaces[$namespace] ?? null;
    }

    /**
     * @return array<string, string>
     */
    public function all(string $locale): array
    {
        $messages = [];
        foreach (array_reverse($this->sources) as $entry) {
            $sourceMessages = $entry['source']->all($locale);
            if ($entry['namespace'] !== null) {
                foreach ($sourceMessages as $key => $message) {
                    $messages[$entry['namespace'] . '::' . $key] = $message;
                }
                continue;
            }
            $messages = array_replace($messages, $sourceMessages);
        }

        return $messages;
    }

    private function validateNamespace(string $namespace): void
    {
        if (preg_match('/^[a-z][a-z0-9-]*$/', $namespace) !== 1) {
            throw new InvalidArgumentException('L’espace de noms de traduction est invalide.');
        }
    }
}
