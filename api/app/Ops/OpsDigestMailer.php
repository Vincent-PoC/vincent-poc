<?php

namespace App\Ops;

use App\Mail\OpsDigestMail;
use Illuminate\Support\Facades\Mail;

/**
 * Emails the digest to the admin (ADMIN_EMAIL). Mail counts as configured
 * when the mailer is Resend's HTTPS API (resend_api, production) or SMTP with
 * a password (the Resend API key), or, in tests, the array mailer.
 */
class OpsDigestMailer
{
    public static function configured(): bool
    {
        $mailer = (string) config('mail.default');

        if ($mailer === 'array') {
            return true;
        }

        $key = match ($mailer) {
            'resend_api' => (string) config('mail.mailers.resend_api.key'),
            'smtp' => (string) config('mail.mailers.smtp.password'),
            default => '',
        };

        return $key !== '' && self::recipient() !== null;
    }

    public static function recipient(): ?string
    {
        $email = (string) config('app.admin_email');

        return $email === '' ? null : $email;
    }

    /** The Ops page on the frontend: the first allowed CORS origin. */
    public static function opsUrl(): ?string
    {
        /** @var list<string> $origins */
        $origins = config('cors.allowed_origins', []);
        $first = $origins[0] ?? null;

        return $first === null ? null : rtrim($first, '/').'/admin/ops';
    }

    /**
     * Sends the report. Returns false, sending nothing, while mail is not set up.
     *
     * @param  array<string, mixed>  $digest
     */
    public static function send(array $digest): bool
    {
        $to = self::recipient();
        if (! self::configured() || $to === null) {
            return false;
        }

        $markdown = OpsDigestMarkdown::render($digest, self::environment());
        Mail::to($to)->send(new OpsDigestMail($digest, $markdown, self::opsUrl()));

        return true;
    }

    public static function environment(): string
    {
        return (string) (config('sentry.environment') ?: config('app.env'));
    }
}
