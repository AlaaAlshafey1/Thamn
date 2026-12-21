<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Order;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class AdminNotificationFeedService
{
    /**
     * تجميع أحدث الإشعارات الحقيقية من قاعدة البيانات (طلبات، استلام/تقييم خبراء، اعتراضات، عملاء جدد، خبراء جدد، رسائل تواصل)
     */
    public function getFeed(int $adminId, ?string $filterType = null, int $limitPerSource = 40): Collection
    {
        $items = collect();

        $readIds = Cache::get($this->readIdsKey($adminId), []);
        $readIdsMap = is_array($readIds) ? array_flip($readIds) : [];
        $readAllAt = Cache::get($this->readAllKey($adminId));
        $readAllTs = $readAllAt ? (int) $readAllAt : 0;

        $makeItem = function (
            string $id,
            string $category,
            string $title,
            string $subtitle,
            string $url,
            string $icon,
            string $color,
            $date
        ) use ($readIdsMap, $readAllTs): array {
            $carbon = $date instanceof Carbon ? $date : ($date ? Carbon::parse($date) : now());
            $ts = $carbon->timestamp;
            $isRead = isset($readIdsMap[$id]) || ($readAllTs > 0 && $ts <= $readAllTs);

            return [
                'id'         => $id,
                'category'   => $category,
                'title'      => $title,
                'subtitle'   => $subtitle,
                'url'        => $url,
                'icon'       => $icon,
                'color'      => $color,
                'time_human' => $carbon->locale('ar')->diffForHumans(),
                'date_exact' => $carbon->format('Y-m-d H:i'),
                'timestamp'  => $ts,
                'is_read'    => $isRead,
            ];
        };

        // 1. الطلبات + استلام الخبراء + إتمام التقييم + الاعتراضات
        try {
            $orders = Order::with(['user', 'expert', 'category'])
                ->latest('updated_at')
                ->take($limitPerSource)
                ->get();

            foreach ($orders as $order) {
                $orderUrl = route('orders.show', $order->id);
                $catName  = $order->category?->name_ar ?? $order->category?->name_en ?? 'عام';
                $custName = $order->user ? trim($order->user->first_name . ' ' . $order->user->last_name) : 'عميل';
                if ($custName === '') {
                    $custName = $order->user?->name ?: ($order->user?->phone ?: 'عميل');
                }
                $expertName = $order->expert ? trim($order->expert->first_name . ' ' . $order->expert->last_name) : null;
                if ($expertName === '') {
                    $expertName = $order->expert?->name ?: 'خبير';
                }

                // أ) طلب جديد
                if ($order->created_at) {
                    $items->push($makeItem(
                        "order_new_{$order->id}",
                        'orders',
                        "طلب تثمين جديد #{$order->id} — {$catName}",
                        "العميل: {$custName}",
                        $orderUrl,
                        'bx-shopping-bag',
                        '#3b82f6',
                        $order->created_at
                    ));
                }

                // ب) خبير استلم الطلب
                if ($order->expert_id && !empty($order->expert_assigned_at)) {
                    $items->push($makeItem(
                        "order_claim_{$order->id}_{$order->expert_id}",
                        'experts',
                        "الخبير {$expertName} استلم الطلب #{$order->id}",
                        "القسم: {$catName} — اضغط لمتابعة الطلب",
                        $orderUrl,
                        'bx-user-check',
                        '#c1953e',
                        $order->expert_assigned_at
                    ));
                }

                // ج) خبير أتم التقييم
                if ($order->expert_id && !empty($order->expert_evaluated) && !empty($order->evaluated_at)) {
                    $priceText = $order->expert_price ? number_format((float) $order->expert_price, 0) . ' ر.س' : '';
                    $items->push($makeItem(
                        "order_eval_{$order->id}_{$order->expert_id}",
                        'experts',
                        "الخبير {$expertName} أتم تقييم الطلب #{$order->id}",
                        $priceText ? "التقييم المقترح: {$priceText} — القسم: {$catName}" : "القسم: {$catName}",
                        $orderUrl,
                        'bx-check-shield',
                        '#10b981',
                        $order->evaluated_at
                    ));
                }

                // د) اعتراض / طلب إعادة تثمين
                if (!empty($order->objected_at)) {
                    $items->push($makeItem(
                        "order_obj_{$order->id}",
                        'objections',
                        "اعتراض جديد على الطلب #{$order->id}",
                        "العميل {$custName} قدّم اعتراضاً — القسم: {$catName}",
                        $orderUrl,
                        'bx-error-circle',
                        '#ef4444',
                        $order->objected_at
                    ));
                }
            }
        } catch (\Throwable $e) {
            // fail safely without breaking header
        }

        // 2. العملاء الجدد والخبراء الجدد
        try {
            $recentUsers = User::with('roles')
                ->latest('created_at')
                ->take($limitPerSource)
                ->get();

            foreach ($recentUsers as $u) {
                $fullName = trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? ''));
                if ($fullName === '') {
                    $fullName = $u->name ?: ($u->email ?: ($u->phone ?: "مستخدم #{$u->id}"));
                }

                $isExpert = $u->roles->contains(fn($r) => strtolower($r->name) === 'expert');
                $isAdmin  = $u->roles->contains(fn($r) => in_array(strtolower($r->name), ['admin', 'superadmin'], true));

                if ($isAdmin) {
                    continue;
                }

                if ($isExpert) {
                    $statusLabel = ($u->status === 'active' || $u->status == 1) ? 'نشط' : 'بانتظار التفعيل';
                    $expertUrl = route('experts.show', $u->id);
                    $items->push($makeItem(
                        "expert_reg_{$u->id}",
                        'experts',
                        "خبير جديد سجّل في المنصة: {$fullName}",
                        "الحالة: {$statusLabel}" . ($u->city ? " — {$u->city}" : ''),
                        $expertUrl,
                        'bx-award',
                        '#8b5cf6',
                        $u->created_at
                    ));
                } else {
                    $userUrl = route('users.show', $u->id);
                    $items->push($makeItem(
                        "user_reg_{$u->id}",
                        'users',
                        "عميل جديد انضم للمنصة: {$fullName}",
                        $u->phone ? "جوال: {$u->phone}" : ($u->email ?: 'حساب جديد'),
                        $userUrl,
                        'bx-user-plus',
                        '#06b6d4',
                        $u->created_at
                    ));
                }
            }
        } catch (\Throwable $e) {
            // fail safely
        }

        // 3. رسائل التواصل الجديدة
        try {
            if (Schema::hasTable('contacts')) {
                $contacts = Contact::latest('created_at')->take(15)->get();
                foreach ($contacts as $c) {
                    $sender = trim((string) ($c->name ?? $c->email ?? 'زائر'));
                    $msgPreview = mb_strimwidth(trim((string) ($c->message ?? $c->subject ?? 'رسالة جديدة')), 0, 55, '...');
                    $items->push($makeItem(
                        "contact_{$c->id}",
                        'contacts',
                        "رسالة تواصل جديدة من {$sender}",
                        $msgPreview,
                        route('contacts.index'),
                        'bx-envelope',
                        '#f59e0b',
                        $c->created_at
                    ));
                }
            }
        } catch (\Throwable $e) {
            // fail safely
        }

        // ترتيب من الأحدث للأقدم
        $sorted = $items->sortByDesc('timestamp')->values();

        if ($filterType && $filterType !== 'all') {
            $sorted = $sorted->where('category', $filterType)->values();
        }

        return $sorted;
    }

    public function markAsRead(int $adminId, string $notificationId): void
    {
        $key = $this->readIdsKey($adminId);
        $ids = Cache::get($key, []);
        if (!is_array($ids)) {
            $ids = [];
        }
        if (!in_array($notificationId, $ids, true)) {
            $ids[] = $notificationId;
            // الاحتفاظ بآخر 500 معرف فقط لمنع تضخم الكاش
            if (count($ids) > 500) {
                $ids = array_slice($ids, -500);
            }
            Cache::forever($key, $ids);
        }
    }

    public function markAllAsRead(int $adminId): void
    {
        Cache::forever($this->readAllKey($adminId), now()->timestamp);
    }

    private function readIdsKey(int $adminId): string
    {
        return "thamn_admin_notif_read_ids_{$adminId}";
    }

    private function readAllKey(int $adminId): string
    {
        return "thamn_admin_notif_read_all_ts_{$adminId}";
    }
}
