<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>بطاقة عضوية خبير — {{ $fullName }}</title>
    <style>
        @page {
            margin: 6mm;
            background-color: #eef1f6;
        }

        body {
            font-family: 'cairo', 'ibmplexsansarabic', sans-serif;
            direction: rtl;
            color: #1a1e29;
            margin: 0;
            padding: 0;
        }

        .card {
            background-color: #f3f5f9;
            border: 1.5px solid #d7dde7;
            border-radius: 14px;
            padding: 14px 16px 14px;
        }

        .top-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 6px;
        }

        .logo-cell {
            width: 48px;
            text-align: left;
            vertical-align: top;
        }

        .brand-cell {
            text-align: center;
            vertical-align: middle;
            padding-top: 6px;
        }

        .brand-domain {
            font-size: 16px;
            font-weight: bold;
            color: #1f2430;
        }

        .brand-accent {
            color: #f97316;
            font-weight: bold;
        }

        .brand-tagline {
            font-size: 12px;
            font-weight: bold;
            color: #374151;
            margin-top: 2px;
        }

        .avatar-box {
            text-align: center;
            margin: 8px 0 8px;
        }

        .avatar-img {
            width: 96px;
            height: 96px;
            border-radius: 48px;
            border: 3.5px solid #f97316;
            background-color: #ffffff;
        }

        .role-wrap {
            text-align: center;
            margin: 6px 0 8px;
        }

        .role-pill {
            display: inline-block;
            background-color: #f97316;
            color: #ffffff;
            font-size: 15px;
            font-weight: bold;
            padding: 4px 24px;
            border-radius: 18px;
        }

        .name-wrap {
            text-align: center;
            margin: 4px 0 6px;
        }

        .name-pill {
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            padding: 6px 16px;
            font-size: 19px;
            font-weight: bold;
            color: #0e63a8;
        }

        .subtitle {
            text-align: center;
            font-size: 11px;
            font-weight: bold;
            color: #4b5563;
            margin-bottom: 12px;
        }

        .info-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px;
            margin-bottom: 10px;
        }

        .info-cell {
            width: 50%;
            background-color: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 7px 9px;
            vertical-align: middle;
        }

        .info-label {
            font-size: 9.5px;
            color: #6b7280;
            font-weight: bold;
        }

        .info-value {
            font-size: 12px;
            color: #111827;
            font-weight: bold;
            margin-top: 2px;
        }

        .bottom-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 6px;
            border-top: 1px solid #dde3ec;
            padding-top: 8px;
        }

        .qr-cell {
            width: 82px;
            text-align: center;
            vertical-align: middle;
            padding-top: 8px;
        }

        .qr-img {
            width: 72px;
            height: 72px;
            border: 2px solid #f97316;
            border-radius: 8px;
            background-color: #ffffff;
            padding: 3px;
        }

        .caption-cell {
            text-align: right;
            vertical-align: middle;
            padding: 8px 10px 0;
        }

        .caption-title {
            font-size: 11px;
            font-weight: bold;
            color: #1f2937;
        }

        .caption-sub {
            font-size: 9.5px;
            color: #4b5563;
            margin-top: 2px;
        }

        .validity {
            text-align: center;
            font-size: 8.5px;
            color: #4b5563;
            margin-top: 8px;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="card">
        <table class="top-table">
            <tr>
                <td class="brand-cell">
                    <div class="brand-domain">
                        <span class="brand-accent">——</span> Thmmn.net <span class="brand-accent">——</span>
                    </div>
                    <div class="brand-tagline">تطبيق التثمين للسلع المستخدمة</div>
                </td>
                <td class="logo-cell">
                    @if(!empty($logoDataUri))
                        <img src="{{ $logoDataUri }}" width="42" alt="ثمّن">
                    @endif
                </td>
            </tr>
        </table>

        <div class="avatar-box">
            @if(!empty($avatarDataUri))
                <img src="{{ $avatarDataUri }}" class="avatar-img" alt="{{ $fullName }}">
            @endif
        </div>

        <div class="role-wrap">
            <span class="role-pill">خبير متعاون</span>
        </div>

        <div class="name-wrap">
            <div class="name-pill">{{ $fullName }}</div>
        </div>

        <div class="subtitle">
            <span class="brand-accent">——</span> خبير متعاون مع التطبيق <span class="brand-accent">——</span>
        </div>

        <table class="info-table">
            <tr>
                <td class="info-cell">
                    <div class="info-label">رقم العضوية</div>
                    <div class="info-value">{{ $membershipNumber }}</div>
                </td>
                <td class="info-cell">
                    <div class="info-label">المدينة</div>
                    <div class="info-value">{{ $city }}</div>
                </td>
            </tr>
            <tr>
                <td class="info-cell">
                    <div class="info-label">التخصص</div>
                    <div class="info-value">{{ $specialty }}</div>
                </td>
                <td class="info-cell">
                    <div class="info-label">تاريخ الانضمام</div>
                    <div class="info-value">{{ $joinDate }}</div>
                </td>
            </tr>
        </table>

        <table class="bottom-table">
            <tr>
                <td class="caption-cell">
                    <div class="caption-title">لزيارة صفحتك :</div>
                    <div class="caption-sub">عبر رمز الاستجابة السريعة (QR)</div>
                    <div class="caption-sub" style="margin-top:4px; color:#ea580c; font-weight:bold;">
                        تطبيق ثمّن — App Store &amp; Google Play
                    </div>
                </td>
                <td class="qr-cell">
                    @if(!empty($qrDataUri))
                        <img src="{{ $qrDataUri }}" class="qr-img" alt="QR">
                    @endif
                </td>
            </tr>
        </table>

        <div class="validity">
            صالحة لمدة عام &nbsp;•&nbsp; تخضع لسياسة الشروط والأحكام
        </div>
    </div>
</body>
</html>
