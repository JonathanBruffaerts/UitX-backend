<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class LoginCodeMail extends Mailable
{
    public function __construct(public string $code) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Je UitX-code');
    }

    public function content(): Content
    {
        return new Content(htmlString: "<p>Je UitX-code is <strong>{$this->code}</strong>. Ze is 10 minuten geldig.</p>");
    }
}
