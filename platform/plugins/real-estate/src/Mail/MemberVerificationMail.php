<?php

namespace Botble\RealEstate\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Member signup "Verify Your Email" message, shared by
 * GeneralPropertyController::createMember() and
 * PropertyWizardController::sendMemberVerificationEmail().
 *
 * ShouldQueue makes it follow QUEUE_CONNECTION: with "sync" it is sent
 * immediately (the old behaviour), with "redis" it is handed to the queue
 * worker so the signup request doesn't wait on SMTP.
 */
class MemberVerificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public $tries = 3;

    public $backoff = [60, 300];

    public function __construct(public string $link)
    {
    }

    public function build()
    {
        return $this->subject('Verify Your Email')
            ->view('plugins/real-estate::account.emails.verify-email', ['link' => $this->link]);
    }
}
