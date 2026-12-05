<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\FirmwareRelease;
use App\Models\FirmwareRollout;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email as SymfonyEmail;

/**
 * Prikklok-updates voor de superuser (golden path §14.2: winprox-template, vast onderwerp,
 * groene knop + link, transactioneel). Twee soorten: nieuwe versie wacht op goedkeuring,
 * of een uitrol is automatisch gestopt.
 */
class FirmwareNoticeMail extends Mailable
{
    private function __construct(
        public User $user,
        public string $kind,
        public string $release,
        public string $changes = '',
        public string $evidence = '',
        public string $reason = '',
    ) {
        $locale = in_array((string) $user->locale, config('locales.supported', []), true)
            ? (string) $user->locale
            : (string) config('locales.default', 'nl');
        $this->locale($locale);

        $this->withSymfonyMessage(function (SymfonyEmail $message): void {
            $message->getHeaders()->addTextHeader('X-WinProx-Transactional', '1');
        });
    }

    public static function releaseWaiting(User $user, FirmwareRelease $release): self
    {
        return new self(
            user: $user,
            kind: 'release',
            release: $release->variant->label().' '.$release->version,
            changes: (string) $release->description,
            evidence: (string) $release->test_evidence,
        );
    }

    public static function rolloutStopped(User $user, FirmwareRollout $rollout): self
    {
        return new self(
            user: $user,
            kind: 'stopped',
            release: (string) $rollout->release?->variant->label().' '.$rollout->release?->version,
            reason: (string) $rollout->stopped_reason,
        );
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('mail.firmware.'.$this->kind.'_subject'),
        );
    }

    public function content(): Content
    {
        $url = URL::route('platform.devices', [], true);

        return new Content(
            html: 'emails.contact.winprox-template',
            with: [
                'bodyText' => '',
                'bodyHtml' => view('emails.platform.firmware-notice-body', [
                    'kind' => $this->kind,
                    'release' => $this->release,
                    'changes' => $this->changes,
                    'evidence' => $this->evidence,
                    'reason' => $this->reason,
                    'url' => $url,
                ])->render(),
                'recipientName' => (string) $this->user->name,
                'tenantName' => (string) config('app.name'),
            ],
        );
    }
}
