<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Receipt - {{ $hotelName }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f1f5f9; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; color: #1e293b; line-height: 1.5;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f1f5f9; padding: 30px 10px;">
        <tr>
            <td align="center">
                <!-- Main Container -->
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width: 620px; background-color: #ffffff; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 20px rgba(0,0,0,0.06); border: 1px solid #e2e8f0;">
                    
                    <!-- Header Banner -->
                    <tr>
                        <td style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); padding: 32px 30px; text-align: center;">
                            <h1 style="margin: 0; font-size: 26px; font-weight: 800; color: #ffffff; letter-spacing: -0.5px;">
                                {{ $hotelName }}
                            </h1>
                            <p style="margin: 6px 0 0; font-size: 14px; color: #94a3b8;">
                                Krong Battambang, Kingdom of Cambodia
                            </p>
                        </td>
                    </tr>

                    <!-- Status Banner -->
                    <tr>
                        <td style="background-color: {{ !empty($isPending) ? '#fffbeb' : '#ecfdf5' }}; border-bottom: 1px solid {{ !empty($isPending) ? '#fde68a' : '#a7f3d0' }}; padding: 16px 30px; text-align: center;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td align="center">
                                        @if(!empty($isPending))
                                        <span style="display: inline-block; background-color: #d97706; color: #ffffff; font-size: 12px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; padding: 5px 14px; border-radius: 9999px; margin-bottom: 4px;">
                                            &#9203; BOOKING RECEIVED / បានទទួលការកក់
                                        </span>
                                        <div style="font-size: 15px; font-weight: 600; color: #92400e; margin-top: 4px;">
                                            Reservation Confirmation & Payment Voucher
                                        </div>
                                        @else
                                        <span style="display: inline-block; background-color: #059669; color: #ffffff; font-size: 12px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase; padding: 5px 14px; border-radius: 9999px; margin-bottom: 4px;">
                                            &#10003; PAYMENT CONFIRMED / បានទូទាត់ជោគជ័យ
                                        </span>
                                        <div style="font-size: 15px; font-weight: 600; color: #065f46; margin-top: 4px;">
                                            Official Booking Receipt & Confirmation Voucher
                                        </div>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Greeting & Intro -->
                    <tr>
                        <td style="padding: 28px 30px 10px;">
                            <p style="margin: 0 0 10px; font-size: 16px; color: #1e293b;">
                                Dear <strong>{{ $guest->name ?? 'Valued Guest' }}</strong>,
                            </p>
                            <p style="margin: 0 0 14px; font-size: 14px; color: #475569; line-height: 1.6;">
                                Thank you for choosing <strong>{{ $hotelName }}</strong>! Your payment has been successfully received, and your room reservation is officially confirmed. Below is your detailed payment receipt and booking voucher.
                            </p>

                            @if(!empty($hasPdfAttachment))
                            <div style="background-color: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 10px; padding: 12px 16px; margin: 12px 0 6px; font-size: 13px; color: #166534;">
                                <strong>📎 Official PDF Invoice Attached / មានភ្ជាប់វិក្កយបត្រជា PDF:</strong><br>
                                We have attached your official PDF invoice (<strong>Invoice-#{{ $reservation->id }}.pdf</strong>) to this email for your convenience.
                            </div>
                            @endif
                        </td>
                    </tr>

                    <!-- Receipt Metadata Box -->
                    <tr>
                        <td style="padding: 15px 30px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px;">
                                <tr>
                                    <td width="50%" style="padding: 6px 12px; vertical-align: top;">
                                        <div style="font-size: 11px; font-weight: 600; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px;">Receipt No. / លេខបង្កាន់ដៃ</div>
                                        <div style="font-size: 15px; font-weight: 700; color: #0f172a; margin-top: 2px;">#REC-{{ str_pad($reservation->id, 5, '0', STR_PAD_LEFT) }}</div>
                                    </td>
                                    <td width="50%" style="padding: 6px 12px; vertical-align: top;">
                                        <div style="font-size: 11px; font-weight: 600; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px;">Payment Date / កាលបរិច្ឆេទ</div>
                                        <div style="font-size: 14px; font-weight: 600; color: #0f172a; margin-top: 2px;">{{ $issuedDate }}</div>
                                    </td>
                                </tr>
                                <tr>
                                    <td width="50%" style="padding: 6px 12px; vertical-align: top;">
                                        <div style="font-size: 11px; font-weight: 600; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px;">Payment Method / មធ្យោបាយ</div>
                                        <div style="font-size: 14px; font-weight: 600; color: #0f172a; margin-top: 2px;">{{ $paymentMethod }}</div>
                                    </td>
                                    <td width="50%" style="padding: 6px 12px; vertical-align: top;">
                                        <div style="font-size: 11px; font-weight: 600; text-transform: uppercase; color: #64748b; letter-spacing: 0.5px;">Booking Status / ស្ថានភាព</div>
                                        <div style="font-size: 14px; font-weight: 700; color: #059669; margin-top: 2px;">{{ $reservation->status }}</div>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Reservation & Stay Details -->
                    <tr>
                        <td style="padding: 10px 30px;">
                            <h2 style="margin: 0 0 12px; font-size: 15px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #334155;">
                                🏨 Stay Information / ព័ត៌មានការស្នាក់នៅ
                            </h2>
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden;">
                                <tr style="background-color: #f8fafc;">
                                    <td style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b; width: 35%;">Room / បន្ទប់</td>
                                    <td style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 14px; font-weight: 700; color: #0f172a;">
                                        Room #{{ $room->number ?? '-' }} ({{ $room->type ?? 'Standard' }})
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b;">Check-In / ថ្ងៃចូល</td>
                                    <td style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 14px; font-weight: 600; color: #0f172a;">
                                        {{ $checkInDate }} <span style="color: #64748b; font-weight: normal;">(From 02:00 PM)</span>
                                    </td>
                                </tr>
                                <tr style="background-color: #f8fafc;">
                                    <td style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 13px; color: #64748b;">Check-Out / ថ្ងៃចេញ</td>
                                    <td style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 14px; font-weight: 600; color: #0f172a;">
                                        {{ $checkOutDate }} <span style="color: #64748b; font-weight: normal;">(Until 12:00 PM)</span>
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding: 12px 16px; font-size: 13px; color: #64748b;">Duration / រយៈពេលស្នាក់នៅ</td>
                                    <td style="padding: 12px 16px; font-size: 14px; font-weight: 600; color: #0f172a;">
                                        {{ $nights }} {{ $nights > 1 ? 'Nights' : 'Night' }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Itemized Price Breakdown Table -->
                    <tr>
                        <td style="padding: 15px 30px;">
                            <h2 style="margin: 0 0 12px; font-size: 15px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: #334155;">
                                🧾 Payment Summary / តារាងទូទាត់ប្រាក់
                            </h2>
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden;">
                                <thead>
                                    <tr style="background-color: #0f172a; color: #ffffff;">
                                        <th align="left" style="padding: 12px 16px; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">Item / Description</th>
                                        <th align="center" style="padding: 12px 16px; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">Qty</th>
                                        <th align="right" style="padding: 12px 16px; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px;">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 14px; color: #1e293b;">
                                            <strong>Room #{{ $room->number ?? '-' }} ({{ $room->type ?? 'Room' }})</strong>
                                            <div style="font-size: 12px; color: #64748b;">${{ number_format($roomRate, 2) }} per night</div>
                                        </td>
                                        <td align="center" style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 14px; color: #475569;">
                                            {{ $nights }} night{{ $nights > 1 ? 's' : '' }}
                                        </td>
                                        <td align="right" style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 14px; font-weight: 600; color: #0f172a;">
                                            ${{ number_format($roomSubtotal, 2) }}
                                        </td>
                                    </tr>

                                    @if(!empty($addOns) && is_array($addOns))
                                        @foreach($addOns as $addon)
                                            <tr>
                                                <td style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 14px; color: #1e293b;">
                                                    <strong>{{ $addon['name'] ?? 'Extra Service' }}</strong>
                                                    <div style="font-size: 12px; color: #64748b;">${{ number_format((float)($addon['price'] ?? 0), 2) }} each</div>
                                                </td>
                                                <td align="center" style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 14px; color: #475569;">
                                                    {{ $addon['qty'] ?? 1 }}
                                                </td>
                                                <td align="right" style="padding: 12px 16px; border-bottom: 1px solid #e2e8f0; font-size: 14px; font-weight: 600; color: #0f172a;">
                                                    ${{ number_format(((float)($addon['price'] ?? 0)) * max(1, (int)($addon['qty'] ?? 1)), 2) }}
                                                </td>
                                            </tr>
                                        @endforeach
                                    @endif

                                    <!-- Subtotal -->
                                    <tr style="background-color: #f8fafc;">
                                        <td colspan="2" align="right" style="padding: 10px 16px; font-size: 13px; color: #64748b; border-bottom: 1px solid #e2e8f0;">
                                            Subtotal / សរុបបឋម:
                                        </td>
                                        <td align="right" style="padding: 10px 16px; font-size: 13px; font-weight: 600; color: #334155; border-bottom: 1px solid #e2e8f0;">
                                            ${{ number_format($subtotal, 2) }}
                                        </td>
                                    </tr>

                                    <!-- Loyalty Tier Discount if applied -->
                                    @if(!empty($loyaltyDiscount) && $loyaltyDiscount > 0)
                                        <tr style="background-color: #fefce8;">
                                            <td colspan="2" align="right" style="padding: 10px 16px; font-size: 13px; color: #854d0e; border-bottom: 1px solid #e2e8f0;">
                                                VIP Loyalty Discount ({{ $loyaltyTier ?? 'VIP' }}):
                                            </td>
                                            <td align="right" style="padding: 10px 16px; font-size: 13px; font-weight: 700; color: #d97706; border-bottom: 1px solid #e2e8f0;">
                                                -${{ number_format($loyaltyDiscount, 2) }}
                                            </td>
                                        </tr>
                                    @endif

                                    <!-- Coupon Discount if applied -->
                                    @if($discount > 0)
                                        <tr style="background-color: #f0fdf4;">
                                            <td colspan="2" align="right" style="padding: 10px 16px; font-size: 13px; color: #15803d; border-bottom: 1px solid #e2e8f0;">
                                                Promo Discount ({{ $reservation->coupon_code ?? 'COUPON' }}):
                                            </td>
                                            <td align="right" style="padding: 10px 16px; font-size: 13px; font-weight: 700; color: #16a34a; border-bottom: 1px solid #e2e8f0;">
                                                -${{ number_format($discount, 2) }}
                                            </td>
                                        </tr>
                                    @endif

                                    <!-- Total Paid Row -->
                                    <tr style="background-color: #0f172a; color: #ffffff;">
                                        <td colspan="2" align="right" style="padding: 14px 16px; font-size: 15px; font-weight: 700; text-transform: uppercase;">
                                            Total Paid / បានទូទាត់សរុប:
                                        </td>
                                        <td align="right" style="padding: 14px 16px; font-size: 18px; font-weight: 800; color: #4ade80;">
                                            ${{ number_format((float)$reservation->total, 2) }} USD
                                            <div style="font-size: 11px; font-weight: normal; color: #94a3b8; margin-top: 2px;">
                                                ≈ ៛{{ number_format((float)$reservation->total * 4100) }} KHR
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </td>
                    </tr>

                    <!-- Check-in Notice & Instructions -->
                    <tr>
                        <td style="padding: 10px 30px;">
                            <div style="background-color: #fefce8; border: 1px solid #fef08a; border-radius: 12px; padding: 16px;">
                                <div style="font-size: 13px; font-weight: 700; color: #854d0e; margin-bottom: 6px;">
                                    📌 Important Check-in Instructions / សេចក្តីណែនាំ
                                </div>
                                <ul style="margin: 0; padding-left: 20px; font-size: 13px; color: #713f12; line-height: 1.6;">
                                    <li>Standard Check-in is available from <strong>{{ $checkInTime ?? '14:00' }}</strong> onwards.</li>
                                    <li>Please present a valid Passport or National ID along with your Receipt / Booking ID (<strong>#REC-{{ str_pad($reservation->id, 5, '0', STR_PAD_LEFT) }}</strong>) at the reception counter.</li>
                                    <li>Standard Check-out time is prior to <strong>{{ $checkOutTime ?? '12:00' }}</strong> on your departure day.</li>
                                    <li>Our front desk team is ready to serve you 24/7.</li>
                                </ul>
                            </div>
                        </td>
                    </tr>

                    <!-- Divider -->
                    <tr>
                        <td style="padding: 0 30px;">
                            <div style="border-top: 1px solid #e2e8f0;"></div>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="padding: 24px 30px; text-align: center; font-size: 12px; color: #64748b; line-height: 1.6;">
                            <p style="margin: 0 0 6px; font-weight: 600; color: #334155;">
                                {{ $hotelName }} &bull; Hotel Management & Hospitality
                            </p>
                            <p style="margin: 0 0 6px;">
                                Phone: {{ $hotelPhone ?? '+855 23 999 888' }} &bull; Email: {{ $hotelEmail ?? 'support@battambanghotel.com' }}
                            </p>
                            <p style="margin: 0; color: #94a3b8; font-size: 11px;">
                                &copy; {{ date('Y') }} {{ $hotelName }}. All rights reserved. This is an automated booking confirmation & receipt.
                            </p>
                        </td>
                    </tr>

                </table>
            </td>
        </tr>
    </table>
</body>
</html>
