<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InquiryMail extends Mailable
{
    public function __construct(
        public string $heading,
        public string $body,
        public string $replyEmail,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading, replyTo: [new Address($this->replyEmail)]);
    }

    public function content(): Content
    {
        return new Content(text: 'mail.inquiry');
    }
}
