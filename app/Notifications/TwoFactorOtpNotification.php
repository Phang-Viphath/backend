<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TwoFactorOtpNotification extends Notification
{
    public function __construct(public string $otp)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $hotel = config('app.name', 'Hotel Management System');

        return (new MailMessage)
            ->subject("[{$hotel}] 2-Step Verification Code (OTP): {$this->otp}")
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('Your 2-Step Verification (2FA) login code is:')
            ->line("**{$this->otp}**")
            ->line('This code will expire in 10 minutes.')
            ->line('If you did not attempt to sign in, please secure your password immediately.');
    }
}
