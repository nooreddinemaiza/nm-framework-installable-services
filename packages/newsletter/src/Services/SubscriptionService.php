<?php

declare(strict_types=1);

namespace NM\Services\Newsletter\Services;

use Core\Mail\MailerInterface;
use Core\Mail\MailFactory;
use App\Services\Mail;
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
            'message' => 'Merci pour votre abonnement.',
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
            if ($subscriber->getAttribute('status') !== Subscriber::STATUS_ACTIVE) {
                $subscriber->update([
                    'email' => $email,
                    'first_name' => $firstName ?: null,
                    'status' => Subscriber::STATUS_ACTIVE,
                    'consent_at' => gmdate('Y-m-d H:i:s'),
                    'consent_ip_hash' => $ipHash,
                    'activated_at' => gmdate('Y-m-d H:i:s'),
                    'unsubscribed_at' => null,
                ]);
                $this->event($subscriber, $emailHash, 'resubscribed');
                $this->sendWelcome($subscriber);
            }
            return $generic;
        }

        $now = gmdate('Y-m-d H:i:s');
        $subscriber = Subscriber::create([
            'email_hash' => $emailHash,
            'email' => $email,
            'first_name' => $firstName ?: null,
            'status' => Subscriber::STATUS_ACTIVE,
            'consent_at' => $now,
            'consent_ip_hash' => $ipHash,
            'activated_at' => $now,
        ]);
        $this->event($subscriber, $emailHash, 'subscribe');
        $this->sendWelcome($subscriber);
        return $generic;
    }

    public function sendWelcome(Subscriber $subscriber): bool
    {
        if ($subscriber->getAttribute('status') !== Subscriber::STATUS_ACTIVE) {
            return false;
        }

        $name = trim((string) ($subscriber->getAttribute('first_name') ?? ''));
        $greeting = $name !== '' ? 'Bonjour ' . htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ',' : 'Bonjour,';

        return $this->sendCampaignMessage(
            $subscriber,
            'Merci pour votre abonnement',
            '<p>' . $greeting . '</p><p>Merci pour votre abonnement à notre newsletter. '
                . 'Vous recevrez bientôt nos actualités.</p>',
            'welcome_email'
        );
    }

    public function sendCampaignMessage(
        Subscriber $subscriber,
        string $subject,
        string $html,
        string $eventPrefix = 'campaign_email'
    ): bool {
        $email = trim((string) $subscriber->getAttribute('email'));
        if ($subscriber->getAttribute('status') !== Subscriber::STATUS_ACTIVE || !$this->validEmail($email)) {
            return false;
        }

        try {
            $rawToken = bin2hex(random_bytes(32));
            $unsubscribeTtl = (int) $this->configuration->values()['unsubscribe_ttl_hours'];
            Token::create([
                'subscriber_id' => $subscriber->getKey(),
                'purpose' => 'unsubscribe',
                'token_hash' => hash('sha256', $rawToken),
                'expires_at' => gmdate('Y-m-d H:i:s', time() + ($unsubscribeTtl * 3600)),
            ]);

            $base = rtrim((string) env('APP_URL', ''), '/');
            $unsubscribeLink = $base . '/newsletter/unsubscribe#t=' . rawurlencode($rawToken);
            $footerHtml = '<hr><p style="font-size:12px;color:#64748b">Vous recevez ce message car vous êtes abonné à notre newsletter. '
                . '<a href="' . htmlspecialchars($unsubscribeLink, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '">Se désinscrire</a></p>';
            $text = html_entity_decode(
                strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>', '</li>'], "\n", $html)),
                ENT_QUOTES | ENT_HTML5 | ENT_SUBSTITUTE,
                'UTF-8'
            );
            $text .= "\n\nSe désinscrire : " . $unsubscribeLink;
            $mailable = MailFactory::make()
                ->from($this->senderAddress())
                ->to($email)
                ->subject($subject)
                ->text($text)
                ->html($html . $footerHtml);
            $this->mailer->send($mailable);
        } catch (\Throwable $error) {
            app()->logger()->error('Newsletter email could not be sent.', [
                'exception' => $error::class,
                'code' => $error->getCode(),
                'message' => $error->getMessage(),
            ]);
            try {
                $this->event($subscriber, (string) $subscriber->getAttribute('email_hash'), $eventPrefix . '_failed');
            } catch (\Throwable $eventError) {
                app()->logger()->error('Newsletter email failure could not be recorded.', [
                    'exception' => $eventError::class,
                    'message' => $eventError->getMessage(),
                ]);
            }
            return false;
        }

        try {
            $this->event($subscriber, (string) $subscriber->getAttribute('email_hash'), $eventPrefix . '_sent');
        } catch (\Throwable $eventError) {
            app()->logger()->warning('Newsletter email was sent but its event could not be recorded.', [
                'exception' => $eventError::class,
                'message' => $eventError->getMessage(),
            ]);
        }
        return true;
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
            'status' => Subscriber::STATUS_UNSUBSCRIBED,
            'unsubscribed_at' => gmdate('Y-m-d H:i:s'),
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

    private function senderAddress(): string
    {
        $usernameKey = Mail::userName();
        $address = $usernameKey !== '' ? trim((string) env($usernameKey, '')) : '';
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            $address = trim((string) env('MAIL_FROM_ADDRESS', ''));
        }
        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            throw new \RuntimeException('Aucune adresse d’expédition valide n’est configurée pour la messagerie.');
        }

        return $address;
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

}
