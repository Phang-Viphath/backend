<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminOtpResetPasswordNotification extends Notification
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
            ->subject("[{$hotel}] Password Reset OTP: {$this->otp}")
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('We received a request to reset the password for your administrator account.')
            ->line('Please use the following 6-digit verification code (OTP) to complete your password reset:')
            ->line("**{$this->otp}**")
            ->line('This code is valid for 10 minutes.')
            ->line('If you did not request a password reset, please ignore this email or contact support.');
    }
}
