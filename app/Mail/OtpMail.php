<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * The one-time code a gym owner needs to finish signing up or to log in.
 *
 * Sent straight away (not queued) so the owner is not left staring at an
 * empty OTP box while a worker picks the job up.
 */
class OtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $code;

    /** How long the code stays valid, in minutes — shown in the email. */
    public int $expiryMinutes;

    public function __construct(string $code, int $expiryMinutes)
    {
        $this->code = $code;
        $this->expiryMinutes = $expiryMinutes;
    }

    public function build()
    {
        return $this->subject($this->code . ' is your GymXpass verification code')
            ->view('emails.otp');
    }
}
