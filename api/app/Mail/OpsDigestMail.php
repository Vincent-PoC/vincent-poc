<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The daily or weekly operations report, emailed to the admin. */
class OpsDigestMail extends Mailable
{
    /** @param  array<string, mixed>  $digest */
    public function __construct(public array $digest, public string $report, public ?string $opsUrl) {}

    public function envelope(): Envelope
    {
        $period = $this->digest['period'] === 'daily' ? 'Daily' : 'Weekly';
        $status = $this->digest['status'] === 'ok' ? 'all clear' : count($this->digest['attention']).' to look at';

        return new Envelope(subject: "EVCS {$period} operations report: {$status}");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.ops-digest');
    }
}
