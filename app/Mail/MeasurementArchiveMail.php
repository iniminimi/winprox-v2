<?php

namespace App\Mail;

use App\Enums\MeasurementArchiveMailKind;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email as SymfonyEmail;

/**
 * Metingen-zip op Abonnement (golden path §14.2: winprox-template, vast onderwerp,
 * groene knop + link, transactioneel, synchroon). Naar de beheerders van de organisatie
 * en naar de superusers; een superuser krijgt de link naar Tenants.
 */
class MeasurementArchiveMail extends Mailable
{
    public function __construct(
        public User $user,
        public MeasurementArchiveMailKind $kind,
        public string $tenantName,
        public string $periodFrom,
        public string $periodTo,
        public string $lastDay,
    ) {
        $locale = in_array((string) $user->locale, config('locales.supported', []), true)
            ? (string) $user->locale
            : (string) config('locales.default', 'nl');
        $this->locale($locale);

        $this->withSymfonyMessage(function (SymfonyEmail $message): void {
            $message->getHeaders()->addTextHeader('X-WinProx-Transactional', '1');
        });
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('mail.measurement_archive.'.$this->kind->value.'_subject', ['tenant' => $this->tenantName]),
        );
    }

    public function content(): Content
    {
        $superuser = (bool) $this->user->is_superuser;
        $url = $superuser
            ? URL::route('platform.tenants', [], true)
            : URL::route('subscription.index', [], true);

        return new Content(
            html: 'emails.contact.winprox-template',
            with: [
                'bodyText' => '',
                'bodyHtml' => view('emails.retention.measurement-archive-body', [
                    'kind' => $this->kind->value,
                    'superuser' => $superuser,
                    'tenantName' => $this->tenantName,
                    'from' => $this->periodFrom,
                    'to' => $this->periodTo,
                    'lastDay' => $this->lastDay,
                    'url' => $url,
                ])->render(),
                'recipientName' => (string) $this->user->name,
                'tenantName' => $this->tenantName,
            ],
        );
    }
}
