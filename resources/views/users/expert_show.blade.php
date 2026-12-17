@extends('layouts.master')
@section('title', 'تفاصيل الخبير')

@section('css')
    <style>
        body {
            font-family: 'Tahoma', sans-serif;
            background-color: #f5f5f5;
        }

        .invoice {
            max-width: 1050px;
            margin: auto;
            padding: 30px;
            background-color: #fff;
            border-radius: 15px;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
            color: #333;
        }

        .invoice-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            border-bottom: 2px solid #c1953e;
            padding-bottom: 15px;
        }

        .invoice-header img {
            max-height: 80px;
        }

        .invoice-header .company-details h2 {
            color: #c1953e;
            margin: 0 0 5px 0;
        }

        .invoice-header .company-details p {
            margin: 2px 0;
            font-size: 14px;
        }

        /* VISA CARD */
        .visa-card {
            margin: 20px 0;
            padding: 24px;
            border-radius: 18px;
            background: linear-gradient(135deg, #1f2937, #111827);
            color: #fff;
            box-shadow: 0 12px 25px rgba(0, 0, 0, 0.2);
            position: relative;
            overflow: hidden;
        }

        .visa-card:before {
            content: "";
            position: absolute;
            top: -30px;
            right: -30px;
            width: 200px;
            height: 200px;
            background: rgba(255, 255, 255, 0.08);
            border-radius: 50%;
            pointer-events: none;
        }

        .visa-card .card-top {
            display: flex;
            flex-direction: column;
            gap: 16px;
            position: relative;
            z-index: 2;
        }

        .visa-card .card-head-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .visa-card .card-head-row img {
            width: 64px;
            flex-shrink: 0;
        }

        .visa-card .card-number {
            font-size: 18px;
            font-weight: 700;
            letter-spacing: 1.5px;
            word-break: break-all;
            direction: ltr;
            text-align: right;
        }

        .visa-card .card-meta {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            font-size: 14px;
            opacity: 0.95;
            padding-top: 12px;
            border-top: 1px solid rgba(255, 255, 255, 0.14);
        }

        .visa-card .card-meta-item {
            min-width: 0;
        }

        .visa-card .card-meta-value {
            font-weight: 700;
            word-break: break-word;
            overflow-wrap: anywhere;
            margin-top: 3px;
        }

        .card-label {
            font-size: 11.5px;
            opacity: 0.72;
        }

        /* Expert Profile Summary Card */
        .expert-profile-card {
            background: #faf9f6;
            border-radius: 16px;
            border: 1px solid #ede6d6;
            padding: 20px;
            margin-bottom: 22px;
        }

        .expert-profile-header {
            display: flex;
            align-items: center;
            gap: 18px;
            padding-bottom: 16px;
            margin-bottom: 16px;
            border-bottom: 1px solid #ece3d0;
            flex-wrap: wrap;
        }

        .expert-profile-avatar {
            width: 84px;
            height: 84px;
            border-radius: 50%;
            border: 3px solid #c1953e;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            background: #fff;
            flex-shrink: 0;
        }

        .expert-profile-title h4 {
            margin: 0 0 6px;
            font-size: 19px;
            font-weight: 800;
            color: #1a1a2e;
        }

        .expert-badges-row {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
        }

        .expert-details-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }

        .expert-detail-item {
            background: #ffffff;
            border: 1px solid #eee7d8;
            border-radius: 11px;
            padding: 10px 13px;
            min-width: 0;
        }

        .expert-detail-label {
            font-size: 11.5px;
            color: #7c7c8a;
            margin-bottom: 3px;
            font-weight: 600;
        }

        .expert-detail-value {
            font-size: 13.5px;
            font-weight: 700;
            color: #1f2430;
            word-break: break-word;
            overflow-wrap: anywhere;
        }

        .expert-stats-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
        }

        .expert-stat-box {
            background: linear-gradient(135deg, #fffdf8, #fdf6e3);
            border: 1px solid #e9d8b4;
            border-radius: 12px;
            padding: 13px 14px;
            text-align: center;
        }

        .expert-stat-label {
            font-size: 12px;
            color: #6b5a34;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .expert-stat-value {
            font-size: 18px;
            font-weight: 900;
            color: #c1953e;
            direction: ltr;
        }

        .table-scroll-wrap {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            margin-bottom: 14px;
        }

        @media (max-width: 768px) {
            .invoice {
                padding: 16px 14px;
                border-radius: 12px;
            }

            .invoice-header {
                flex-direction: column;
                text-align: center;
                gap: 10px;
                margin-bottom: 18px;
            }

            .action-bar {
                padding: 12px;
                gap: 8px;
            }

            .action-bar .bar-title {
                width: 100%;
                margin-bottom: 4px;
            }

            .action-bar > a,
            .action-bar > form,
            .action-bar > button {
                flex: 1 1 calc(50% - 6px);
            }

            .action-bar > a,
            .action-bar > form > button,
            .action-bar > button {
                width: 100%;
                justify-content: center;
                text-align: center;
                font-size: 12.5px !important;
                padding: 9px 10px !important;
            }

            .visa-card {
                padding: 18px 15px;
            }

            .visa-card .card-number {
                font-size: 15px;
                letter-spacing: 0.8px;
            }

            .visa-card .card-meta {
                grid-template-columns: 1fr;
                gap: 10px;
            }

            .expert-profile-card {
                padding: 14px;
            }

            .expert-profile-header {
                flex-direction: column;
                text-align: center;
                justify-content: center;
            }

            .expert-badges-row {
                justify-content: center;
            }

            .expert-details-grid {
                grid-template-columns: 1fr;
                gap: 8px;
            }

            .expert-stats-grid {
                grid-template-columns: 1fr;
                gap: 8px;
            }

            .declaration-card {
                padding: 16px 14px;
            }

            .declaration-card .dec-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 8px;
            }

            .invoice-table th,
            .invoice-table td {
                padding: 8px 6px;
                font-size: 12.5px;
                white-space: nowrap;
            }
        }

        /* Table */
        .invoice-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }

        .invoice-table th,
        .invoice-table td {
            border: 1px solid #ddd;
            padding: 10px;
            text-align: center;
            font-size: 14px;
        }

        .invoice-table th {
            background-color: #c1953e;
            color: #fff;
        }

        .invoice-table tbody tr:nth-child(even) {
            background-color: #f9f9f9;
        }

        .invoice-table tbody tr:hover {
            background-color: #f1f5f9;
            cursor: pointer;
        }

        .invoice-total {
            text-align: right;
            font-size: 18px;
            font-weight: bold;
            margin-top: 10px;
            padding: 10px;
            background-color: #fdf6e3;
            border-radius: 8px;
        }

        /* ===== Declaration Card ===== */
        .declaration-card {
            border: 2px solid #e5ddd0;
            border-radius: 14px;
            padding: 24px;
            margin: 24px 0;
            position: relative;
            overflow: hidden;
            background: #fefcf9;
        }

        .declaration-card.signed {
            border-color: #10b981;
            background: #f0fdf4;
        }

        .declaration-card.unsigned {
            border-color: #f59e0b;
            background: #fffbeb;
        }

        .declaration-card .dec-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 16px;
        }

        .declaration-card .dec-title {
            font-size: 16px;
            font-weight: 700;
            color: #1a1a2e;
        }

        .declaration-card .dec-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 14px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
        }

        .badge-signed {
            background: #dcfce7;
            color: #16a34a;
        }

        .badge-unsigned {
            background: #fef3c7;
            color: #d97706;
        }

        .badge-not-sent {
            background: #fee2e2;
            color: #dc2626;
        }

        .dec-info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
            margin: 16px 0;
        }

        .dec-info-item {
            background: white;
            border-radius: 10px;
            padding: 12px 14px;
            border: 1px solid #e5ddd0;
        }

        .dec-info-label {
            font-size: 11px;
            color: #999;
            margin-bottom: 3px;
        }

        .dec-info-value {
            font-size: 13px;
            font-weight: 700;
            color: #1a1a2e;
        }

        .dec-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 16px;
        }

        .btn-gold {
            background: linear-gradient(135deg, #d4af37, #c9933a);
            color: white;
            border: none;
            padding: 10px 22px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }

        .btn-gold:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(212, 175, 55, 0.4);
            color: white;
        }

        /* ===== Action Buttons ===== */
        .action-bar {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 20px;
            padding: 16px 20px;
            background: #f8f5f0;
            border-radius: 12px;
            border: 1px solid #e5ddd0;
            align-items: center;
        }

        .action-bar .bar-title {
            font-size: 13px;
            font-weight: 700;
            color: #666;
            margin-left: auto;
        }

        @media print {
            body * {
                visibility: hidden;
            }

            #printableInvoice,
            #printableInvoice * {
                visibility: visible;
            }

            #printableInvoice {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
            }
        }
    </style>
