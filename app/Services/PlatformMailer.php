<?php

namespace App\Services;

use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Throwable;

class PlatformMailer
{
    /**
     * Send a Mailable via the configured Admin SMTP gateway without interrupting caller workflows.
     */
    public static function sendSafely(?string $recipient, Mailable $mailable): bool
    {
        $email = trim((string) $recipient);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $isFaked = Mail::getFacadeRoot() instanceof MailFake;
        if (!SiteSettingsService::isMailConfigured() && !$isFaked) {
            return false;
        }

        SiteSettingsService::syncRuntimeMailConfig();

        try {
            Mail::to($email)->send($mailable);
            return true;
        } catch (Throwable $e) {
            Log::warning('PlatformMailer failed to send transactional email.', [
                'recipient' => $email,
                'mailable' => $mailable::class,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
