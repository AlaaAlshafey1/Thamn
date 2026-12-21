@extends('layouts.master')

@section('title', 'جميع الإشعارات - ثمن')

@section('css')
<style>
    .notif-page-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 18px;
    }
    .notif-filter-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 18px;
    }
    .notif-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 7px 14px;
        border-radius: 50px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #475569;
        font-size: 0.85rem;
        font-weight: 600;
        text-decoration: none !important;
        transition: all 0.18s ease;
    }
    .notif-pill:hover {
        border-color: #c1953e;
        color: #c1953e;
    }
    .notif-pill.active {
        background: linear-gradient(135deg, #c1953e, #a87e2e);
        border-color: #c1953e;
        color: #ffffff !important;
        box-shadow: 0 4px 12px rgba(193, 149, 62, 0.3);
    }
    .notif-pill .pill-count {
        background: rgba(15, 23, 42, 0.08);
        padding: 1px 7px;
        border-radius: 50px;
        font-size: 0.75rem;
    }
    .notif-pill.active .pill-count {
        background: rgba(255, 255, 255, 0.25);
        color: #fff;
    }
    .notif-list-card {
        border-radius: 16px;
        overflow: hidden;
    }
    .notif-row-link {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 15px 18px;
        border-bottom: 1px solid rgba(148, 163, 184, 0.18);
        text-decoration: none !important;
        color: inherit;
        transition: background-color 0.18s ease, transform 0.15s ease;
        position: relative;
    }
    .notif-row-link:last-child {
        border-bottom: none;
    }
    .notif-row-link:hover {
        background: rgba(193, 149, 62, 0.08);
    }
    .notif-row-link.unread {
        background: rgba(193, 149, 62, 0.07);
    }
    .notif-row-link.unread::before {
        content: '';
        position: absolute;
        right: 0;
        top: 10px;
        bottom: 10px;
        width: 4px;
        border-radius: 4px;
        background: #c1953e;
    }
    .notif-icon-circle {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #ffffff;
        font-size: 20px;
        flex-shrink: 0;
    }
    .notif-body {
        flex: 1;
        min-width: 0;
    }
    .notif-title {
        font-size: 0.95rem;
        font-weight: 700;
        margin-bottom: 3px;
        line-height: 1.45;
    }
    .notif-subtitle {
        font-size: 0.84rem;
        color: #64748b;
        margin-bottom: 4px;
    }
    .notif-meta {
        font-size: 0.76rem;
        color: #94a3b8;
        display: inline-flex;
        align-items: center;
        gap: 10px;
    }
    .notif-unread-dot {
        width: 9px;
        height: 9px;
        border-radius: 50%;
        background: #c1953e;
        flex-shrink: 0;
    }
    body.dark-theme .notif-pill {
        background: #1e293b;
        border-color: #263349;
        color: #cbd5e1;
    }
    body.dark-theme .notif-pill .pill-count {
        background: rgba(255, 255, 255, 0.1);
    }
    body.dark-theme .notif-subtitle {
        color: #94a3b8;
    }
</style>
@endsection

@section('content')
<div class="pt-3 pb-4">
    <div class="notif-page-header">
        <div>
            <h4 class="mb-1 font-weight-bold">
                <i class="bx bx-bell text-warning"></i> جميع الإشعارات
            </h4>
            <p class="text-muted mb-0" style="font-size:0.88rem;">
                متابعة فورية لكل الطلبات، استلام وتقييمات الخبراء، الاعتراضات، وتسجيلات العملاء والخبراء الجدد
            </p>
        </div>
        @if($counts['unread'] > 0)
            <form action="{{ route('admin.activity-notifications.readAll') }}" method="POST">
                @csrf
                <button type="submit" class="btn btn-sm" style="background:linear-gradient(135deg,#c1953e,#a87e2e);color:#fff;border-radius:10px;padding:8px 16px;font-weight:600;">
                    <i class="bx bx-check-double"></i> تحديد الكل كمقروء ({{ $counts['unread'] }})
                </button>
            </form>
        @endif
    </div>

    <div class="notif-filter-pills">
        @php
            $tabs = [
                'all'        => ['label' => 'الكل', 'icon' => 'bx-grid-alt'],
                'orders'     => ['label' => 'الطلبات', 'icon' => 'bx-shopping-bag'],
                'experts'    => ['label' => 'الخبراء', 'icon' => 'bx-award'],
                'objections' => ['label' => 'الاعتراضات', 'icon' => 'bx-error-circle'],
                'users'      => ['label' => 'العملاء', 'icon' => 'bx-user-plus'],
                'contacts'   => ['label' => 'رسائل التواصل', 'icon' => 'bx-envelope'],
            ];
        @endphp
        @foreach($tabs as $key => $tab)
            <a href="{{ route('admin.activity-notifications.index', ['type' => $key]) }}"
               class="notif-pill {{ $activeType === $key ? 'active' : '' }}">
                <i class="bx {{ $tab['icon'] }}"></i>
                <span>{{ $tab['label'] }}</span>
                <span class="pill-count">{{ $counts[$key] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <div class="card notif-list-card">
        <div class="card-body p-0">
            @forelse($notifications as $item)
                <a href="{{ $item['url'] }}"
                   class="notif-row-link js-admin-notif-link {{ !$item['is_read'] ? 'unread' : '' }}"
                   data-notif-id="{{ $item['id'] }}"
                   data-notif-url="{{ $item['url'] }}">
                    <div class="notif-icon-circle" style="background: {{ $item['color'] }};">
                        <i class="bx {{ $item['icon'] }}"></i>
                    </div>
                    <div class="notif-body">
                        <div class="notif-title">{{ $item['title'] }}</div>
                        <div class="notif-subtitle">{{ $item['subtitle'] }}</div>
                        <div class="notif-meta">
                            <span><i class="bx bx-time-five"></i> {{ $item['time_human'] }}</span>
                            <span>{{ $item['date_exact'] }}</span>
                        </div>
                    </div>
                    @if(!$item['is_read'])
                        <span class="notif-unread-dot" title="غير مقروء"></span>
                    @endif
                    <i class="bx bx-chevron-left text-muted" style="font-size:20px;"></i>
                </a>
            @empty
                <div class="text-center py-5 text-muted">
                    <i class="bx bx-bell-off" style="font-size:48px;opacity:0.4;"></i>
                    <p class="mt-2 mb-0">لا توجد إشعارات في هذا التصنيف حالياً</p>
                </div>
            @endforelse
        </div>

        @if($notifications->hasPages())
            <div class="card-footer bg-transparent">
                {{ $notifications->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
