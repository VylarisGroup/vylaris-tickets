<?php

namespace App\Mail;

use App\Models\Party;
use App\Models\PartyGuest;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Meldet dem Gastgeber eine neue oder geänderte Antwort. */
class PartyHostNotificationMail extends Mailable
{
    public function __construct(public Party $party, public PartyGuest $guest, public ?string $previous = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->guest->name.': '.$this->guest->responseLabel().' · '.$this->party->title);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.party-host-notification', with: [
            'party' => $this->party, 'guest' => $this->guest, 'previous' => $this->previous ? (PartyGuest::RESPONSES[$this->previous] ?? null) : null,
            'counts' => $this->party->counts(),
            'url' => route('organizer.parties.show', [$this->party->organizer, $this->party]),
        ]);
    }
}
