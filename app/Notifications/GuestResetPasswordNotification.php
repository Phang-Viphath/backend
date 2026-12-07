<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class GuestResetPasswordNotification extends Notification
{
    public function __construct(public string $token)
    {
    }

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $hotel = config('app.name', 'Battambang Hotel');

        // Check if token is 6-digit numeric OTP
        if (preg_match('/^\d{6}$/', $this->token)) {
            return (new MailMessage)
                ->subject("[{$hotel}] Password Reset OTP: {$this->token}")
                ->greeting('Hello ' . ($notifiable->name ?? 'Guest') . ',')
                ->line('We received a request to reset the password for your guest account.')
                ->line('Please use the following 6-digit verification code (OTP) to reset your password:')
                ->line("**{$this->token}**")
                ->line('This code is valid for 10 minutes.')
                ->line('If you did not request a password reset, you can safely ignore this email.');
        }

        $frontend = rtrim((string) config('services.google.frontend_url'), '/');
        $url = $frontend . '/reset-password?token=' . urlencode($this->token)
            . '&email=' . urlencode($notifiable->email);

        return (new MailMessage)
            ->subject("Reset your {$hotel} password")
            ->greeting('Hello ' . ($notifiable->name ?? 'Guest') . ',')
            ->line('We received a request to reset the password for your account.')
            ->action('Reset Password', $url)
            ->line('This link expires in 60 minutes.')
            ->line('If you did not request a password reset, you can safely ignore this email.');
    }
}
