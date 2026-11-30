<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use SensitiveParameter;

class EmailVerificationCode extends Mailable
{
    public function __construct(#[SensitiveParameter] public readonly string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Verify your Resume Studio email');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.email-verification-code');
    }
}
