<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminNotificationFeedService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class ActivityNotificationController extends Controller
{
    public function __construct(private AdminNotificationFeedService $feedService)
    {
    }

    /**
     * إرجاع الإشعارات 10 في 10 لقائمة الجرس العلوية عبر AJAX
     */
    public function feed(Request $request)
    {
        $adminId = (int) auth()->id();
        $page    = max(1, (int) $request->query('page', 1));
        $perPage = min(20, max(5, (int) $request->query('per_page', 10)));

        $all    = $this->feedService->getFeed($adminId, null, 50);
        $unread = $all->where('is_read', false)->count();
        $total  = $all->count();
        $slice  = $all->forPage($page, $perPage)->values();

        return response()->json([
            'status'       => true,
            'items'        => $slice,
            'unread_count' => $unread,
            'total'        => $total,
            'page'         => $page,
            'per_page'     => $perPage,
            'has_more'     => ($page * $perPage) < $total,
        ]);
    }

    /**
     * صفحة "عرض جميع الإشعارات" مع فلاتر وترقيم صفحات 10 في 10
     */
    public function index(Request $request)
    {
        $adminId = (int) auth()->id();
        $type    = $request->query('type', 'all');
        $perPage = 10;
        $page    = max(1, (int) $request->query('page', 1));

        $allFull = $this->feedService->getFeed($adminId, null, 80);
        $counts = [
            'all'        => $allFull->count(),
            'orders'     => $allFull->where('category', 'orders')->count(),
            'experts'    => $allFull->where('category', 'experts')->count(),
            'users'      => $allFull->where('category', 'users')->count(),
            'objections' => $allFull->where('category', 'objections')->count(),
            'contacts'   => $allFull->where('category', 'contacts')->count(),
            'unread'     => $allFull->where('is_read', false)->count(),
        ];

        $filtered = ($type && $type !== 'all')
            ? $allFull->where('category', $type)->values()
            : $allFull;

        $paginator = new LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            [
                'path'  => $request->url(),
                'query' => $request->query(),
            ]
        );

        return view('admin.notifications.activity', [
            'notifications' => $paginator,
            'counts'        => $counts,
            'activeType'    => $type,
        ]);
    }

    /**
     * تحديد إشعار واحد كمقروء عند الضغط عليه
     */
    public function markRead(Request $request)
    {
        $id = trim((string) $request->input('id', ''));
        if ($id !== '') {
            $this->feedService->markAsRead((int) auth()->id(), $id);
        }

        return response()->json(['status' => true]);
    }

    /**
     * تحديد جميع الإشعارات كمقروءة
     */
    public function markAllRead(Request $request)
    {
        $this->feedService->markAllAsRead((int) auth()->id());

        if ($request->expectsJson()) {
            return response()->json(['status' => true]);
        }

        return back()->with('success', 'تم تحديد جميع الإشعارات كمقروءة بنجاح.');
    }
}
