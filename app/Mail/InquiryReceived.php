<?php

namespace App\Mail;

use App\Domain\Crm\Models\Inquiry;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class InquiryReceived extends Mailable
{
    public function __construct(public Inquiry $inquiry)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Cerere nouă '.$this->inquiry->reference.' ('.$this->inquiry->type.')');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.inquiry');
    }
}
