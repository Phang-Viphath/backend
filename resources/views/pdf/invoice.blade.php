<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Official Invoice #{{ $reservation->id }} - {{ $hotelName }}</title>
    <style>
        @page {
            margin: 12mm 15mm;
            size: a4 portrait;
        }
        body {
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            color: #0f172a;
            font-size: 11px;
            line-height: 1.4;
            margin: 0;
            padding: 0;
            background-color: #ffffff;
        }
        .invoice-card {
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            overflow: hidden;
            background: #ffffff;
        }
        .top-banner {
            background: #047857;
            padding: 22px 26px;
            color: #ffffff;
        }
        .banner-table {
            width: 100%;
            border-collapse: collapse;
        }
        .banner-table td {
            vertical-align: middle;
        }
        .hotel-brand-title {
            font-size: 22px;
            font-weight: bold;
            color: #ffffff;
            margin: 0 0 2px 0;
            letter-spacing: 0.3px;
        }
        .hotel-brand-sub {
            font-size: 11px;
            color: #d1fae5;
            margin: 0;
        }
        .inv-doc-type {
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            color: #a7f3d0;
            text-align: right;
            margin: 0 0 2px 0;
        }
        .inv-number {
            font-size: 24px;
            font-weight: 800;
            color: #ffffff;
            text-align: right;
            margin: 0;
        }
        .body-container {
            padding: 24px 26px;
        }
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .info-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 14px 18px;
            vertical-align: top;
        }
        .info-box-title {
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #64748b;
            margin-bottom: 8px;
        }
        .guest-name {
            font-size: 15px;
            font-weight: bold;
            color: #0f172a;
            margin-bottom: 4px;
        }
        .meta-row {
            font-size: 11px;
            margin-top: 4px;
            color: #64748b;
        }
        .meta-row strong {
            color: #0f172a;
        }
        .status-pill {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 999px;
            font-size: 9px;
            font-weight: 800;
            letter-spacing: 0.5px;
            text-transform: uppercase;
        }
        .status-pill.confirmed, .status-pill.paid {
            background-color: #dcfce7;
            color: #166534;
            border: 1px solid #bbf7d0;
        }
        .status-pill.checked-in {
            background-color: #dbeafe;
            color: #1e40af;
            border: 1px solid #bfdbfe;
        }
        .status-pill.pending {
            background-color: #fef9c3;
            color: #854d0e;
            border: 1px solid #fef08a;
        }
        .status-pill.checked-out {
            background-color: #e0e7ff;
            color: #3730a3;
            border: 1px solid #c7d2fe;
        }
        .status-pill.cancelled {
            background-color: #fee2e2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        .stay-ribbon-table {
            width: 100%;
            border-collapse: collapse;
            background-color: #f0fdf4;
            border: 1px solid #bbf7d0;
            border-radius: 12px;
            margin-bottom: 20px;
        }
        .stay-ribbon-table td {
            width: 33.33%;
            padding: 12px 14px;
            text-align: center;
            vertical-align: middle;
        }
        .stay-border-right {
            border-right: 1px solid #d1fae5;
        }
        .stay-title {
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            color: #047857;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }
        .stay-main {
            font-size: 13px;
            font-weight: bold;
            color: #064e3b;
        }
        .stay-sub {
            font-size: 10px;
            color: #059669;
            margin-top: 2px;
        }
        .charges-table {
            width: 100%;
            border-collapse: collapse;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
            margin-bottom: 20px;
        }
        .charges-table th {
            background-color: #f8fafc;
            padding: 12px 16px;
            font-size: 9px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #475569;
            border-bottom: 1px solid #e2e8f0;
            text-align: left;
        }
        .charges-table td {
            padding: 14px 16px;
            font-size: 11px;
            color: #0f172a;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: middle;
        }
        .charges-table tr:last-child td {
            border-bottom: none;
        }
        .text-center { text-align: center !important; }
        .text-right { text-align: right !important; }
        
        .bottom-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
        }
        .bottom-table td {
            vertical-align: top;
        }
        .policy-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px 18px;
            font-size: 10px;
            color: #64748b;
            line-height: 1.5;
        }
        .policy-box strong {
            display: block;
            font-size: 11px;
            color: #0f172a;
            margin-bottom: 6px;
        }
        .totals-box {
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 16px 18px;
        }
        .totals-table {
            width: 100%;
            border-collapse: collapse;
        }
        .totals-table td {
            padding: 5px 0;
            font-size: 11px;
            color: #475569;
        }
        .grand-row td {
            border-top: 2px solid #0f172a;
            padding-top: 10px;
            font-size: 13px;
            font-weight: bold;
            color: #047857;
        }
        .grand-amount {
            font-size: 16px;
            font-weight: 800;
            color: #047857;
            text-align: right;
        }
        .footer-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 28px;
            padding-top: 14px;
            border-top: 1px dashed #cbd5e1;
        }
        .footer-table td {
            vertical-align: bottom;
            font-size: 10px;
            color: #64748b;
        }
        .signature-line {
            width: 180px;
            border-top: 1px solid #94a3b8;
            text-align: center;
            padding-top: 4px;
            font-size: 9px;
            color: #475569;
            float: right;
        }
    </style>
