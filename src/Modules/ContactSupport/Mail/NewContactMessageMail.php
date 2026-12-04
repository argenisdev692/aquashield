<?php

declare(strict_types=1);

namespace Modules\ContactSupport\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A pointer to the inbox, never a copy of the message: the visitor's words and
 * contact details stay behind the sign-in and its permission check.
 */
final class NewContactMessageMail extends Mailable
{
    public function __construct(public string $uuid) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New contact message');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.contact-support.new-message');
    }
}
