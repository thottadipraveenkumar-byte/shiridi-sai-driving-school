<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NotificationAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $alertTitle,
        public readonly string $alertMessage,
        public readonly string $actionUrl,
        public readonly string $appName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "{$this->alertTitle} — {$this->appName}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.notification-alert',
        );
    }
}
