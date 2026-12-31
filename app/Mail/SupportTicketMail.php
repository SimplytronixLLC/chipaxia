<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class SupportTicketMail extends Mailable
{
    public function __construct(
        public string $heading,
        public string $recipientName,
        public string $reference,
        public string $ticketSubject,
        public string $ticketStatus,
        public string $notificationText,
        public string $ticketUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Chipaxia Support: '
                .$this->reference
                .' - '
                .$this->heading
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.support-ticket',
            text: 'mail.support-ticket-text',
        );
    }

    /**
     * @return array<\Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
