<?php

namespace App\Mail;

use App\Services\SiteSettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SystemNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $brandName;
    public ?string $brandLogoUrl;
    public string $supportEmail;

    /**
     * Create a new branded transactional email instance.
     *
     * @param  array<string, string>  $details
     */
    public function __construct(
        public string $emailSubject,
        public string $heading,
        public string $introLine,
        public array $details = [],
        public ?string $actionText = null,
        public ?string $actionUrl = null,
        public ?string $outroLine = null,
        public ?string $badgeText = null,
    ) {
        $site = SiteSettingsService::getFrontendSettings();
        $this->brandName = SiteSettingsService::brandName();
        $this->brandLogoUrl = SiteSettingsService::brandLogoUrl();
        $this->supportEmail = trim((string) ($site['contact_email'] ?? config('mail.from.address', '')));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->emailSubject,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.system-notification',
        );
    }
}
