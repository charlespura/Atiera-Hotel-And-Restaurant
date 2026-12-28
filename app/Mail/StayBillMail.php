<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Thank you to a guest who checked out, with the final bill attached and a link to rate the stay. */
final class StayBillMail extends Mailable
{
    public function __construct(public string $guest, public string $hotel, public string $link, private string $fileName, private string $pdf) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Thank you for staying at ATIERA'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.stay-bill');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return [Attachment::fromData(fn (): string => $this->pdf, $this->fileName)->withMime('application/pdf')];
    }
}