@endsection

@section('content')
    <div class="container py-3">

        {{-- Alerts --}}
        @if(session('success'))
            <div class="alert alert-success alert-dismissible fade show rounded-3 mb-3">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif
        @if(session('error'))
            <div class="alert alert-danger alert-dismissible fade show rounded-3 mb-3">
                {{ session('error') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        @endif

        {{-- ===== Action Bar ===== --}}
        @php
            $declaration = $user->declaration;
        @endphp

        <div class="action-bar">
            <span class="bar-title">⚡ إجراءات سريعة:</span>

            {{-- زر بطاقة العضوية --}}
            <a href="{{ route('experts.membership-card', $user->id) }}" target="_blank" class="btn-gold"
                style="background: linear-gradient(135deg, #f97316, #ea580c);">
                🪪 عرض بطاقة العضوية
            </a>

            {{-- زر إرسال بطاقة العضوية للخبير --}}
            <form action="{{ route('experts.sendMembershipCard', $user->id) }}" method="POST" class="d-inline"
                onsubmit="return confirm('سيتم إرسال رابط بطاقة العضوية للخبير عبر البريد والواتساب، هل أنت متأكد؟')">
                @csrf
                <button type="submit" class="btn btn-outline-primary btn-sm" style="font-size:13px; padding:10px 16px;">
                    📤 إرسال البطاقة للخبير
                </button>
            </form>

            {{-- زر إرسال / إعادة إرسال الوثيقة --}}
            <form action="{{ route('experts.sendDeclaration', $user->id) }}" method="POST" class="d-inline"
                onsubmit="return confirm('{{ $declaration ? 'سيتم إرسال رابط الوثيقة مجدداً، هل أنت متأكد؟' : 'سيتم إرسال وثيقة الإقرار للخبير، هل أنت متأكد؟' }}')">
                @csrf
                <button type="submit" class="btn-gold">
                    📧 {{ $declaration ? 'إعادة إرسال الوثيقة' : 'إرسال وثيقة الإقرار' }}
                </button>
            </form>

            {{-- زر التفعيل / الإيقاف --}}
            <form action="{{ route('experts.activate', $user->id) }}" method="POST" class="d-inline"
                onsubmit="return confirm('{{ $user->is_active ? 'هل تريد إيقاف هذا الخبير؟' : 'هل تريد تفعيل هذا الخبير؟' }}')">
                @csrf
                @if($user->is_active)
                    <button type="submit" class="btn btn-warning btn-sm" style="font-size:13px; padding:10px 18px;">
                        ⏸️ إيقاف الخبير
                    </button>
                @else
                    <button type="submit" class="btn btn-success btn-sm" style="font-size:13px; padding:10px 18px;">
                        ✅ تفعيل الخبير
                    </button>
                @endif
            </form>

            {{-- زر الطباعة --}}
            <button class="btn btn-outline-secondary btn-sm" onclick="window.print()"
                style="font-size:13px; padding:10px 18px;">
                🖨️ طباعة
            </button>

            {{-- زر تعديل --}}
            <a href="{{ route('experts.edit', $user->id) }}" class="btn btn-outline-warning btn-sm"
                style="font-size:13px; padding:10px 18px;">
                ✏️ تعديل البيانات
            </a>
        </div>

        <div id="printableInvoice" class="invoice">

            <!-- Header -->
            <div class="invoice-header">
                <img src="{{ URL::asset('assets/img/Logo-black.png') }}" alt="Logo">
                <div class="company-details">
                    <h2>ثمن</h2>
                    <p>الرياض</p>
                    <p>الهاتف: 0123456789</p>
                    <p>البريد الإلكتروني: info@thamn.sa</p>
                </div>
            </div>

            <!-- VISA CARD -->
            <div class="visa-card">
                <div class="card-top">
                    <div class="card-head-row">
                        <div>
                            <div class="card-label">رقم الحساب</div>
                            <div class="card-number">{{ $bank['account_number'] }}</div>
                        </div>
                        <img src="https://upload.wikimedia.org/wikipedia/commons/0/04/Visa.svg" alt="Visa">
                    </div>
                    <div class="card-meta">
                        <div class="card-meta-item">
                            <div class="card-label">اسم الحساب</div>
                            <div class="card-meta-value">{{ $bank['account_name'] }}</div>
                        </div>
                        <div class="card-meta-item">
                            <div class="card-label">الـ IBAN</div>
                            <div class="card-meta-value" dir="ltr" style="text-align:right;">{{ $bank['iban'] }}</div>
                        </div>
                        <div class="card-meta-item">
                            <div class="card-label">البنك</div>
                            <div class="card-meta-value">{{ $bank['bank_name'] }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Expert Info -->
            <div class="expert-profile-card">
                <div class="expert-profile-header">
                    <img src="{{ $user->avatar_url }}"
                         onerror="this.onerror=null;this.src='{{ asset('assets/img/Logo-black.png') }}';this.style.objectFit='contain';"
                         alt="{{ $user->first_name }} {{ $user->last_name }}"
                         class="expert-profile-avatar"
                         style="object-fit:{{ $user->has_custom_avatar ? 'cover' : 'contain' }}; padding:{{ $user->has_custom_avatar ? '0' : '8px' }};">
                    <div class="expert-profile-title">
                        <h4>{{ $user->first_name }} {{ $user->last_name }}</h4>
                        <div class="expert-badges-row">
                            <span class="badge" style="background:#c1953e; color:#fff; font-size:13px; font-weight:700; padding:5px 11px; border-radius:8px;">
                                رقم العضوية: #{{ $user->membership_number ?? 'غير متوفر' }}
                            </span>
                            @if($user->is_active)
                                <span class="badge bg-success" style="font-size:12.5px; padding:5px 11px; border-radius:8px;">نشط</span>
                            @else
                                <span class="badge bg-danger" style="font-size:12.5px; padding:5px 11px; border-radius:8px;">غير نشط</span>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="expert-details-grid">
                    <div class="expert-detail-item">
                        <div class="expert-detail-label">القسم / التخصص</div>
                        <div class="expert-detail-value">{{ $user->category->name_ar ?? ($user->expertise ?? 'عام') }}</div>
                    </div>
                    <div class="expert-detail-item">
                        <div class="expert-detail-label">المدينة</div>
                        <div class="expert-detail-value">{{ $user->city ?? ($declaration->city ?? 'غير محدد') }}</div>
                    </div>
                    <div class="expert-detail-item">
                        <div class="expert-detail-label">الجنسية</div>
                        <div class="expert-detail-value">{{ $user->nationality ?? ($declaration->nationality ?? '-') }}</div>
                    </div>
                    <div class="expert-detail-item">
                        <div class="expert-detail-label">البريد الإلكتروني</div>
                        <div class="expert-detail-value" dir="ltr" style="text-align:right;">{{ $user->email }}</div>
                    </div>
                    <div class="expert-detail-item">
                        <div class="expert-detail-label">رقم الهاتف</div>
                        <div class="expert-detail-value" dir="ltr" style="text-align:right;">{{ $user->phone ?? '-' }}</div>
                    </div>
                    <div class="expert-detail-item">
                        <div class="expert-detail-label">تاريخ الانضمام</div>
                        <div class="expert-detail-value" dir="ltr" style="text-align:right;">{{ $user->created_at?->format('Y-m-d') ?? '-' }}</div>
                    </div>
                </div>

                <div class="expert-stats-grid">
                    <div class="expert-stat-box">
                        <div class="expert-stat-label">عدد الطلبات التي قيّمها</div>
                        <div class="expert-stat-value">{{ $ordersCount }}</div>
                    </div>
                    <div class="expert-stat-box">
                        <div class="expert-stat-label">إجمالي الأرباح</div>
                        <div class="expert-stat-value">{{ number_format((float) $totalEarned, 2) }} SAR</div>
                    </div>
                    <div class="expert-stat-box">
                        <div class="expert-stat-label">الرصيد الحالي</div>
                        <div class="expert-stat-value">{{ number_format((float) ($user->balance ?? 0), 2) }} SAR</div>
                    </div>
                </div>
            </div>

            {{-- ===== قسم وثيقة الإقرار ===== --}}
            @if($declaration)
                @if($declaration->isSigned())
                    {{-- موقعة --}}
                    <div class="declaration-card signed">
                        <div class="dec-header">
                            <div class="dec-title">📋 وثيقة الشروط والأحكام وإقرار السرية</div>
                            <span class="dec-badge badge-signed">✅ موقعة</span>
                        </div>

                        <div class="dec-info-grid">
                            <div class="dec-info-item">
                                <div class="dec-info-label">الاسم الكامل</div>
                                <div class="dec-info-value">{{ $declaration->full_name }}</div>
                            </div>
                            <div class="dec-info-item">
                                <div class="dec-info-label">رقم الهوية</div>
                                <div class="dec-info-value">{{ $declaration->national_id }}</div>
                            </div>
                            <div class="dec-info-item">
                                <div class="dec-info-label">المدينة</div>
                                <div class="dec-info-value">{{ $declaration->city ?? ($user->city ?? '-') }}</div>
                            </div>
                            <div class="dec-info-item">
                                <div class="dec-info-label">الجنسية</div>
                                <div class="dec-info-value">{{ $declaration->nationality ?? ($user->nationality ?? '-') }}</div>
                            </div>
                            <div class="dec-info-item">
                                <div class="dec-info-label">رقم الجوال</div>
                                <div class="dec-info-value">{{ $declaration->phone }}</div>
                            </div>
                            <div class="dec-info-item">
                                <div class="dec-info-label">تاريخ التوقيع</div>
                                <div class="dec-info-value">{{ $declaration->signed_at->format('d/m/Y - H:i') }}</div>
                            </div>
                        </div>

                        @if($declaration->signature)
                            <div style="margin: 12px 0;">
                                <div class="dec-info-label" style="margin-bottom:6px;">التوقيع الرقمي:</div>
                                <div
                                    style="border: 1px solid #d1e7dd; border-radius: 8px; padding: 8px; background: white; display: inline-block;">
                                    <img src="{{ $declaration->signature }}" style="max-height: 70px; max-width: 300px;"
                                        alt="توقيع الخبير">
                                </div>
                            </div>
                        @endif

                        <div class="dec-actions">
                            @if($declaration->pdf_path)
                                <a href="{{ route('declaration.download', ['token' => $declaration->token]) }}" class="btn-gold"
                                    target="_blank">
                                    ⬇️ تحميل PDF الإقرار الموقع
                                </a>
                            @endif
                            <a href="{{ route('declaration.show', ['token' => $declaration->token]) }}"
                                class="btn btn-outline-secondary btn-sm" target="_blank">
                                👁️ عرض الوثيقة
                            </a>
                        </div>
                    </div>

                @else
                    {{-- أُرسلت لكن لم توقع --}}
                    <div class="declaration-card unsigned">
                        <div class="dec-header">
                            <div class="dec-title">📋 وثيقة الشروط والأحكام وإقرار السرية</div>
                            <span class="dec-badge badge-unsigned">⏳ في انتظار التوقيع</span>
                        </div>
                        <p style="font-size:13px; color:#666; margin: 0;">
                            تم إرسال رابط الوثيقة للخبير — لم يوقع عليها بعد.
                            يمكنك إعادة الإرسال من الأعلى لو احتجت.
                        </p>
                        <div class="dec-actions" style="margin-top: 12px;">
                            <a href="{{ route('declaration.show', ['token' => $declaration->token]) }}"
                                class="btn btn-outline-secondary btn-sm" target="_blank">
                                👁️ عرض رابط الوثيقة
                            </a>
                        </div>
                    </div>
                @endif

            @else
                {{-- لم ترسل بعد --}}
                <div class="declaration-card" style="border-color: #dc2626; background: #fff5f5;">
                    <div class="dec-header">
                        <div class="dec-title">📋 وثيقة الشروط والأحكام وإقرار السرية</div>
                        <span class="dec-badge badge-not-sent">❌ لم ترسل بعد</span>
                    </div>
                    <p style="font-size:13px; color:#666; margin:0;">
                        اضغط على زر <strong>"إرسال وثيقة الإقرار"</strong> في الأعلى لإرسال الوثيقة للخبير.
                    </p>
                </div>
            @endif

            {{-- ===== قسم المرفقات والشهادات المعتمدة ===== --}}
            <div class="declaration-card" style="border-color: #c1953e; background: #fffcf8; margin-top: 25px; margin-bottom: 25px;">
                <div class="dec-header" style="border-bottom: 1px solid #f0e6d6; padding-bottom: 12px; margin-bottom: 15px;">
                    <div class="dec-title" style="color: #c1953e; font-weight: bold; font-size: 16px;">
                        📁 مرفقات وشهادات توثيق العضوية ({{ $user->expertAttachments->count() }})
                    </div>
                    <span class="dec-badge badge-signed">مرفقات الخبير</span>
                </div>

                @if($user->expertAttachments->count() > 0)
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 14px;">
                        @foreach($user->expertAttachments as $att)
                            <div style="border: 1px solid #e5ddd0; border-radius: 12px; padding: 14px; background: white; display: flex; flex-direction: column; justify-content: space-between; gap: 10px;">
                                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 8px;">
                                    <span style="background: rgba(193, 149, 62, 0.12); color: #c1953e; padding: 4px 10px; border-radius: 6px; font-weight: bold; font-size: 13px;">
                                        🏷️ {{ $att->attachment_type }}
                                    </span>
                                    <small style="color: #888;">{{ $att->created_at ? $att->created_at->format('Y-m-d') : '' }}</small>
                                </div>

                                <div style="font-weight: 600; font-size: 13.5px; color: #333; word-break: break-all;">
                                    📄 {{ $att->original_name ?: $att->file_path }}
                                </div>

                                <div style="display: flex; gap: 8px; margin-top: 6px;">
                                    <a href="{{ $att->url }}" target="_blank" class="btn btn-sm btn-outline-primary" style="flex: 1; text-align: center; font-size: 13px;">
                                        <i class="fa fa-eye"></i> عرض
                                    </a>
                                    <a href="{{ $att->url }}" download class="btn btn-sm btn-gold" style="font-size: 13px;">
                                        <i class="fa fa-download"></i> تحميل
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @elseif($user->experience_certificate)
                    <div style="border: 1px solid #e5ddd0; border-radius: 12px; padding: 14px; background: white; display: flex; align-items: center; justify-content: space-between;">
                        <div>
                            <span style="background: rgba(193, 149, 62, 0.12); color: #c1953e; padding: 4px 10px; border-radius: 6px; font-weight: bold; font-size: 13px;">
                                🏷️ شهادة خبرة
                            </span>
                            <div style="margin-top: 6px; font-weight: 600;">{{ $user->experience_certificate }}</div>
                        </div>
                        <a href="{{ asset('uploads/experts/certificates/' . $user->experience_certificate) }}" target="_blank" class="btn-gold" style="padding: 6px 16px; font-size: 13px;">
                            عرض الملف
                        </a>
                    </div>
                @else
                    <div style="text-align: center; color: #999; padding: 15px;">
                        لا توجد مرفقات مرفوعة لهذا الخبير
                    </div>
                @endif
            </div>

            <!-- Orders Table -->
            <div class="table-scroll-wrap">
            <table class="invoice-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>رقم الطلب</th>
                        <th>الحالة</th>
                        <th>سعر التقييم</th>
                        <th>تاريخ التقييم</th>
                    </tr>
                </thead>
                <tbody>
                    @php $counter = 1; @endphp
                    @foreach($orders as $order)
                        <tr onclick="window.location='{{ route('orders.show', $order->id) }}'">
                            <td>{{ $counter++ }}</td>
                            <td>{{ $order->id }}</td>
                            <td>{{ $order->status }}</td>
                            <td>{{ $order->expert_price ?? '-' }}</td>
                            <td>{{ $order->updated_at->format('Y-m-d') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            <div class="invoice-total">
                إجمالي الأرباح: {{ $totalEarned }} SAR
            </div>

        </div>
    </div>
@endsection