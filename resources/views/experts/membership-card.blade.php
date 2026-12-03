<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>بطاقة عضوية خبير — {{ $user->first_name }} {{ $user->last_name }} | ثمّن</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Cairo', Tahoma, Arial, sans-serif;
            background: #eef1f5;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-start;
            padding: 24px 16px 48px;
            color: #1a1e29;
        }

        /* Toolbar */
        .card-toolbar {
            width: 100%;
            max-width: 460px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            justify-content: center;
            margin-bottom: 18px;
        }

        .tool-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 15px;
            border-radius: 10px;
            font-family: inherit;
            font-size: 13px;
            font-weight: 700;
            border: none;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s ease;
        }

        .tool-btn-primary {
            background: linear-gradient(135deg, #ff7a00, #ea580c);
            color: #fff;
            box-shadow: 0 4px 14px rgba(234, 88, 12, 0.3);
        }

        .tool-btn-primary:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(234, 88, 12, 0.4);
        }

        .tool-btn-dark {
            background: #1f2430;
            color: #fff;
        }

        .tool-btn-dark:hover {
            background: #11141c;
        }

        .tool-btn-light {
            background: #fff;
            color: #1f2430;
            border: 1px solid #d5dbe4;
        }

        .tool-btn-light:hover {
            background: #f8f9fb;
        }

        .alert-toast {
            width: 100%;
            max-width: 460px;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
            padding: 10px 14px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 700;
            text-align: center;
            margin-bottom: 14px;
        }

        /* ===== MEMBERSHIP CARD ===== */
        .membership-card {
            width: 440px;
            max-width: 100%;
            background: radial-gradient(circle at 50% 24%, #ffffff 0%, #eff2f6 48%, #d7dde6 100%);
            border-radius: 26px;
            padding: 26px 26px 22px;
            position: relative;
            overflow: hidden;
            box-shadow: 0 22px 55px rgba(15, 23, 42, 0.16), inset 0 1px 0 rgba(255, 255, 255, 0.9);
            border: 1px solid rgba(255, 255, 255, 0.85);
        }

        /* Subtle metallic gloss overlay */
        .membership-card::before {
            content: "";
            position: absolute;
            top: -120px;
            left: -80px;
            width: 340px;
            height: 340px;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.7) 0%, rgba(255, 255, 255, 0) 70%);
            pointer-events: none;
        }

        .card-content {
            position: relative;
            z-index: 2;
        }

        /* Header Row */
        .card-top-logo {
            position: absolute;
            top: 0;
            left: 0;
        }

        .card-top-logo img {
            width: 54px;
            height: auto;
            display: block;
        }

        .card-header-brand {
            text-align: center;
            padding-top: 28px;
            margin-bottom: 16px;
        }

        .brand-domain-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            direction: ltr;
        }

        .brand-domain-line {
            width: 34px;
            height: 2.5px;
            background: linear-gradient(90deg, #f59e0b, #f97316);
            border-radius: 4px;
        }

        .brand-domain {
            font-size: 20px;
            font-weight: 800;
            color: #1f2430;
            letter-spacing: 0.3px;
        }

        .brand-tagline {
            font-size: 16px;
            font-weight: 700;
            color: #2b313e;
            margin-top: 2px;
        }

        /* Avatar Section */
        .avatar-wrapper {
            position: relative;
            width: 146px;
            height: 146px;
            margin: 10px auto 12px;
        }

        .avatar-ring {
            width: 146px;
            height: 146px;
            border-radius: 50%;
            padding: 5px;
            background: linear-gradient(145deg, #ffffff 0%, #f97316 100%);
            box-shadow: 0 10px 26px rgba(15, 23, 42, 0.14);
        }

        .avatar-inner {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            overflow: hidden;
            background: #ffffff;
            border: 3px solid #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .avatar-inner img {
            width: 100%;
            height: 100%;
            display: block;
        }

        .verified-seal {
            position: absolute;
            bottom: 2px;
            left: 4px;
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            filter: drop-shadow(0 4px 8px rgba(234, 88, 12, 0.38));
        }

        /* Role Pill */
        .role-pill-wrap {
            text-align: center;
            margin-bottom: 10px;
        }

        .role-pill {
            display: inline-block;
            background: linear-gradient(180deg, #ff8a1d 0%, #ea580c 100%);
            color: #ffffff;
            font-size: 21px;
            font-weight: 800;
            padding: 4px 34px 6px;
            border-radius: 999px;
            box-shadow: 0 6px 16px rgba(234, 88, 12, 0.35), inset 0 1px 1px rgba(255, 255, 255, 0.35);
            letter-spacing: 0.2px;
        }

        /* Name Pill */
        .name-pill {
            background: linear-gradient(180deg, #ffffff 0%, #f3f5f8 100%);
            border-radius: 999px;
            padding: 7px 22px 9px;
            text-align: center;
            margin: 0 auto 10px;
            max-width: 340px;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.08), inset 0 1px 0 #ffffff;
            border: 1px solid rgba(255, 255, 255, 0.9);
        }

        .name-pill h1 {
            font-size: 25px;
            font-weight: 900;
            color: #0e63a8;
            line-height: 1.3;
        }

        /* Subtitle */
        .subtitle-row {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-bottom: 18px;
        }

        .subtitle-line {
            flex: 1;
            max-width: 72px;
            height: 2px;
            background: linear-gradient(90deg, rgba(245, 158, 11, 0.2), #f59e0b, rgba(245, 158, 11, 0.2));
        }

        .subtitle-text {
            font-size: 14px;
            font-weight: 700;
            color: #2b313e;
        }

        /* Info 2x2 Grid */
        .info-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 11px;
            margin-bottom: 20px;
        }

        .info-box {
            background: linear-gradient(180deg, #ffffff 0%, #f5f7fa 100%);
            border-radius: 15px;
            padding: 10px 12px;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 5px 14px rgba(15, 23, 42, 0.07), inset 0 1px 0 #ffffff;
            border: 1px solid rgba(255, 255, 255, 0.95);
        }

        .info-icon {
            width: 38px;
            height: 38px;
            border-radius: 11px;
            background: linear-gradient(145deg, #ff8f26, #ea580c);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
            flex-shrink: 0;
            box-shadow: 0 4px 10px rgba(234, 88, 12, 0.28);
        }

        .info-text {
            min-width: 0;
            flex: 1;
        }

        .info-label {
            font-size: 11.5px;
            font-weight: 700;
            color: #5b6475;
            line-height: 1.25;
        }

        .info-value {
            font-size: 14.5px;
            font-weight: 900;
            color: #161b26;
            line-height: 1.35;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* Bottom Section */
        .card-bottom {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 12px;
            padding-top: 4px;
        }

        .tag-store-col {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 8px;
            width: 118px;
            flex-shrink: 0;
        }

        .price-tag-badge {
            width: 68px;
            height: 68px;
            display: flex;
            align-items: center;
            justify-content: center;
            filter: drop-shadow(0 8px 14px rgba(234, 88, 12, 0.28));
        }

        .store-badges {
            display: flex;
            gap: 5px;
            justify-content: center;
            width: 100%;
        }

        .store-pill {
            background: #111827;
            color: #ffffff;
            border-radius: 6px;
            padding: 4px 6px;
            font-size: 8.5px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 3px;
            text-decoration: none;
            white-space: nowrap;
        }

        .qr-caption-col {
            flex: 1;
            text-align: right;
            padding-bottom: 18px;
            border-left: 2.5px solid #f59e0b;
            padding-left: 10px;
        }

        .qr-caption-title {
            font-size: 13px;
            font-weight: 800;
            color: #161b26;
        }

        .qr-caption-sub {
            font-size: 11px;
            font-weight: 600;
            color: #4b5563;
            line-height: 1.45;
        }

        .qr-col {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            flex-shrink: 0;
        }

        .qr-frame {
            position: relative;
            padding: 8px;
            background: #ffffff;
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.08);
        }

        /* 4 Orange Corner Brackets */
        .qr-frame::before,
        .qr-frame::after,
        .qr-corners::before,
        .qr-corners::after {
            content: "";
            position: absolute;
            width: 16px;
            height: 16px;
            border-color: #f97316;
            border-style: solid;
        }

        .qr-frame::before {
            top: -3px;
            right: -3px;
            border-width: 3px 3px 0 0;
            border-top-right-radius: 6px;
        }

        .qr-frame::after {
            top: -3px;
            left: -3px;
            border-width: 3px 0 0 3px;
            border-top-left-radius: 6px;
        }

        .qr-corners::before {
            bottom: -3px;
            right: -3px;
            border-width: 0 3px 3px 0;
            border-bottom-right-radius: 6px;
        }

        .qr-corners::after {
            bottom: -3px;
            left: -3px;
            border-width: 0 0 3px 3px;
            border-bottom-left-radius: 6px;
        }

        .qr-frame img {
            width: 82px;
            height: 82px;
            display: block;
        }

        .validity-note {
            font-size: 9.5px;
            font-weight: 700;
            color: #374151;
            text-align: center;
            line-height: 1.4;
        }

        @media print {
            body {
                background: #ffffff !important;
                padding: 0 !important;
            }
            .card-toolbar,
            .alert-toast {
                display: none !important;
            }
            .membership-card {
                box-shadow: none !important;
                margin: 0 auto !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }

        @media (max-width: 480px) {
            .membership-card {
                padding: 20px 16px 18px;
            }
            .name-pill h1 {
                font-size: 21px;
            }
            .info-grid {
                gap: 8px;
            }
            .info-box {
                padding: 8px 9px;
            }
            .info-value {
                font-size: 13px;
            }
        }
    </style>
</head>
<body>
    @php
        $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
        $membershipNumber = $user->membership_number ?: str_pad((string) $user->id, 6, '0', STR_PAD_LEFT);
        $city = $user->city ?: ($user->declaration?->city ?: 'المملكة العربية السعودية');
        $specialty = $user->category?->name_ar ?? $user->category?->name_en ?? ($user->expertise ?: 'عام');
        $joinDate = $user->created_at ? $user->created_at->format('d/m/Y') : now()->format('d/m/Y');
        $cardUrl = route('experts.membership-card', $user->id);
        $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&margin=2&data=' . urlencode($cardUrl);
    @endphp

    @if(session('success'))
        <div class="alert-toast">{{ session('success') }}</div>
    @endif

    <div class="card-toolbar">
        <button type="button" id="downloadPngBtn" class="tool-btn tool-btn-primary">
            <i class="fas fa-download"></i> تحميل كصورة (PNG)
        </button>
        <a href="{{ route('experts.membership-card.pdf', $user->id) }}" class="tool-btn tool-btn-dark">
            <i class="fas fa-file-pdf"></i> تحميل PDF
        </a>
        <button type="button" onclick="window.print()" class="tool-btn tool-btn-light">
            <i class="fas fa-print"></i> طباعة
        </button>
        <button type="button" id="copyLinkBtn" class="tool-btn tool-btn-light" data-url="{{ $cardUrl }}">
            <i class="fas fa-link"></i> نسخ الرابط
        </button>
        @auth
            @if(auth()->user()->hasRole('superadmin') || auth()->user()->hasRole('admin'))
                <form action="{{ route('experts.sendMembershipCard', $user->id) }}" method="POST" style="display:inline;">
                    @csrf
                    <button type="submit" class="tool-btn tool-btn-light" style="border-color:#f97316; color:#ea580c;">
                        <i class="fas fa-paper-plane"></i> إرسال للخبير
                    </button>
                </form>
                <a href="{{ route('experts.show', $user->id) }}" class="tool-btn tool-btn-light">
                    <i class="fas fa-arrow-right"></i> العودة لملف الخبير
                </a>
            @endif
        @endauth
    </div>

    <div id="membershipCardCapture" class="membership-card">
        <div class="card-content">
            {{-- Top-Left Thamn Logo --}}
            <div class="card-top-logo">
                <img src="{{ asset('assets/img/Logo-black.png') }}" alt="ثمّن" crossorigin="anonymous">
            </div>

            {{-- Brand Header --}}
            <div class="card-header-brand">
                <div class="brand-domain-row">
                    <span class="brand-domain-line"></span>
                    <span class="brand-domain">Thmmn.net</span>
                    <span class="brand-domain-line"></span>
                </div>
                <div class="brand-tagline">تطبيق التثمين للسلع المستخدمة</div>
            </div>

            {{-- Expert Avatar + Verified Seal --}}
            <div class="avatar-wrapper">
                <div class="avatar-ring">
                    <div class="avatar-inner">
                        <img src="{{ $user->avatar_url }}"
                             onerror="this.onerror=null;this.src='{{ asset('assets/img/Logo-black.png') }}';this.style.objectFit='contain';this.style.padding='16px';"
                             style="object-fit:{{ $user->has_custom_avatar ? 'cover' : 'contain' }}; padding:{{ $user->has_custom_avatar ? '0' : '16px' }};"
                             alt="{{ $fullName }}" crossorigin="anonymous">
                    </div>
                </div>
                <div class="verified-seal" title="عضوية موثقة">
                    <svg viewBox="0 0 64 64" width="44" height="44" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M22 44L17 61L26 56L31 62L35 45" fill="#ea580c"/>
                        <path d="M42 44L47 61L38 56L33 62L29 45" fill="#f97316"/>
                        <circle cx="32" cy="28" r="21" fill="url(#sealGrad)" stroke="#fff" stroke-width="2.5"/>
                        <path d="M23 28.5L29 34.5L41.5 22" stroke="#ffffff" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"/>
                        <defs>
                            <linearGradient id="sealGrad" x1="12" y1="8" x2="52" y2="48" gradientUnits="userSpaceOnUse">
                                <stop stop-color="#ffb347"/>
                                <stop offset="1" stop-color="#ea580c"/>
                            </linearGradient>
                        </defs>
                    </svg>
                </div>
            </div>

            {{-- Role Pill --}}
            <div class="role-pill-wrap">
                <span class="role-pill">خبير متعاون</span>
            </div>

            {{-- Expert Name --}}
            <div class="name-pill">
                <h1>{{ $fullName ?: 'خبير ثمّن' }}</h1>
            </div>

            {{-- Subtitle --}}
            <div class="subtitle-row">
                <span class="subtitle-line"></span>
                <span class="subtitle-text">خبير متعاون مع التطبيق</span>
                <span class="subtitle-line"></span>
            </div>

            {{-- 2x2 Info Cards --}}
            <div class="info-grid">
                <div class="info-box">
                    <div class="info-icon"><i class="fas fa-id-card"></i></div>
                    <div class="info-text">
                        <div class="info-label">رقم العضوية</div>
                        <div class="info-value" dir="ltr" style="text-align:right;">{{ $membershipNumber }}</div>
                    </div>
                </div>

                <div class="info-box">
                    <div class="info-icon"><i class="fas fa-location-dot"></i></div>
                    <div class="info-text">
                        <div class="info-label">المدينة</div>
                        <div class="info-value">{{ $city }}</div>
                    </div>
                </div>

                <div class="info-box">
                    <div class="info-icon"><i class="fas fa-layer-group"></i></div>
                    <div class="info-text">
                        <div class="info-label">التخصص</div>
                        <div class="info-value">{{ $specialty }}</div>
                    </div>
                </div>

                <div class="info-box">
                    <div class="info-icon"><i class="fas fa-calendar-days"></i></div>
                    <div class="info-text">
                        <div class="info-label">تاريخ الانضمام</div>
                        <div class="info-value" dir="ltr" style="text-align:right;">{{ $joinDate }}</div>
                    </div>
                </div>
            </div>

            {{-- Bottom Row: Tag/Stores + Caption + QR --}}
            <div class="card-bottom">
                {{-- Right in RTL: Price Tag + Store Badges --}}
                <div class="tag-store-col">
                    <div class="price-tag-badge">
                        <svg viewBox="0 0 80 80" width="66" height="66" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <rect x="16" y="12" width="48" height="58" rx="12" transform="rotate(24 40 40)" fill="url(#tagGrad)"/>
                            <circle cx="51" cy="21" r="4.5" fill="#ffffff"/>
                            <path d="M29 44L36.5 51L51 35" stroke="#ffffff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
                            <defs>
                                <linearGradient id="tagGrad" x1="16" y1="12" x2="64" y2="70" gradientUnits="userSpaceOnUse">
                                    <stop stop-color="#ff9f1c"/>
                                    <stop offset="1" stop-color="#ea580c"/>
                                </linearGradient>
                            </defs>
                        </svg>
                    </div>
                    <div class="store-badges">
                        <span class="store-pill"><i class="fab fa-apple"></i> App Store</span>
                        <span class="store-pill"><i class="fab fa-google-play"></i> Google Play</span>
                    </div>
                </div>

                {{-- Middle Caption --}}
                <div class="qr-caption-col">
                    <div class="qr-caption-title">لزيارة صفحتك :</div>
                    <div class="qr-caption-sub">عبر رمز الاستجابة السريعة</div>
                </div>

                {{-- Left in RTL: QR Code + Validity --}}
                <div class="qr-col">
                    <div class="qr-frame">
                        <div class="qr-corners"></div>
                        <img src="{{ $qrUrl }}" alt="QR Code" crossorigin="anonymous">
                    </div>
                    <div class="validity-note">
                        صالحة لمدة عام<br>
                        تخضع لسياسة الشروط والأحكام
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script>
        document.getElementById('downloadPngBtn').addEventListener('click', async function () {
            const btn = this;
            const originalHtml = btn.innerHTML;
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> جاري التصدير...';

            try {
                const card = document.getElementById('membershipCardCapture');
                const canvas = await html2canvas(card, {
                    scale: 2,
                    useCORS: true,
                    allowTaint: false,
                    backgroundColor: null
                });
                const link = document.createElement('a');
                link.download = 'thamn-expert-card-{{ $membershipNumber }}.png';
                link.href = canvas.toDataURL('image/png');
                link.click();
            } catch (err) {
                alert('تعذر تصدير الصورة مباشرة، يمكنك استخدام زر طباعة / PDF.');
            } finally {
                btn.disabled = false;
                btn.innerHTML = originalHtml;
            }
        });

        document.getElementById('copyLinkBtn').addEventListener('click', function () {
            const url = this.getAttribute('data-url');
            navigator.clipboard.writeText(url).then(() => {
                const orig = this.innerHTML;
                this.innerHTML = '<i class="fas fa-check"></i> تم النسخ!';
                setTimeout(() => { this.innerHTML = orig; }, 2000);
            });
        });
    </script>
</body>
</html>
