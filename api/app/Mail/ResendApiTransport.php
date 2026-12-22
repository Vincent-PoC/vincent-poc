<?php

namespace App\Mail;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/**
 * Sends mail with Resend's HTTPS API instead of SMTP: Railway blocks outbound
 * SMTP (ports 465 and 587) below its Pro plan, so an SMTP send hung until it
 * timed out (2026-12-22). Same API key (MAIL_PASSWORD), no extra package.
 */
final class ResendApiTransport extends AbstractTransport
{
    public function __construct(
        private readonly string $key,
        private readonly string $url = 'https://api.resend.com/emails',
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        if (! $original instanceof Message) {
            throw new TransportException('Only complete email messages can be sent through Resend');
        }
        $email = MessageConverter::toEmail($original);
        $list = fn (array $addresses): array => array_map(fn (Address $a): string => $a->toString(), $addresses);

        $payload = array_filter([
            'from' => $list($email->getFrom())[0] ?? null,
            'to' => $list($email->getTo()),
            'cc' => $list($email->getCc()),
            'bcc' => $list($email->getBcc()),
            'reply_to' => $list($email->getReplyTo()),
            'subject' => (string) $email->getSubject(),
            'html' => is_string($email->getHtmlBody()) ? $email->getHtmlBody() : null,
            'text' => is_string($email->getTextBody()) ? $email->getTextBody() : null,
        ], fn (mixed $value): bool => $value !== null && $value !== []);

        try {
            Http::withToken($this->key)->acceptJson()->timeout(20)->post($this->url, $payload)->throw();
        } catch (RequestException $e) {
            throw new TransportException('Resend refused the email: '.mb_substr($e->response->body(), 0, 300), 0, $e);
        } catch (\Throwable $e) {
            throw new TransportException('Resend could not be reached: '.$e->getMessage(), 0, $e);
        }
    }

    public function __toString(): string
    {
        return 'resend+api://'.(parse_url($this->url, PHP_URL_HOST) ?: 'api.resend.com');
    }
}
