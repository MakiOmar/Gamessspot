<?php

namespace GamesSpot\NextLoad\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Operator alert for gift-card / Next Load security events. Never includes a PIN or serial.
 */
class NextLoadSecurityAlertMail extends Mailable
{
    use SerializesModels;

    /**
     * @param  array<string, string|int|null>  $details
     */
    public function __construct(
        public string $headline,
        public array $details,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->headline,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.next-load-security-alert',
            with: [
                'headline' => $this->headline,
                'details' => $this->details,
            ],
        );
    }
}
