<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PasswordResetLinkMail extends Mailable
{
    use Queueable, SerializesModels;

    public string $resetUrl;
    public string $rawToken;
    public string $name;
    public int $ttlMinutes;

    public function __construct(string $resetUrl, string $rawToken, string $name = 'المستخدم', int $ttlMinutes = 15)
    {
        $this->resetUrl = $resetUrl;
        $this->rawToken = $rawToken;
        $this->name = $name;
        $this->ttlMinutes = $ttlMinutes;
    }

    public function build()
    {
        return $this->subject('رابط إعادة تعيين كلمة المرور الآمن - منصة دارك')
            ->view('emails.password-reset-link')
            ->text('emails.password-reset-link-text');
    }
}
