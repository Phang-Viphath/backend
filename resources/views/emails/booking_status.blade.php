<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} - {{ $hotelName }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f1f5f9; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; color: #1e293b; line-height: 1.5;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f1f5f9; padding: 30px 10px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width: 600px; background-color: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06); border: 1px solid #e2e8f0;">
                    
                    <!-- Header -->
                    <tr>
                        <td style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); padding: 28px 30px; text-align: center;">
                            <h1 style="margin: 0; font-size: 24px; font-weight: 800; color: #ffffff;">
                                {{ $hotelName }}
                            </h1>
                            <p style="margin: 4px 0 0; font-size: 13px; color: #94a3b8;">
                                Krong Battambang, Kingdom of Cambodia
                            </p>
                        </td>
                    </tr>

                    <!-- Status Banner -->
                    <tr>
                        <td style="background-color: {{ $statusColor ?? '#f8fafc' }}; border-bottom: 1px solid #e2e8f0; padding: 16px 30px; text-align: center;">
                            <span style="font-size: 14px; font-weight: 700; color: {{ $statusTextColor ?? '#0f172a' }};">
                                {{ $statusBadge ?? $title }}
                            </span>
                        </td>
                    </tr>

                    <!-- Content -->
                    <tr>
                        <td style="padding: 28px 30px 15px;">
                            <p style="margin: 0 0 12px; font-size: 16px; color: #1e293b;">
                                Dear <strong>{{ $guest->name ?? 'Valued Guest' }}</strong>,
                            </p>
                            <p style="margin: 0 0 16px; font-size: 14px; color: #475569; line-height: 1.6;">
                                {{ $messageText }}
                            </p>

                            <!-- Reservation Info Summary Box -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; margin: 15px 0; overflow: hidden;">
                                <tr>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b;">Reservation ID</td>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #e2e8f0; font-size: 13px; font-weight: 700; color: #0f172a;">#RE-{{ $reservation->id }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b;">Room</td>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #e2e8f0; font-size: 13px; font-weight: 600; color: #0f172a;">Room #{{ $room->number ?? '-' }} ({{ $room->type ?? 'Room' }})</td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b;">Dates</td>
                                    <td style="padding: 10px 16px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #0f172a;">{{ $checkInDate }} &rarr; {{ $checkOutDate }}</td>
                                </tr>
                                <tr>
                                    <td style="padding: 10px 16px; font-size: 13px; color: #64748b;">Total</td>
                                    <td style="padding: 10px 16px; font-size: 13px; font-weight: 700; color: #0f172a;">${{ number_format((float)$reservation->total, 2) }} USD</td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    @if(!empty($actionUrl))
                    <tr>
                        <td style="padding: 10px 30px 24px; text-align: center;">
                            <a href="{{ $actionUrl }}" target="_blank" style="display: inline-block; background-color: #0f172a; color: #ffffff; text-decoration: none; font-size: 14px; font-weight: 600; padding: 12px 28px; border-radius: 10px;">
                                {{ $actionText ?? 'View My Bookings' }}
                            </a>
                        </td>
                    </tr>
                    @endif

                    <!-- Footer -->
                    <tr>
                        <td style="padding: 20px 30px; text-align: center; font-size: 12px; color: #94a3b8; border-top: 1px solid #e2e8f0;">
                            &copy; {{ date('Y') }} {{ $hotelName }}. All rights reserved.
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
