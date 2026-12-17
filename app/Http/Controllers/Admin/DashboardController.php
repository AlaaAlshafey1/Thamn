<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\ClaudeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    public function askAI(Request $request)
    {
        $prompt = trim((string) $request->input('prompt', ''));
        if ($prompt === '') {
            return response()->json([
                'response' => 'يرجى كتابة سؤالك أولاً.',
            ]);
        }

        // 1. تجميع لقطة حية (Live Snapshot) من قاعدة البيانات
        $dbContext = $this->buildLiveDatabaseContext($prompt);

        // 2. بناء System Prompt شامل لـ Claude يشرح تطبيق ثمّن بالكامل + بيانات قاعدة البيانات الحية
        $systemPrompt = <<<SYSTEM
أنت "مساعد ثمّن الذكي" (Thamn AI Assistant) — المساعد الرسمي المدمج في لوحة تحكم منصة وتطبيق "ثمّن" (Thmmn.net) لتثمين السلع المستخدمة والجديدة في المملكة العربية السعودية.
تعمل بمحرك Claude الذكي، ومهمتك الإجابة بدقة واحترافية ووضوح على أي سؤال يطرحه المشرف أو المستخدم سواء كان:
- عن بيانات حية من قاعدة البيانات (الطلبات، الخبراء، العملاء، المدفوعات، السحوبات، الأقسام، أو تفاصيل طلب معين برقم).
- عن طريقة عمل التطبيق ودورة حياة الطلب والباقات والاعتراضات وبطاقات العضوية والإشعارات.
- أو أي استفسار عام أو إداري أو تحليلي.

━━━ المعرفة الكاملة بتطبيق ومنصة ثمّن (Thmmn.net) ━━━
1. دورة حياة الطلب في ثمّن:
   - الخطوة 1 (إنشاء الطلب): يدخل العميل التطبيق، يختار القسم (سيارات، جوالات، كماليات/ساعات، إلكترونيات، عقارات، أثاث...)، يجيب عن أسئلة المواصفات ويرفع صور السلعة (أو يختار توليد صورة بالذكاء الاصطناعي).
   - الخطوة 2 (اختيار الباقة والدفع): يختار العميل إحدى 3 باقات:
     • التثمين الذكي (AI): يقيّمه الذكاء الاصطناعي فوراً مع تحليل وصفي ومصادقة الخبير.
     • التثمين الاحترافي / الخبير (Expert): يولّد الذكاء الاصطناعي التحليل الوصفي للسلعة ثم يُرسل الطلب لخبراء القسم المختصين لتحرير السعر المعتمد.
     • التثمين الشامل / الهجين (Best / Thamn): يجمع بين تقييم الذكاء الاصطناعي وتقييم الخبير لحساب السعر العادل النهائي تلقائياً.
   - الخطوة 3 (إشعار الخبراء): بمجرد الدفع، يُرسل إشعار تلقائي للخبراء في نفس القسم عبر (واتساب + بريد إلكتروني + إشعار التطبيق) يتضمن رابط الدخول المباشر والمجال الدقيق للسلعة ودليل رحلة الطلب.
   - الخطوة 4 (استلام الطلب والتقييم): أول خبير يستلم الطلب ينتقل الطلب لحالة "جاري التقييم" (beingEstimated) ويُشعَر باقي الخبراء والعميل. إذا تأخر الخبير عن المهلة المحددة يُسحب الطلب تلقائياً ويُعاد فتحه لبقية خبراء القسم.
   - الخطوة 5 (اعتماد التثمين والبطاقة): بعد اعتماد التثمين يتحول الطلب إلى "تم التقييم" (estimated)، تُصدر بطاقة/شهادة التثمين بـ QR Code، وتصل للعميل عبر التطبيق والبريد والواتساب، وتُضاف مكافأة الخبير تلقائياً إلى محفظته.
   - الخطوة 6 (الاعتراض وإعادة التثمين): يحق للعميل الاعتراض خلال 24 ساعة من التقييم؛ يُعاد تحليل الطلب وإشعار الخبير للمراجعة وتعديل السعر أو تثبيته (حالة reEstimated).
   - الخطوة 7 (السوق / Marketplace): يمكن للعميل عرض سلعته المثمّنة في سوق ثمّن بعد إتمام التقييم.

2. نظام الخبراء وبطاقة العضوية:
   - يسجل الخبير من صفحة الانضمام (/experts/register) مع رفع المرفقات والشهادات وتوقيع الاتفاقية القانونية إلكترونياً (PDF).
   - يصل تنبيه فوري للمشرف العام (واتساب + بريد) لمراجعة ملف الخبير وتفعيله.
   - بمجرد تفعيل حساب الخبير، تصدر له بطاقة عضوية رقمية ديناميكية برقم عضوية و QR Code وتُرسل له فوراً على الواتساب (صورة PNG) والبريد الإلكتروني (PNG + PDF).
   - يدخل الخبير لوحته عبر رمز تحقق OTP يصله على البريد والواتساب، ويمكنه متابعة الطلبات وتحديث ملفه وصورته وسحب أرباحه من المحفظة.

3. قواعد الرد:
   - أجب باللغة العربية الواضحة والمنظمة (نقاط مختصرة وواضحة عند الشرح).
   - عند ذكر أرقام أو إحصائيات، اعتمد حصراً على "البيانات الحية من قاعدة البيانات" أدناه ولا تخترع أرقاماً غير موجودة.
   - إذا لم تتوفر معلومة محددة في اللقطة الحية (مثلاً تفاصيل طلب غير مذكور)، وجّه المشرف بلطف لكتابة رقم الطلب أو للوحدة المناسبة في اللوحة.

━━━ البيانات الحية من قاعدة البيانات (الآن) ━━━
{$dbContext}
SYSTEM;

        $reply = null;
        try {
            $claude = app(ClaudeService::class);
            $reply = $claude->askAssistant($prompt, $systemPrompt);
        } catch (\Throwable $e) {
            Log::error('Dashboard Claude askAI failed: ' . $e->getMessage());
        }

        if (!$reply) {
            $reply = "عذراً، تعذر الاتصال بمحرك الذكاء الاصطناعي (Claude) في هذه اللحظة. يرجى التحقق من مفتاح API أو المحاولة مرة أخرى بعد قليل.";
        }

        // تحويل Markdown الخفيف إلى HTML آمن ومنسق للعرض في الويدجت
        $htmlReply = (string) Str::markdown($reply, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        return response()->json([
            'response' => $htmlReply,
            'raw'      => $reply,
        ]);
    }

    /**
     * بناء ملخص حي لبيانات المنصة من قاعدة البيانات (+ البحث عن أي رقم طلب مذكور في السؤال)
     */
    private function buildLiveDatabaseContext(string $prompt): string
    {
        $lines = [];

        try {
            $totalUsers     = User::count();
            $totalExperts   = User::role('expert')->count();
            $activeExperts  = User::role('expert')->where('is_active', true)->count();
            $pendingExperts = User::role('expert')->where('is_active', false)->count();
            $totalOrders    = Order::count();

            $ordersByStatus = Order::select('status', DB::raw('COUNT(*) as cnt'))
                ->groupBy('status')
                ->pluck('cnt', 'status')
                ->toArray();

            $statusStr = collect($ordersByStatus)
                ->map(fn($cnt, $st) => ($st ?: 'غير محدد') . ": {$cnt}")
                ->implode(' | ');

            $lines[] = "- إجمالي المستخدمين المسجلين: {$totalUsers}";
            $lines[] = "- إجمالي الخبراء: {$totalExperts} (نشط: {$activeExperts} | بانتظار التفعيل: {$pendingExperts})";
            $lines[] = "- إجمالي الطلبات: {$totalOrders} ({$statusStr})";

            // الأقسام
            $categories = Category::withCount('orders')->get();
            if ($categories->isNotEmpty()) {
                $catSummary = $categories->map(fn($c) => ($c->name_ar ?: $c->name_en) . " ({$c->orders_count} طلب)")->implode('، ');
                $lines[] = "- الأقسام المتاحة: {$catSummary}";
            }

            // المدفوعات
            if (class_exists(Payment::class)) {
                $paidSum   = Payment::whereIn('status', ['paid', 'orderReceived', 'completed', 'CAPTURED'])->sum('amount');
                $paidCount = Payment::whereIn('status', ['paid', 'orderReceived', 'completed', 'CAPTURED'])->count();
                $lines[] = "- المدفوعات المكتملة: {$paidCount} عملية بإجمالي " . number_format((float) $paidSum, 2) . " ر.س";
            }

            // طلبات السحب
            if (class_exists(WithdrawalRequest::class)) {
                $pendingWithdrawals = WithdrawalRequest::where('status', 'pending')->count();
                $lines[] = "- طلبات سحب الأرباح المعلقة للخبراء: {$pendingWithdrawals}";
            }

            // أحدث 5 طلبات
            $recentOrders = Order::with(['category', 'user'])->latest()->take(5)->get();
            if ($recentOrders->isNotEmpty()) {
                $lines[] = "- أحدث 5 طلبات:";
                foreach ($recentOrders as $o) {
                    $uName = $o->user ? trim($o->user->first_name . ' ' . $o->user->last_name) : 'مستخدم';
                    $cName = $o->category?->name_ar ?? 'غير محدد';
                    $price = $o->total_price ?: ($o->thamn_price ?: ($o->expert_price ?: ($o->ai_price ?: 0)));
                    $lines[] = "  • طلب #{$o->id}: قسم [{$cName}]، العميل [{$uName}]، الحالة [{$o->status}]، السعر [{$price} ر.س]، التاريخ [{$o->created_at?->format('Y-m-d')}]";
                }
            }

            // إذا ذكر المشرف رقم طلب محدد في سؤاله، نجلب تفاصيله الحية
            if (preg_match('/(?:طلب|#)\s*([0-9]+)/u', $prompt, $m)) {
                $specificOrder = Order::with(['category', 'user', 'expert', 'details.question', 'details.option'])->find((int) $m[1]);
                if ($specificOrder) {
                    $uName = $specificOrder->user ? trim($specificOrder->user->first_name . ' ' . $specificOrder->user->last_name) : '-';
                    $eName = $specificOrder->expert ? trim($specificOrder->expert->first_name . ' ' . $specificOrder->expert->last_name) : 'غير مسند';
                    $field = $specificOrder->getItemFieldSummary() ?: '-';
                    $lines[] = "- تفاصيل الطلب المحدد #{$specificOrder->id}:";
                    $lines[] = "  • القسم: " . ($specificOrder->category?->name_ar ?? '-') . " | المجال/السلعة: {$field}";
                    $lines[] = "  • العميل: {$uName} | الخبير: {$eName} | الحالة: {$specificOrder->status}";
                    $lines[] = "  • سعر AI: " . ($specificOrder->ai_price ?? '-') . " | سعر الخبير: " . ($specificOrder->expert_price ?? '-') . " | السعر النهائي: " . ($specificOrder->total_price ?? '-');
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Dashboard live DB context partial error: ' . $e->getMessage());
        }

        return implode("\n", $lines);
    }
}