</head>
<body>
    <div class="invoice-card">
        <!-- Top Banner -->
        <div class="top-banner">
            <table class="banner-table">
                <tr>
                    <td style="width: 50px;">
                        @if(!empty($logoBase64))
                            <img src="{{ $logoBase64 }}" style="width: 44px; height: 44px; display: block;" alt="Hotel Logo">
                        @else
                            <div style="width: 44px; height: 44px; background: rgba(255, 255, 255, 0.18); border-radius: 10px;"></div>
                        @endif
                    </td>
                    <td style="padding-left: 12px;">
                        <div class="hotel-brand-title">{{ $hotelName }}</div>
                        <div class="hotel-brand-sub">{{ $hotelAddress }}</div>
                    </td>
                    <td style="text-align: right;">
                        <div class="inv-doc-type">OFFICIAL INVOICE</div>
                        <div class="inv-number">#{{ $reservation->id }}</div>
                    </td>
                </tr>
            </table>
        </div>

        <div class="body-container">
            <!-- Billed To & Invoice Details -->
            <table class="info-table">
                <tr>
                    <td class="info-box" style="width: 48%;">
                        <div class="info-box-title">BILLED TO (GUEST DETAILS)</div>
                        <div class="guest-name">{{ $guest->name ?? 'Valued Guest' }}</div>
                        @if(!empty($guest->email))
                            <div class="meta-row">Email: <strong>{{ $guest->email }}</strong></div>
                        @endif
                        @if(!empty($guest->phone))
                            <div class="meta-row">Phone: <strong>{{ $guest->phone }}</strong></div>
                        @endif
                        <div class="meta-row">Guest ID: <strong>#{{ $guest->id ?? '-' }}</strong></div>
                    </td>
                    <td style="width: 4%;"></td>
                    <td class="info-box" style="width: 48%;">
                        <div class="info-box-title">INVOICE DETAILS</div>
                        <div class="meta-row">Date Issued: <strong>{{ $issuedDate }}</strong></div>
                        <div class="meta-row">Reservation ID: <strong>#{{ $reservation->id }}</strong></div>
                        <div class="meta-row" style="margin-top: 6px;">
                            Payment Status: &nbsp;
                            @php
                                $statusSlug = strtolower(str_replace(' ', '-', $reservation->status ?? 'confirmed'));
                            @endphp
                            <span class="status-pill {{ $statusSlug }}">
                                {{ strtoupper($reservation->status ?? 'CONFIRMED') }}
                            </span>
                        </div>
                    </td>
                </tr>
            </table>

            <!-- Stay Ribbon -->
            <table class="stay-ribbon-table">
                <tr>
                    <td class="stay-border-right">
                        <div class="stay-title">CHECK-IN</div>
                        <div class="stay-main">{{ $checkInDate }}</div>
                        <div class="stay-sub">Time: {{ $checkInTime }}</div>
                    </td>
                    <td class="stay-border-right">
                        <div class="stay-title">CHECK-OUT</div>
                        <div class="stay-main">{{ $checkOutDate }}</div>
                        <div class="stay-sub">Time: {{ $checkOutTime }}</div>
                    </td>
                    <td>
                        <div class="stay-title">DURATION</div>
                        <div class="stay-main">{{ $nights }} {{ $nights > 1 ? 'Nights' : 'Night' }}</div>
                        <div class="stay-sub">Room {{ $room->number ?? '-' }}</div>
                    </td>
                </tr>
            </table>

            <!-- Charges Table -->
            <table class="charges-table">
                <thead>
                    <tr>
                        <th style="width: 44%;">DESCRIPTION</th>
                        <th class="text-center" style="width: 14%;">ROOM #</th>
                        <th class="text-center" style="width: 12%;">NIGHTS</th>
                        <th class="text-right" style="width: 15%;">RATE / NIGHT</th>
                        <th class="text-right" style="width: 15%;">TOTAL</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>
                            <strong>{{ $room->type ?? 'Standard' }}</strong>
                            <div style="font-size: 10px; color: #64748b; margin-top: 2px;">
                                Stay from {{ $checkInDate }} to {{ $checkOutDate }}
                            </div>
                        </td>
                        <td class="text-center"><strong>{{ $room->number ?? '-' }}</strong></td>
                        <td class="text-center">{{ $nights }}</td>
                        <td class="text-right">${{ number_format($roomRate, 2) }}</td>
                        <td class="text-right"><strong>${{ number_format($roomSubtotal, 2) }}</strong></td>
                    </tr>
                    @if(!empty($addOns) && is_array($addOns))
                        @foreach($addOns as $addon)
                            <tr>
                                <td>
                                    <strong>{{ $addon['name'] ?? 'Extra Service' }}</strong>
                                </td>
                                <td class="text-center">-</td>
                                <td class="text-center">{{ $addon['qty'] ?? 1 }}</td>
                                <td class="text-right">${{ number_format((float)($addon['price'] ?? 0), 2) }}</td>
                                <td class="text-right"><strong>${{ number_format(((float)($addon['price'] ?? 0)) * max(1, (int)($addon['qty'] ?? 1)), 2) }}</strong></td>
                            </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>

            <!-- Bottom Summary & Policy -->
            <table class="bottom-table">
                <tr>
                    <td style="width: 52%; padding-right: 14px;">
                        <div class="policy-box">
                            <strong>Hotel Notice & Policies</strong>
                            Check-in begins at {{ $checkInTime }} and Check-out is until {{ $checkOutTime }}. Thank you for choosing {{ $hotelName }}. We hope you had a wonderful stay!
                            <div style="margin-top: 8px; font-weight: bold; color: #047857;">
                                Inquiries: {{ $hotelPhone }} | {{ $hotelEmail }}
                            </div>
                        </div>
                    </td>
                    <td style="width: 48%;">
                        <div class="totals-box">
                            <table class="totals-table">
                                <tr>
                                    <td>Room Charges</td>
                                    <td class="text-right">${{ number_format($roomSubtotal, 2) }}</td>
                                </tr>
                                @if(!empty($addOns) && is_array($addOns))
                                    <tr>
                                        <td>Extra Services / Add-ons</td>
                                        <td class="text-right">${{ number_format($addOnsTotal, 2) }}</td>
                                    </tr>
                                @endif
                                @if(!empty($loyaltyDiscount) && $loyaltyDiscount > 0)
                                    <tr style="color: #b45309;">
                                        <td>VIP Loyalty Discount ({{ $loyaltyTier ?? 'VIP' }})</td>
                                        <td class="text-right">-${{ number_format($loyaltyDiscount, 2) }}</td>
                                    </tr>
                                @endif
                                @if($discount > 0)
                                    <tr style="color: #16a34a;">
                                        <td>Promo Discount ({{ $reservation->coupon_code ?? 'COUPON' }})</td>
                                        <td class="text-right">-${{ number_format($discount, 2) }}</td>
                                    </tr>
                                @endif
                                <tr>
                                    <td>Taxes & Fees</td>
                                    <td class="text-right">Included</td>
                                </tr>
                                <tr class="grand-row">
                                    <td>Total Balance ({{ $currency }})</td>
                                    <td class="grand-amount">${{ number_format((float)$reservation->total, 2) }}</td>
                                </tr>
                            </table>
                        </div>
                    </td>
                </tr>
            </table>

            <!-- Footer -->
            <table class="footer-table">
                <tr>
                    <td style="width: 60%;">
                        <p style="margin: 0 0 2px 0;">Thank you for your visit to <strong>{{ $hotelName }}</strong>.</p>
                        <p style="margin: 0; font-size: 9px; color: #94a3b8;">This is a computer-generated official receipt.</p>
                    </td>
                    <td style="width: 40%;">
                        <div class="signature-line">Authorized Signatory</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>
</body>
</html>
