<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RptmsNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $fullActionUrl;

    public function __construct(
        public string $headline,
        public string $bodyMessage,
        ?string $actionUrl = null,
        public string $officeName = "Municipal Assessor's Office — Municipality of Magarao",
    ) {
        $base = rtrim((string) env('FRONTEND_URL', config('app.url', 'http://localhost:5173')), '/');
        if ($actionUrl && preg_match('/^https?:\/\//i', $actionUrl) === 1) {
            $this->fullActionUrl = $actionUrl;
        } elseif ($actionUrl) {
            $this->fullActionUrl = $base.'/'.ltrim($actionUrl, '/');
        } else {
            $this->fullActionUrl = $base;
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "[Magarao RPTMS] {$this->headline}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.rptms_notification',
        );
    }
}
