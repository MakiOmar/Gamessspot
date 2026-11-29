<?php

namespace GamesSpot\NextLoad\Mail;

use GamesSpot\NextLoad\Models\NextLoadOrder;
use GamesSpot\NextLoad\Models\NextLoadOrderItem;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Delivers a supplier PIN to the configured reveal mailbox only (never to the clicker).
 */
class NextLoadPinRevealMail extends Mailable
{
    use SerializesModels;

    public function __construct(
        public NextLoadOrder $order,
        public NextLoadOrderItem $item,
        public string $reason,
        public ?User $actor = null,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Next Load code: '.$this->order->reference,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.next-load-pin-reveal',
            with: [
                'order' => $this->order,
                'serial' => $this->item->serial,
                'pin' => $this->item->pin,
                'reason' => $this->reason,
                'actor' => $this->actor?->name ?? $this->actor?->email ?? 'unknown',
            ],
        );
    }
}
