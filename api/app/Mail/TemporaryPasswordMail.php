<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class TemporaryPasswordMail extends Mailable
{
    public function __construct(public string $name, public string $password, public string $reason, public ?string $companyName = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Obralia: contraseña temporal');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.temporary-password');
    }
}
