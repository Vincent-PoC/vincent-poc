<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Tells the admin that the daily check of ST's website failed. */
class StCheckFailedMail extends Mailable
{
    public function __construct(public readonly string $body) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'EVCS: the ST website check failed');
    }

    public function content(): Content
    {
        return new Content(htmlString: nl2br(e($this->body)));
    }
}
