<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Quotes;

use Core\Database\Connection;
use InvalidArgumentException;
use NM\Services\Quotes\Models\QuoteRecord;
use NM\Services\Quotes\Models\QuoteRequestLine;
use NM\Services\Quotes\Models\QuoteResponse;
use NM\Services\Quotes\Models\QuoteResponseLine;

final class QuoteResponseService
{
    public function __construct(
        private readonly Connection $connection,
        private readonly QuoteRepository $repository,
        private readonly QuoteConfigurationStore $configuration,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $lines
     * @param array<string, mixed> $data
     */
    public function saveDraft(
        QuoteRecord $quote,
        array $lines,
        array $data,
        ?int $responseId,
        ?int $userId,
    ): QuoteResponse {
        $quoteId = (int) $quote->getAttribute('id');
        if ($quoteId < 1) {
            throw new InvalidArgumentException('Le devis demandé est invalide.');
        }
        $existing = $responseId === null ? null : QuoteResponse::find($responseId);
        if ($responseId !== null && ($existing === null || (int) $existing->getAttribute('quote_id') !== $quoteId)) {
            throw new InvalidArgumentException('La version demandée ne correspond pas à ce devis.');
        }
        if ($existing !== null && (string) $existing->getAttribute('status') !== 'draft') {
            throw new InvalidArgumentException('Une version envoyée est immuable; créez une nouvelle version.');
        }

        $requestLines = $this->repository->items($quoteId);
        $requestLinesById = [];
        foreach ($requestLines as $line) {
            $requestLinesById[(int) $line->getAttribute('id')] = $line;
        }
        if ($lines === []) {
            throw new InvalidArgumentException('La réponse doit contenir au moins une ligne.');
        }

        $normalizedLines = [];
        $usedIds = [];
        foreach ($lines as $line) {
            if (!is_array($line)) {
                throw new InvalidArgumentException('Une ligne de réponse est invalide.');
            }
            $lineId = filter_var($line['request_line_id'] ?? null, FILTER_VALIDATE_INT);
            if ($lineId === false || !isset($requestLinesById[$lineId]) || isset($usedIds[$lineId])) {
                throw new InvalidArgumentException('Chaque ligne de réponse doit référencer une ligne unique du devis.');
            }
            $usedIds[$lineId] = true;
            $requestLine = $requestLinesById[$lineId];
            $quantity = $this->number($line['quantity'] ?? $requestLine->getAttribute('quantity'), 'quantité', 0.000001);
            $unitPrice = $this->number($line['unit_price'] ?? 0, 'prix unitaire', 0);
            $discountType = (string) ($line['discount_type'] ?? 'none');
            if (!in_array($discountType, ['none', 'fixed', 'percent'], true)) {
                throw new InvalidArgumentException('Le type de remise de la réponse est invalide.');
            }
            $discountValue = $this->number($line['discount_value'] ?? 0, 'remise', 0);
            if ($discountType === 'percent' && $discountValue > 100) {
                throw new InvalidArgumentException('La remise en pourcentage ne peut pas dépasser 100 %.');
            }
            $taxRate = $this->number($line['tax_rate'] ?? 0, 'taux de taxe', 0);
            if ($taxRate > 100) {
                throw new InvalidArgumentException('Le taux de taxe ne peut pas dépasser 100 %.');
            }

            $subtotal = round($quantity * $unitPrice, 2, PHP_ROUND_HALF_UP);
            $discount = $discountType === 'percent'
                ? round($subtotal * $discountValue / 100, 2, PHP_ROUND_HALF_UP)
                : ($discountType === 'fixed' ? min($subtotal, $discountValue) : 0.0);
            $tax = round(($subtotal - $discount) * $taxRate / 100, 2, PHP_ROUND_HALF_UP);
            $description = trim((string) ($line['description'] ?? $requestLine->getAttribute('description') ?? ''));
            if (strlen($description) > 5000) {
                throw new InvalidArgumentException('La description d’une ligne dépasse 5 000 caractères.');
            }
            $normalizedLines[] = [
                'request_line_id' => $lineId,
                'item_name' => (string) $requestLine->getAttribute('item_name'),
                'item_reference' => $requestLine->getAttribute('item_reference'),
                'description' => $description !== '' ? $description : null,
                'quantity' => number_format($quantity, 6, '.', ''),
                'unit_price' => number_format($unitPrice, 2, '.', ''),
                'discount_type' => $discountType,
                'discount_value' => number_format($discountValue, 6, '.', ''),
                'tax_rate' => number_format($taxRate, 4, '.', ''),
                'tax_amount' => number_format($tax, 2, '.', ''),
                'line_subtotal' => number_format($subtotal, 2, '.', ''),
                'line_total' => number_format($subtotal - $discount + $tax, 2, '.', ''),
            ];
        }

        $subtotal = array_sum(array_map(static fn(array $line): float => (float) $line['line_subtotal'], $normalizedLines));
        $discount = 0.0;
        $tax = 0.0;
        foreach ($normalizedLines as $line) {
            $tax += (float) $line['tax_amount'];
            $lineBeforeTax = (float) $line['line_total'] - (float) $line['tax_amount'];
            $discount += (float) $line['line_subtotal'] - $lineBeforeTax;
        }

        $terms = trim((string) ($data['terms'] ?? $this->configuration->values()['commercial_terms']));
        if (strlen($terms) > 5000) {
            throw new InvalidArgumentException('Les conditions commerciales sont limitées à 5 000 caractères.');
        }
        $validUntil = $this->date($data['valid_until'] ?? null);
        $currency = strtoupper(trim((string) ($data['currency'] ?? $quote->getAttribute('currency'))));
        if (!preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new InvalidArgumentException('La devise de la réponse est invalide.');
        }
        $totals = [
            'currency' => $currency,
            'subtotal' => number_format($subtotal, 2, '.', ''),
            'discount_total' => number_format($discount, 2, '.', ''),
            'tax_total' => number_format($tax, 2, '.', ''),
            'total' => number_format($subtotal - $discount + $tax, 2, '.', ''),
            'terms' => $terms !== '' ? $terms : null,
            'valid_until' => $validUntil,
        ];

        return $this->connection->transaction(function () use (
            $quoteId,
            $existing,
            $normalizedLines,
            $totals,
            $userId
        ): QuoteResponse {
            if ($existing !== null) {
                $response = $existing;
                $response->update($totals);
                QuoteResponseLine::query()->where('response_id', '=', (int) $response->getAttribute('id'))->delete();
            } else {
                $latest = QuoteResponse::query()
                    ->where('quote_id', '=', $quoteId)
                    ->orderBy('version', 'DESC')
                    ->first();
                $response = QuoteResponse::create($totals + [
                    'quote_id' => $quoteId,
                    'version' => $latest === null ? 1 : (int) $latest->getAttribute('version') + 1,
                    'status' => 'draft',
                    'created_by' => $userId,
                ]);
            }

            foreach ($normalizedLines as $position => $line) {
                QuoteResponseLine::create($line + [
                    'response_id' => (int) $response->getAttribute('id'),
                    'position' => $position,
                ]);
            }
            $this->repository->addHistory(
                $quoteId,
                $userId,
                'response_drafted',
                'Une version de réponse commerciale a été enregistrée.',
                null,
                ['response_id' => (int) $response->getAttribute('id'), 'version' => (int) $response->getAttribute('version')],
            );
            return $response;
        });
    }

    /** @return list<QuoteResponse> */
    public function versions(int $quoteId): array
    {
        return QuoteResponse::query()
            ->where('quote_id', '=', $quoteId)
            ->orderBy('version', 'DESC')
            ->get();
    }

    /** @return list<QuoteResponseLine> */
    public function lines(int $responseId): array
    {
        return QuoteResponseLine::query()
            ->where('response_id', '=', $responseId)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    public function find(int $quoteId, int $responseId): ?QuoteResponse
    {
        return QuoteResponse::query()
            ->where('id', '=', $responseId)
            ->where('quote_id', '=', $quoteId)
            ->first();
    }

    public function markSent(QuoteResponse $response): QuoteResponse
    {
        if ((string) $response->getAttribute('status') !== 'draft') {
            throw new InvalidArgumentException('Seule une version en brouillon peut être envoyée.');
        }
        $response->update([
            'status' => 'sent',
            'sent_at' => gmdate('Y-m-d H:i:s'),
        ]);
        return $response;
    }

    public function markAcceptedForQuote(int $quoteId): void
    {
        $latest = QuoteResponse::query()
            ->where('quote_id', '=', $quoteId)
            ->where('status', '=', 'sent')
            ->orderBy('version', 'DESC')
            ->first();
        if ($latest !== null) {
            $this->acceptSentResponse($quoteId, (int) $latest->getAttribute('id'));
        }
    }

    public function acceptSentResponse(int $quoteId, int $responseId): void
    {
        $this->connection->transaction(function () use ($quoteId, $responseId): void {
            $accepted = QuoteResponse::query()
                ->where('id', '=', $responseId)
                ->where('quote_id', '=', $quoteId)
                ->where('status', '=', 'sent')
                ->update(['status' => 'accepted']);
            if ($accepted !== 1) {
                throw new InvalidArgumentException('Cette proposition n’est plus disponible pour acceptation.');
            }

            QuoteResponse::query()
                ->where('quote_id', '=', $quoteId)
                ->where('status', '=', 'sent')
                ->update(['status' => 'rejected']);
        });
    }

    private function number(mixed $value, string $label, float $minimum): float
    {
        $number = filter_var($value, FILTER_VALIDATE_FLOAT);
        if ($number === false || !is_finite((float) $number) || $number < $minimum) {
            throw new InvalidArgumentException('La ' . $label . ' de la réponse est invalide.');
        }
        return (float) $number;
    }

    private function date(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            throw new InvalidArgumentException('La date de validité de la réponse est invalide.');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new InvalidArgumentException('La date de validité de la réponse est invalide.');
        }
        return $value;
    }
}
