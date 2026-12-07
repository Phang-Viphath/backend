<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AdminResetPasswordNotification extends Notification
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
        $adminFrontend = rtrim((string) env('ADMIN_FRONTEND_URL', 'http://localhost:5174'), '/');
        $url = $adminFrontend . '/reset-password?token=' . urlencode($this->token)
            . '&email=' . urlencode($notifiable->email);

        $hotel = config('app.name', 'Hotel Management System');

        return (new MailMessage)
            ->subject("Reset your {$hotel} Admin password")
            ->greeting('Hello ' . $notifiable->name . ',')
            ->line('You are receiving this email because we received a password reset request for your administrator account.')
            ->action('Reset Password', $url)
            ->line('This password reset link will expire in 60 minutes.')
            ->line('If you did not request a password reset, no further action is required.');
    }
}
