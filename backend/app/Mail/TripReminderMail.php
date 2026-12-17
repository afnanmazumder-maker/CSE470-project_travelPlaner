<?php

namespace App\Mail;

use App\Models\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * R18: the email copy of a reminder or of the daily digest.
 */
class TripReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public Notification $notification) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '[Voyenta] '.$this->notification->title);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.trip-reminder', with: [
            'link' => $this->notification->url
                ? rtrim((string) config('voyenta.frontend_url'), '/').$this->notification->url
                : null,
        ]);
    }
}
