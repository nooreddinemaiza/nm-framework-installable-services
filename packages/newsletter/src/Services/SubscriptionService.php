<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Services;

use Core\Mail\MailerInterface;
use Core\Mail\GenericMailable;
use Core\Mail\MailFactory;
use NM\Services\Newsletter\Models\Event;
use NM\Services\Newsletter\Models\Subscriber;
use NM\Services\Newsletter\Models\Token;
use NM\Services\Newsletter\Models\RateLimit;

final class SubscriptionService
{
    public function __construct(
        private readonly NewsletterConfigurationStore $configuration,
        private readonly MailerInterface $mailer,
    ) {
    }

    /** @param array<string,mixed> $input */
    public function subscribe(array $input, string $ipAddress): array
    {
        $generic = [
            'success' => true,
            'message' => 'Vérifiez votre boîte de réception et vos courriers indésirables. Si une confirmation est nécessaire, un lien vous indiquera comment activer l’inscription.',
        ];
        if (trim((string) ($input['website'] ?? '')) !== '') {
            $this->event(null, null, 'honeypot');
            return $generic;
        }
        $consent = filter_var($input['consent'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (!$consent) {
            return ['success' => false, 'message' => 'Le consentement est obligatoire.'];
        }

        $email = trim((string) ($input['email'] ?? ''));
        $firstName = $this->cleanName((string) ($input['first_name'] ?? ''));
        if (!$this->validEmail($email)) {
            return ['success' => false, 'message' => 'Adresse e-mail invalide.'];
        }

        $emailHash = hash('sha256', strtolower($email));
        $ipHash = hash('sha256', $ipAddress);
        $limits = $this->configuration->values();
        if (!$this->allow('ip', hash('sha256', $ipHash), $limits['ip_limit_per_hour'])
            || !$this->allow('email', $emailHash, $limits['email_limit_per_hour'])) {
            return $generic;
        }

        $subscriber = Subscriber::query()->where('email_hash', '=', $emailHash)->first();
        if ($subscriber instanceof Subscriber) {
            $this->event($subscriber, $emailHash, 'subscribe_existing');
            if ($subscriber->getAttribute('status') === Subscriber::STATUS_PENDING
                && !$this->sendConfirmation($email, (int) $subscriber->getKey())) {
                return [
                    'success' => false,
                    'message' => 'Votre demande est enregistrée, mais le courriel de confirmation n’a pas pu être envoyé. Réessayez dans quelques minutes.',
                    '_http_status' => 503,
                ];
            }
            return $generic;
        }

        $subscriber = Subscriber::create([
            'email_hash' => $emailHash,
            'email' => $email,
            'first_name' => $firstName ?: null,
            'status' => Subscriber::STATUS_PENDING,
            'consent_at' => gmdate('Y-m-d H:i:s'),
            'consent_ip_hash' => $ipHash,
        ]);
        $this->event($subscriber, $emailHash, 'subscribe');
        if (!$this->sendConfirmation($email, (int) $subscriber->getKey())) {
            return [
                'success' => false,
                'message' => 'Votre demande est enregistrée, mais le courriel de confirmation n’a pas pu être envoyé. Réessayez dans quelques minutes.',
                '_http_status' => 503,
            ];
        }
        return $generic;
    }

    public function confirm(string $rawToken): bool
    {
        $tokenHash = hash('sha256', $rawToken);
        $token = Token::query()->where('token_hash', '=', $tokenHash)
            ->where('purpose', '=', 'confirm')
            ->first();
        if (!$token instanceof Token || $token->getAttribute('used_at') !== null
            || strtotime((string) $token->getAttribute('expires_at')) < time()) {
            return false;
        }
        $subscriber = Subscriber::find((int) $token->getAttribute('subscriber_id'));
        if (!$subscriber instanceof Subscriber) {
            return false;
        }
        $token->update(['used_at' => gmdate('Y-m-d H:i:s')]);
        $subscriber->update([
            'status' => Subscriber::STATUS_ACTIVE,
            'confirmed_at' => gmdate('Y-m-d H:i:s'),
        ]);
        $this->event($subscriber, (string) $subscriber->getAttribute('email_hash'), 'confirmed');
        return true;
    }

    public function unsubscribe(string $rawToken): bool
    {
        $tokenHash = hash('sha256', $rawToken);
        $token = Token::query()->where('token_hash', '=', $tokenHash)
            ->where('purpose', '=', 'unsubscribe')
            ->first();
        if (!$token instanceof Token || $token->getAttribute('used_at') !== null
            || strtotime((string) $token->getAttribute('expires_at')) < time()) {
            return false;
        }
        $subscriber = Subscriber::find((int) $token->getAttribute('subscriber_id'));
        if (!$subscriber instanceof Subscriber) {
            return false;
        }
        $token->update(['used_at' => gmdate('Y-m-d H:i:s')]);
        $subscriber->update([
            'status' => Subscriber::STATUS_DELETED,
            'unsubscribed_at' => gmdate('Y-m-d H:i:s'),
            'email' => '',
            'first_name' => null,
        ]);
        $this->event(null, (string) $subscriber->getAttribute('email_hash'), 'unsubscribed');
        return true;
    }

    private function validEmail(string $email): bool
    {
        return strlen($email) <= 254
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false
            && preg_match('/^[A-Za-z0-9.!#$%&\'*+\/=?^_`{|}~-]+@[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?$/', $email) === 1;
    }

    private function cleanName(string $name): string
    {
        $name = trim(preg_replace('/[\p{C}\p{Z}]+/u', ' ', $name) ?? '');
        return strlen($name) > 80 ? substr($name, 0, 80) : $name;
    }

    private function allow(string $scope, string $scopeHash, int $limit): bool
    {
        $window = gmdate('YmdH');
        $scopeHash = hash('sha256', $scope . ':' . $scopeHash);
        $row = RateLimit::query()->where('scope_hash', '=', $scopeHash)
            ->where('action', '=', 'subscribe')
            ->where('window_key', '=', $window)
            ->first();
        if ($row instanceof RateLimit) {
            $hits = (int) $row->getAttribute('hits');
            if ($hits >= $limit) {
                return false;
            }
            $row->update(['hits' => $hits + 1, 'updated_at' => gmdate('Y-m-d H:i:s')]);
            return true;
        }
        RateLimit::create([
            'scope_hash' => $scopeHash,
            'action' => 'subscribe',
            'window_key' => $window,
            'hits' => 1,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ]);
        return true;
    }

    private function event(?Subscriber $subscriber, ?string $emailHash, string $type): void
    {
        Event::create([
            'subscriber_id' => $subscriber?->getKey(),
            'email_hash' => $emailHash,
            'event_type' => $type,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }

    private function sendConfirmation(string $email, int $subscriberId): bool
    {
        $rawToken = bin2hex(random_bytes(32));
        $ttl = (int) $this->configuration->values()['confirmation_ttl_hours'];
        Token::create([
            'subscriber_id' => $subscriberId,
            'purpose' => 'confirm',
            'token_hash' => hash('sha256', $rawToken),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + ($ttl * 3600)),
        ]);

        try {
            $unsubscribeRaw = bin2hex(random_bytes(32));
            $unsubscribeTtl = (int) $this->configuration->values()['unsubscribe_ttl_hours'];
            Token::create([
                'subscriber_id' => $subscriberId,
                'purpose' => 'unsubscribe',
                'token_hash' => hash('sha256', $unsubscribeRaw),
                'expires_at' => gmdate('Y-m-d H:i:s', time() + ($unsubscribeTtl * 3600)),
            ]);
            $from = (string) ($_ENV['MAIL_FROM_ADDRESS'] ?? 'newsletter@example.invalid');
            $base = rtrim((string) ($_ENV['APP_URL'] ?? ''), '/');
            $link = $base . '/newsletter/confirm#t=' . rawurlencode($rawToken);
            $unsubscribeLink = $base . '/newsletter/unsubscribe#t=' . rawurlencode($unsubscribeRaw);
            $mailable = MailFactory::make()
                ->from($from)
                ->to($email)
                ->subject('Confirmez votre inscription')
                ->text('Confirmez votre inscription en ouvrant le lien sécurisé : ' . $link . "\n\nSe désinscrire : " . $unsubscribeLink)
                ->html('<p>Confirmez votre inscription en ouvrant ce lien sécurisé :</p><p><a href="' .
                    htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '">Confirmer l’inscription</a></p>' .
                    '<p><a href="' . htmlspecialchars($unsubscribeLink, ENT_QUOTES, 'UTF-8') . '">Se désinscrire</a></p>');
            $this->mailer->send($mailable);
            return true;
        } catch (\Throwable $error) {
            app()->logger()->error('Newsletter confirmation email could not be sent.', [
                'exception' => $error::class,
                'code' => $error->getCode(),
            ]);
            $this->event(null, null, 'email_confirmation_failed');
            return false;
        }
    }
}
