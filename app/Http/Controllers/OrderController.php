<?php
namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Jobs\RunAiEvaluationJob;
use App\Models\Order;
use App\Notifications\OrderEvaluated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\ThamnEvaluationService;
use App\Notifications\ExpertEvaluatedOrderAdminNotification;
use App\Mail\ExpertValuationMail;
use App\Mail\ValuationResultMail;
use Illuminate\Support\Facades\Mail;
use App\Models\User;
use App\Notifications\OrderAcceptedByExpertNotification;
use App\Http\Traits\FCMOperation;

class OrderController extends Controller
{
    use FCMOperation;
    public function index()
    {
        if (auth()->user()->hasRole('expert')) {
            $expertId = Auth::id();

            // الطلبات النشطة: اللي مسكه وشغال عليه، أو المتاح (مع استبعاد الطلبات التي سُحبت من هذا الخبير سابقاً)
            $activeOrders = Order::where(function ($q) use ($expertId) {
                $q->where('expert_id', $expertId)
                    ->orWhere(function ($sub) use ($expertId) {
                        $sub->whereNull('expert_id')
                            ->where(function ($w) use ($expertId) {
                                $w->whereNull('withdrawn_experts')
                                  ->orWhereJsonDoesntContain('withdrawn_experts', ['expert_id' => $expertId]);
                            });
                    });
            })
                ->whereIn('status', ['pending', 'orderReceived', 'beingEstimated', 'paid', 'beingReEstimated'])
                ->where(function ($q) {
                    $q->where('expert_evaluated', 0)->orWhereNull('expert_evaluated');
                })
                ->when(auth()->user()->category_id, function ($q) {
                    return $q->where(function ($sub) {
                        $sub->where('category_id', auth()->user()->category_id)
                            ->orWhereNull('category_id');
                    });
                })
                ->whereHas('details', function ($q) {
                    $q->whereHas('question', function ($q2) {
                        $q2->where('type', 'rateTypeSelection');
                    })->where(function ($q3) {
                        $q3->whereHas('option', function ($q4) {
                            $q4->whereIn('badge', ['expert', 'best', 'ai']);
                        })->orWhereIn('value', ['expert', 'best', 'ai']);
                    });
                })
                ->with('user')
                ->latest()
                ->get();

            // استبعاد إضافي في PHP لضمان عدم ظهور أي طلب مسحوب من هذا الخبير في قائمة الطلبات المتاحة
            $activeOrders = $activeOrders->reject(function ($o) use ($expertId) {
                return empty($o->expert_id) && $o->isExpertWithdrawn($expertId);
            })->values();

            // الطلبات السابقة: اللي هو خلصها
            $completedOrders = Order::where('expert_id', Auth::id())
                ->where(function ($q) {
                    $q->whereIn('status', ['estimated', 'evaluated', 'finished', 'completed', 'reEstimated'])
                        ->orWhere(function ($sub) {
                            $sub->whereIn('status', ['beingEstimated', 'beingReEstimated'])
                                ->where('expert_evaluated', 1);
                        });
                })
                ->with('user')
                ->latest()
                ->get();

            return view('orders.expert_index', compact('activeOrders', 'completedOrders'));
        } else {
            $query = Order::with('user')->latest();

            if (request('filter') === 'objections') {
                $query->whereNotNull('objection_reason');
            }

            $orders = $query->paginate(20)->withQueryString();
            $objectionsCount = Order::whereNotNull('objection_reason')->count();

            return view('orders.index', compact('orders', 'objectionsCount'));
        }
    }


    public function create()
    {

        return view('orders.create');
    }



    public function show(Order $order)
    {
        if (auth()->user()->hasRole('expert')) {
            // منع الخبير من فتح أو تقييم طلب تابع لقسم آخر
            if (auth()->user()->category_id && $order->category_id && auth()->user()->category_id != $order->category_id) {
                return redirect()->route('orders.index')
                    ->with('error', 'هذا الطلب يتبع لقسم آخر غير تخصصك كخبير.');
            }

            // نحدد من يُسمح له بالدخول:
            $isAssignedExpert = $order->expert_id === auth()->id();
            $isOpenAiOrder = $order->expert_id === null
                && in_array($order->status, ['beingEstimated', 'orderReceived'])
                && $order->evaluation_type === 'ai';

            if (!$isAssignedExpert && !$isOpenAiOrder) {
                return redirect()->route('orders.index')
                    ->with('error', 'يجب عليك استلام الطلب أولاً من لوحة التحكم قبل التمكن من عرضه أو تقييمه.');
            }
        }

        $order->load(['details', 'files', 'user', 'payments']);
        
        $aiRatings = \App\Models\AiValuationRating::where('is_active', true)->get();

        return view('orders.show', compact('order', 'aiRatings'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'category_id' => 'required|exists:categories,id',
            'details' => 'required|string',
            'total_price' => 'required|numeric|min:0',
            'evaluation_type' => 'required|string',
        ]);

        $order = Order::create([
            'user_id' => $request->user_id,
            'category_id' => $request->category_id,
            'total_price' => $request->total_price,
            'evaluation_type' => $request->evaluation_type,
            'status' => 'pending',
        ]);


        return redirect()->route('orders.index')->with('success', 'تم إنشاء الطلب بنجاح');
    }

    public function updateStatus(Request $request, Order $order)
    {
        $request->validate([
            'status' => 'required|string'
        ]);

        $order->update([
            'status' => $request->status
        ]);

        return back()->with('success', 'تم تحديث حالة الطلب');
    }


    public function expertEvaluate(Request $request, Order $order)
    {
        // التأكد إن المستخدم هو خبير
        $user = Auth::user();

        if (!$user->hasRole('expert')) {
            abort(403, 'غير مسموح لك بهذا الإجراء');
        }

        $isObjectionReview = !empty($order->objection_reason) || $request->filled('objection_action');
        $objectionAction = $request->input('objection_action', 'approve_update');
        $objectionReply = $request->input('objection_reply') ?: $request->input('expert_reasoning');

        // منع الخبير من تقييم الأوردر مرة أخرى إذا تم تقييمه بالفعل وليس في وضع إعادة التقييم أو مراجعة اعتراض
        if (!$isObjectionReview && in_array($order->status, ['estimated', 'evaluated', 'finished', 'completed', 'reEstimated']) && $order->status !== 'beingReEstimated') {
            return back()->with('error', 'لقد قمت بتقييم هذا الطلب بالفعل ولا يمكن تعديله.');
        }

        // التحقق هل الطلب كان غير مستلم من أي خبير قبل هذه الخطوة (مثل باقة الذكاء الاصطناعي المفتوحة للجميع)
        $wasUnassigned = empty($order->expert_id);

        // مسار معالجة الاعتراض: تثبيت السعر السابق وعدم اتخاذ إجراء
        if ($isObjectionReview && $objectionAction === 'keep_previous') {
            $finalPrice = $order->previous_price > 0 ? (float) $order->previous_price : (float) ($order->total_price ?: $order->ai_price ?: 0);
            $minPrice = round($finalPrice * 0.93);
            $maxPrice = round($finalPrice * 1.07);

            $order->update([
                'expert_id' => $user->id,
                'expert_price' => $finalPrice,
                'expert_min_price' => $minPrice,
                'expert_max_price' => $maxPrice,
                'total_price' => $finalPrice,
                'ai_price' => $finalPrice,
                'ai_min_price' => $minPrice,
                'ai_max_price' => $maxPrice,
                'expert_reasoning' => $objectionReply ?: ($order->expert_reasoning ?: 'تم تثبيت السعر السابق بناءً على مراجعة الخبير وتدقيق معطيات السوق.'),
                'objection_admin_reply' => $objectionReply ?: 'قام خبير التثمين بمراجعة السلعة والاعتراض، وتقرر تثبيت السعر السابق لعدم وجود مبرر لتعديله وفق أسعار السوق.',
                'objection_replied_at' => now(),
                'status' => 'reEstimated',
                'expert_evaluated' => 1,
                'evaluated_at' => now(),
            ]);

            $this->notifyCustomerObjectionResolution($order, 'keep_previous', $finalPrice, $objectionReply);

            if ($wasUnassigned) {
                $this->notifyOtherExpertsOrderTaken($order, $user->id);
            }

            return back()->with('success', 'تم تثبيت السعر السابق بنجاح (' . number_format($finalPrice, 0) . ' ر.س) وإغلاق الاعتراض وإشعار العميل بقرار الخبير.');
        }

        // ضمان وجود تقرير الـ AI الوصفي في البطاقة لجميع الباقات (الخبير يحرر القيم السعرية وتقرير الـ AI يظهر دائماً)
        if (empty($order->ai_reasoning)) {
            app(\App\Services\ThamnEvaluationService::class)->ensureAiDescriptiveReport($order);
            $order->refresh();
        }

        // مسار الاعتماد أو تعديل السعر:
        // الاعتماد التلقائي على تقرير الذكاء الاصطناعي دون إلزام الخبير بكتابة نصوص إن لم تكن مراجعة اعتراض
        $expertReasoning = $request->input('expert_reasoning') ?: ($order->ai_reasoning ?? 'تم اعتماد التقييم بناءً على تحليل الذكاء الاصطناعي ومؤشرات السوق.');

        if ($request->filled('expert_price') && is_numeric($request->expert_price)) {
            // إذا أدخل الخبير سعراً محدداً (أو عدل السعر في شاشة مراجعة الاعتراض)
            $expertPrice = (float) $request->expert_price;

            // حماية من خطأ الإدخال: سعر صغير جداً مقارنة بتقييم الذكاء الاصطناعي (مثل 30 بدل 30,000)
            $refPrice = (float) ($order->ai_price ?: 0);
            if ($refPrice >= 1000 && $expertPrice > 0 && $expertPrice < $refPrice / 20) {
                return back()->with('error', 'السعر المُدخل (' . number_format($expertPrice, 0) . ' ر.س) غير منطقي مقارنةً بتقييم الذكاء الاصطناعي (' . number_format($refPrice, 0) . ' ر.س). تأكد من كتابة السعر كاملاً بالريال دون اختصار.');
            }

            // أي حد أدنى/أعلى فارغ أو صفر أو غير منطقي يُحسب تلقائياً بدل حفظه صفراً
            $reqMin = $request->filled('expert_min_price') ? (float) $request->expert_min_price : 0;
            $reqMax = $request->filled('expert_max_price') ? (float) $request->expert_max_price : 0;
            $expertMinPrice = ($reqMin > 0 && $reqMin <= $expertPrice) ? $reqMin : round($expertPrice * 0.93);
            $expertMaxPrice = ($reqMax >= $expertPrice) ? $reqMax : round($expertPrice * 1.07);
            $aiValuationRatingId = $request->input('ai_valuation_rating_id', $order->ai_valuation_rating_id);
        } elseif ($order->evaluation_type === 'ai') {
            if (!$isObjectionReview) {
                $request->validate([
                    'ai_valuation_rating_id' => 'required|exists:ai_valuation_ratings,id',
                ]);
            }
            
            $expertPrice = (float) ($order->ai_price ?? $order->total_price);
            $expertMinPrice = (float) ($order->ai_min_price ?: round($expertPrice * 0.93));
            $expertMaxPrice = (float) ($order->ai_max_price ?: round($expertPrice * 1.07));
            $aiValuationRatingId = $request->ai_valuation_rating_id ?: $order->ai_valuation_rating_id;
        } elseif ($order->evaluation_type === 'expert') {
            // باقة الخبير فقط: الخبير يدخل أو يغير السعر المعتمد (بدون كتابة كلام)
            $request->validate([
                'expert_price' => 'required|numeric|min:0',
                'expert_min_price' => 'nullable|numeric|min:0',
                'expert_max_price' => 'nullable|numeric|min:0',
            ]);
            
            $expertPrice = (float) $request->expert_price;
            $expertMinPrice = $request->filled('expert_min_price') ? (float) $request->expert_min_price : round($expertPrice * 0.8);
            $expertMaxPrice = $request->filled('expert_max_price') ? (float) $request->expert_max_price : round($expertPrice * 1.2);
            $aiValuationRatingId = null;
        } else {
            // باقي الباقات (التقييم الشامل best أو غيرها): الخبير يعتمد السعر المقترح من الذكاء الاصطناعي
            $expertPrice = $order->ai_price ?? $order->total_price ?? (float) $request->input('expert_price', 0);
            $expertMinPrice = $order->ai_min_price ?? round($expertPrice * 0.8);
            $expertMaxPrice = $order->ai_max_price ?? round($expertPrice * 1.2);
            $aiValuationRatingId = $request->input('ai_valuation_rating_id');
        }

        // تحديث الأوردر
        $order->update([
            'expert_id' => $user->id,
            'expert_price' => $expertPrice,
            'expert_min_price' => $expertMinPrice,
            'expert_max_price' => $expertMaxPrice,
            'expert_reasoning' => $objectionReply ?: $expertReasoning,
            'ai_valuation_rating_id' => $aiValuationRatingId,
            'expert_evaluated' => true,
            'total_price' => $expertPrice,
            'ai_price' => $expertPrice,
            'ai_min_price' => $expertMinPrice,
            'ai_max_price' => $expertMaxPrice,
            'objection_admin_reply' => $objectionReply ?: ($order->objection_admin_reply ?: ($isObjectionReview ? 'تم اعتماد التقييم المحدث بعد مراجعة الاعتراض.' : null)),
            'objection_replied_at' => $isObjectionReview ? now() : $order->objection_replied_at,
            'status' => in_array($order->status, ['beingReEstimated', 'reEstimated']) || $isObjectionReview ? 'reEstimated' : 'estimated',
            'evaluated_at' => $order->evaluated_at ?? now(),
        ]);

        if ($wasUnassigned) {
            $this->notifyOtherExpertsOrderTaken($order, $user->id);
        }

        if ($isObjectionReview) {
            $this->notifyCustomerObjectionResolution($order, 'approve_update', $expertPrice, $objectionReply);
        }
        $commissionType = \App\Models\Setting::where('key', 'expert_commission_type')->value('value') ?? 'fixed';
        $commissionValue = \App\Models\Setting::where('key', 'expert_commission_value')->value('value') ?? 10;

        $expertEarnings = 10; // Default fallback
        if ($commissionType === 'percentage') {
            // Calculate percentage based on the order's total payment for this service.
            // Since it's usually fixed (e.g. 15 SAR), we can use total_price or the standard known rate.
            // But we will use the actual order payment (total_price) if it's set, else fallback.
            $orderPayment = $order->total_price > 0 ? $order->total_price : 15;
            $expertEarnings = ($orderPayment * $commissionValue) / 100;
        } else {
            $expertEarnings = $commissionValue;
        }

        $user->balance += $expertEarnings;
        $user->save();
        if ($order->evaluation_type === 'best') {
            // ─── حساب السعر النهائي الهجين تلقائياً ────────────────────────
            $aiPrice = $order->ai_price;
            $expertPrice = $request->expert_price;
            $thamnPrice = $aiPrice ? round(($aiPrice + $expertPrice) / 2, 2) : $expertPrice;
            $minPrice = round($thamnPrice * 0.93);
            $maxPrice = round($thamnPrice * 1.07);

            // الـ reasoning يكون من الـ AI (وصف احترافي أدق)
            $aiReasoning = $order->ai_reasoning ?? $request->expert_reasoning;

            $order->refresh();
            $order->update([
                'thamn_price' => $thamnPrice,
                'thamn_min_price' => $minPrice,
                'thamn_max_price' => $maxPrice,
                'thamn_reasoning' => $aiReasoning,
                'thamn_by' => null, // تلقائي (ليس بواسطة أدمن يدوياً)
                'thamn_at' => now(),
                'total_price' => $thamnPrice,
            ]);

            // Notify Customer — التثمين اكتمل
            $order->user->notify(new OrderEvaluated($order, 'thamn'));

            $tokens = $order->user->getFcmTokens();
            if (!empty($tokens)) {
                $isAr = ($order->user->preferred_language ?? 'ar') === 'ar';
                $fcmTitle = $order->objection_reason
                    ? ($isAr ? 'تم تعديل السعر بناءً على اعتراضك 🎯' : 'Price adjusted based on objection')
                    : ($isAr ? 'تم اعتماد التقييم النهائي' : 'Final evaluation approved');
                $fcmBody = $order->objection_reason
                    ? ($isAr ? "تم اعتماد التقييم النهائي المعدل لمنتجك رقم {$order->id} بقيمة " . number_format($thamnPrice, 0) . " ريال بناءً على اعتراضك." : "Final hybrid evaluation for order {$order->id} adjusted to " . number_format($thamnPrice, 0) . " SAR based on objection.")
                    : ($isAr ? "تم اعتماد التقييم النهائي لمنتجك رقم {$order->id} بنجاح. تفضل اطلع عليه الآن" : "The final evaluation for your product {$order->id} has been approved successfully. Please check it now.");

                $this->notifyByFirebase(
                    $fcmTitle,
                    $fcmBody,
                    $tokens,
                    ['data' => ['user_id' => $order->user_id, 'order_id' => $order->id, 'type' => 'order_evaluated_thamn']]
                );
            }

            // Notify Customer via WhatsApp
            try {
                if ($order->user->phone) {
                    $whatsapp = app(\App\Services\WhatsAppService::class);
                    $invoiceLink = \Illuminate\Support\Facades\URL::signedRoute('valuation-order.pdf', ['order' => $order->id]);

                    if ($order->objection_reason) {
                        $customerName = $order->user->first_name ?: 'عميلنا العزيز';
                        $msg = "يا هلا والله بك يا {$customerName} .. تم الانتهاء من مراجعة اعتراضك على تقييم طلبك رقم {$order->id} 🔄\n\n"
                            . "بناءً على ملاحظتك واعتراضك، تمت مراجعة السلعة واعتماد السعر الهجين النهائي المعدل:\n"
                            . "💰 *السعر المعتمد الجديد: " . number_format($thamnPrice, 0) . " ريال*\n\n"
                            . "📱 تفضل بالدخول على تطبيق ثمن وشوف تفاصيل التقييم والسعر الجديد المحدث الآن.\n\n"
                            . "- فريق ثمن";
                    } else {
                        $customerName = $order->user->first_name ?: 'عميلنا العزيز';
                        $msg = "أبشر بالخير يا {$customerName} .. تقييم طلبك رقم {$order->id} صار جاهز الحين!\n\n"
                            . "📱 تفضل بالدخول على تطبيق ثمن وشوف تفاصيل التقييم والتقرير المعتمد.\n\n"
                            . "- فريق ثمن";
                    }

                    $whatsapp->sendMessage($order->user->phone, $msg);

                // إرسال استبيان رضا العميل عبر الواتساب فور اعتماد ثمن
                $this->sendCustomerSatisfactionSurvey($order);
                }
            } catch (\Throwable $e) {
                \Log::error('Best-type Customer WhatsApp Failed: ' . $e->getMessage());
            }

            // Inform Admin (record only)
            try {
                $expertName = $user->first_name . ' ' . $user->last_name;
                $categoryName = $order->category->name_ar ?? 'القسم';
                Mail::to('thmmnapplic@gmail.com')->send(new \App\Mail\SystemNotificationMail(
                    "تم اعتماد التثمين الهجين للطلب رقم {$order->id} تلقائياً",
                    "مشرفنا الغالي .. قام الخبير {$expertName} من قسم {$categoryName} بتقييم الطلب رقم {$order->id} .. تم احتساب السعر الهجين تلقائياً {$thamnPrice} ريال وإبلاغ العميل",
                    route('orders.show', $order->id)
                ));
            } catch (\Throwable $e) {
                \Log::error('Best-type Admin Info Email Failed: ' . $e->getMessage());
            }

            $successMsg = 'تم تقييم الأوردر بنجاح واحتساب السعر الهجين تلقائياً وبشرنا العميل';
        } else {
            // Regular expert type or ai type (evaluated by expert) flow: notify user directly
            $evalTypeStr = $order->evaluation_type === 'ai' ? 'ai' : 'expert';
            $order->user->notify(new OrderEvaluated($order, $evalTypeStr));

            // إرسال إشعار للأدمن (Database)
            $admins = User::role('superadmin')->get();
            foreach ($admins as $admin) {
                $admin->notify(new ExpertEvaluatedOrderAdminNotification($order, $user));
            }

            // Notify Customer via WhatsApp & Email with Invoice/Report
            try {
                $whatsapp = app(\App\Services\WhatsAppService::class);

                if ($order->objection_reason) {
                    $customerName = $order->user->first_name ?: 'عميلنا العزيز';
                    $msg = "يا هلا والله بك يا {$customerName} .. تم الانتهاء من مراجعة اعتراضك على تقييم طلبك رقم {$order->id} من قبل الخبير المختص 🔄\n\n"
                        . "بناءً على ملاحظتك واعتراضك، قام الخبير بمراجعة السلعة وتعديل السعر المعتمد ليصبح:\n"
                        . "💰 *السعر الجديد: " . number_format($expertPrice, 0) . " ريال*\n\n"
                        . "📱 تفضل بالدخول على تطبيق ثمن وشوف تفاصيل التقييم والسعر الجديد المحدث الآن.\n\n"
                        . "- فريق ثمن";
                } else {
                    $customerName = $order->user->first_name ?: 'عميلنا العزيز';
                    $msg = "أبشر بالخير يا {$customerName} .. تقييم طلبك رقم {$order->id} صار جاهز الحين!\n\n"
                        . "📱 تفضل بالدخول على تطبيق ثمن وشوف تفاصيل التقييم والتقرير المعتمد.\n\n"
                        . "- فريق ثمن";
                }

                $whatsapp->sendMessage($order->user->phone, $msg);

                // إرسال استبيان رضا العميل عبر الواتساب فور إنجاز التقييم
                $this->sendCustomerSatisfactionSurvey($order);

                // الإيميل للمستخدم مع النتيجة والفاتورة المعنية
                if ($order->user->email) {
                    Mail::to($order->user->email)->send(new ValuationResultMail($order, $evalTypeStr));
                }
            } catch (\Throwable $e) {
                \Log::error('Expert Valuation Notification Failed: ' . $e->getMessage());
            }

            // FCM Notification to Customer
            $tokens = $order->user->getFcmTokens();
            if (!empty($tokens)) {
                $isAr = ($order->user->preferred_language ?? 'ar') === 'ar';
                $fcmTitle = $order->objection_reason
                    ? ($isAr ? 'تم تعديل السعر بناءً على اعتراضك 🎯' : 'Price adjusted based on objection')
                    : ($isAr ? 'تم تقييم سلعتك بنجاح' : 'Your item has been successfully evaluated');
                $fcmBody = $order->objection_reason
                    ? ($isAr ? "قام الخبير بمراجعة اعتراضك وتعديل السعر لطلبك رقم {$order->id} ليصبح " . number_format($expertPrice, 0) . " ريال. تفضل بالاطلاع على التفاصيل." : "The expert reviewed your objection and adjusted the price for order {$order->id} to " . number_format($expertPrice, 0) . " SAR.")
                    : ($isAr ? "تم تقييم طلبك رقم {$order->id} وإرسال التقرير/ الفاتورة بنجاح. تفضل اطلع عليه الآن" : "Your order {$order->id} has been evaluated and the report/invoice sent successfully. Please check it now.");

                $this->notifyByFirebase(
                    $fcmTitle,
                    $fcmBody,
                    $tokens,
                    ['data' => ['user_id' => $order->user_id, 'order_id' => $order->id, 'type' => 'order_evaluated_expert']]
                );
            }

            $successMsg = 'تم تقييم الأوردر بنجاح وبشرنا العميل بالنتيجة!';
        }

        // ─── شكر الخبير على إنجاز التثمين وإرسال نسخة الفاتورة ────────────
        $expertInvoiceLink = \Illuminate\Support\Facades\URL::signedRoute('valuation-order.pdf', ['order' => $order->id]);

        // WhatsApp للخبير مع رابط الفاتورة
        try {
            if ($user->phone) {
                $whatsapp = app(\App\Services\WhatsAppService::class);
                $thankMsg = \App\Services\WhatsAppService::getTemplate('expert_order_done', ['id' => $order->id]);
                $thankMsg .= \App\Services\WhatsAppService::formatActionLink('اعرض نسخة الفاتورة والتقرير', $expertInvoiceLink, '📄');
                $whatsapp->sendMessage($user->phone, $thankMsg);
            }
        } catch (\Throwable $e) {
            \Log::error('Expert Thank-You WhatsApp Failed: ' . $e->getMessage());
        }

        // إيميل للخبير مع نسخة من الفاتورة
        if ($user->email) {
            try {
                Mail::to($user->email)->send(new \App\Mail\SystemNotificationMail(
                    "نسخة من فاتورة وتقرير التثمين للطلب رقم {$order->id}",
                    "كفو  خبير ثمن  ( الوافي ) .. أتممت تثمين الطلب رقم {$order->id} بنجاح وتم إبلاغ العميل بالنتيجة .. يمكنك الاطلاع على نسخة الفاتورة والتقرير من الرابط أدناه",
                    $expertInvoiceLink,
                    'عرض نسخة الفاتورة'
                ));
            } catch (\Throwable $e) {
                \Log::error('Expert Valuation Email Failed: ' . $e->getMessage());
            }
        }

        // FCM push للخبير
        $expertTokens = $user->getFcmTokens();
        if (!empty($expertTokens)) {
            $this->notifyByFirebase(
                lang('أحسنت! 🎉 تم إرسال التثمين للعميل', 'Well done! 🎉 Valuation sent to client', request()),
                lang("أتممت تثمين الطلب رقم {$order->id} بنجاح. شكراً على دقتك واحترافيتك.", "You've successfully completed evaluation for order {$order->id}. Thank you for your professionalism.", request()),
                $expertTokens,
                ['data' => ['user_id' => $user->id, 'order_id' => $order->id, 'type' => 'expert_evaluation_done']]
            );
        }

        return back()
            ->with('success', $successMsg)
            ->with('wallet_alert', 'راجع محفظتك تم إضافة رصيدك بنجاح');
    }

    public function thamnEvaluate(Request $request, Order $order, ThamnEvaluationService $evaluationService)
    {
        $request->validate([
            'thamn_reasoning' => 'nullable|string|max:5000',
        ]);

        $evaluationService->runThamnValuation($order);

        if (!$order->thamn_price) {
            return back()->with('error', 'يجب وجود تقييم AI وتقييم خبير أولاً');
        }

        $order->update([
            'thamn_reasoning' => $request->thamn_reasoning,
            'total_price' => $order->thamn_price, // السعر النهائي
            'status' => 'estimated', // Update status so customer can see it
        ]);

        $order->user->notify(new OrderEvaluated($order, 'thamn'));

        // Notify Customer via WhatsApp
        try {
            if ($order->user->phone) {
                $whatsapp = app(\App\Services\WhatsAppService::class);
                $customerName = $order->user->first_name ?: 'عميلنا العزيز';
                $msg = "أبشر بالخير يا {$customerName} .. تقييم طلبك رقم {$order->id} صار جاهز الحين!\n\n"
                    . "📱 تفضل بالدخول على تطبيق ثمن وشوف تفاصيل التقييم والتقرير المعتمد.\n\n"
                    . "- فريق ثمن";
                $whatsapp->sendMessage($order->user->phone, $msg);

                // إرسال استبيان رضا العميل عبر الواتساب فور اعتماد ثمن
                $this->sendCustomerSatisfactionSurvey($order);
            }
        } catch (\Throwable $e) {
            \Log::error('Thamn Evaluation WhatsApp Failed: ' . $e->getMessage());
        }

        // Notify Expert with Invoice copy if assigned
        if ($order->expert) {
            $expertInvoiceLink = \Illuminate\Support\Facades\URL::signedRoute('valuation-order.pdf', ['order' => $order->id]);
            if ($order->expert->phone) {
                try {
                    $whatsapp = app(\App\Services\WhatsAppService::class);
                    $expertThank = \App\Services\WhatsAppService::getTemplate('expert_order_done', ['id' => $order->id]);
                    $expertThank .= \App\Services\WhatsAppService::formatActionLink('اعرض نسخة الفاتورة والتقرير', $expertInvoiceLink, '📄');
                    $whatsapp->sendMessage($order->expert->phone, $expertThank);
                } catch (\Throwable $e) {
                    \Log::error('Thamn Evaluation Expert WhatsApp Failed: ' . $e->getMessage());
                }
            }

            if ($order->expert->email) {
                try {
                    Mail::to($order->expert->email)->send(new \App\Mail\SystemNotificationMail(
                        "نسخة من فاتورة وتقرير التثمين المعتمد للطلب رقم {$order->id}",
                        "تم اعتماد التثمين النهائي للطلب رقم {$order->id} بنجاح .. يمكنك الاطلاع على نسخة الفاتورة والتقرير المعتمد من الرابط أدناه",
                        $expertInvoiceLink,
                        'عرض نسخة الفاتورة'
                    ));
                } catch (\Throwable $e) {
                    \Log::error('Thamn Evaluation Expert Email Failed: ' . $e->getMessage());
                }
            }
        }

        // FCM Notification to Customer
        $tokens = $order->user->getFcmTokens();
        if (!empty($tokens)) {
            $isAr = ($order->user->preferred_language ?? 'ar') === 'ar';
            $this->notifyByFirebase(
                $isAr ? 'تم اعتماد التقييم النهائي' : 'Final evaluation approved',
                $isAr 
                    ? "تم اعتماد التقييم النهائي لمنتجك رقم {$order->id} بنجاح. تفضل اطلع عليه الآن" 
                    : "The final evaluation for your product {$order->id} has been approved successfully. Please check it now.",
                $tokens,
                ['data' => ['user_id' => $order->user_id, 'order_id' => $order->id, 'type' => 'order_evaluated_thamn']]
            );
        }

        return back()->with('success', 'تم اعتماد تقييم ثمن بنجاح');
    }

    // OrderController.php
    public function assignExpert(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
        ]);

        $order = Order::findOrFail($request->order_id);

        if ($order->expert_id && $order->expert_id != auth()->id()) {
            return response()->json(['status' => false, 'message' => 'هذا الطلب تم استلامه بالفعل من قبل خبير آخر']);
        }

        if ($order->isExpertWithdrawn(auth()->id())) {
            return response()->json([
                'status'  => false,
                'message' => 'عذراً، لقد تم سحب هذا الطلب منك سابقاً نظراً لتجاوز المهلة المحددة دون رد، ولا يمكنك استلامه مجدداً.'
            ], 403);
        }

        // تعيين الخبير الحالي على الأوردر
        $order->update([
            'expert_id' => auth()->id(),
            'status' => 'beingEstimated',
            'accepted_at' => now(),
            'expert_warning_sent' => false,
            'expert_progress_notified' => 0,
            'customer_progress_notified' => 0,
        ]);

        // Notify Other Experts & Customer & Current Expert
        try {
            $whatsapp = app(\App\Services\WhatsAppService::class);

            // 1. Notify Customer
            $customerMsg = \App\Services\WhatsAppService::getTemplate('order_evaluating_customer', ['id' => $order->id]);
            $whatsapp->sendMessage($order->user->phone, $customerMsg);

            // 2. Notify Current Expert (Urgency) — WhatsApp + Email with direct order link
            $expertMsg = \App\Services\WhatsAppService::getTemplate('order_accepted_expert', ['id' => $order->id]);
            $expertLink = \Illuminate\Support\Facades\URL::temporarySignedRoute(
                'expert.auto-login',
                now()->addDays(7),
                ['user' => auth()->id(), 'redirect' => route('orders.show', $order->id)]
            );
            if (auth()->user()->phone) {
                $expertWhatsappMsg = $expertMsg . \App\Services\WhatsAppService::formatActionLink('الدخول لتقييم الطلب', $expertLink, '📝');
                $whatsapp->sendMessage(auth()->user()->phone, $expertWhatsappMsg);
            }
            if (auth()->user()->email) {
                try {
                    Mail::to(auth()->user()->email)->send(new \App\Mail\SystemNotificationMail(
                        "تم استلام الطلب رقم {$order->id} — رابط الدخول للتقييم",
                        $expertMsg,
                        $expertLink,
                        'الدخول لتقييم الطلب'
                    ));
                } catch (\Throwable $mailEx) {
                    \Log::error('AssignExpert Current Expert Email Failed: ' . $mailEx->getMessage());
                }
            }

            // 3. Notify Other Experts in same category (exclude current expert and any previously withdrawn experts)
            $this->notifyOtherExpertsOrderTaken($order, auth()->id());

            // Notify Customer via Notification
            $order->user->notify(new OrderAcceptedByExpertNotification($order));

            // Notify Customer via FCM
            $tokens = $order->user->getFcmTokens();
            if (!empty($tokens)) {
                $isAr = ($order->user->preferred_language ?? 'ar') === 'ar';
                $this->notifyByFirebase(
                    $isAr ? 'جار تقييم سلعتك' : 'Your item is being evaluated',
                    $isAr 
                        ? "استلم خبيرنا طلبك رقم {$order->id} وراح تجيك النتيجة اقرب وقت" 
                        : "Our expert has received your order {$order->id}. You will receive the result as soon as possible.",
                    $tokens,
                    ['data' => ['user_id' => $order->user_id, 'order_id' => $order->id, 'type' => 'order_accepted_expert']]
                );
            }

            // Notify Customer via Email
            Mail::to($order->user->email)->send(new \App\Mail\SystemNotificationMail(
                'بدينا العمل على طلبك!',
                "جاري العمل على طلبك رقم {$order->id}، وراح يوصلك الرد خلال ٢٤ ساعة كحد أقصى.",
                route('orders.show', $order->id)
            ));

        } catch (\Exception $e) {
            \Log::error('Assign Expert Notifications Failed: ' . $e->getMessage());
        }

        return response()->json(['status' => true, 'message' => 'تم تعيين الأوردر لك، شد حيلك بالتقييم!']);
    }

    /**
     * إرسال رسالة اعتذار لباقي خبراء القسم (واتساب + بريد) عند استلام أو اعتماد الطلب من خبير آخر
     * مع حماية كل خبير بـ try/catch مستقل ومنع التكرار لنفس الطلب والخبير
     */
    private function notifyOtherExpertsOrderTaken(Order $order, int $claimingExpertId): void
    {
        try {
            $excludedIds = $order->getWithdrawnExpertIds();
            $excludedIds[] = $claimingExpertId;

            $others = \App\Models\User::role('expert')
                ->where('category_id', $order->category_id)
                ->whereNotIn('id', array_unique($excludedIds))
                ->get();

            if ($others->isEmpty()) {
                return;
            }

            $whatsapp  = app(\App\Services\WhatsAppService::class);
            $othersMsg = \App\Services\WhatsAppService::getTemplate('order_accepted_other', ['id' => $order->id]);

            foreach ($others as $other) {
                $dedupKey = "thamn_other_expert_taken_{$order->id}_{$other->id}";
                if (!\Illuminate\Support\Facades\Cache::add($dedupKey, true, now()->addHours(24))) {
                    continue;
                }

                if (!empty($other->phone)) {
                    try {
                        $whatsapp->sendMessage($other->phone, $othersMsg);
                    } catch (\Throwable $waEx) {
                        \Log::error("Notify Other Expert WhatsApp Failed (order #{$order->id}, expert #{$other->id}): " . $waEx->getMessage());
                    }
                }

                if (!empty($other->email) && filter_var($other->email, FILTER_VALIDATE_EMAIL)) {
                    try {
                        Mail::to($other->email)->send(new \App\Mail\SystemNotificationMail(
                            'معوض خير.. الطلب استلمه غيرك',
                            "الطلب رقم {$order->id} استلمه خبير ثاني. خلك قريب للطلبات الجاية يا بطل.",
                            route('orders.index')
                        ));
                    } catch (\Throwable $mailEx) {
                        \Log::error("Notify Other Expert Email Failed (order #{$order->id}, expert #{$other->id}): " . $mailEx->getMessage());
                    }
                }
            }
        } catch (\Throwable $e) {
            \Log::error("notifyOtherExpertsOrderTaken failed for order #{$order->id}: " . $e->getMessage());
        }
    }

    public function updatePrice(Request $request, Order $order)
    {
        if (!auth()->user()->hasRole('expert')) {
            abort(403);
        }



        $request->validate([
            'total_price' => 'required|numeric|min:0'
        ]);

        $order->update([
            'total_price' => $request->total_price,
            'status' => 'estimated',
            'expert_id' => auth()->id()
        ]);

        return back()->with('success', 'تم تقييم السعر بنجاح');
    }




    public function aiEvaluate(Order $order)
    {
        // التأكد إن المستخدم أدمن أو سوبر أدمن
        if (!auth()->user()->hasAnyRole(['admin', 'superadmin'])) {
            abort(403, 'غير مسموح لك بهذا الإجراء');
        }

        // زيادة عداد إعادة التقييم إذا كان هناك تقييم سابق
        if ($order->ai_price) {
            $order->increment('re_evaluation_count');
        }

        try {
            @set_time_limit(180);
            // إعادة تقييم يدوية من لوحة الأدمن: إعادة توليد الصور + بدون إرسال أي رسائل أو إشعارات للخبراء أو العميل
            $aiResult = app(\App\Services\ThamnEvaluationService::class)->runAiEvaluation($order, null, true, false);
            $order->refresh();

            if (!empty($order->ai_price) && (float) $order->ai_price > 0) {
                $aiPrice = (float) $order->ai_price;
                $aiMin = (float) ($order->ai_min_price ?: round($aiPrice * 0.93));
                $aiMax = (float) ($order->ai_max_price ?: round($aiPrice * 1.07));
                if ($aiMin <= 0 || $aiMin >= $aiPrice) {
                    $aiMin = round($aiPrice * 0.93);
                }
                if ($aiMax <= 0 || $aiMax <= $aiPrice) {
                    $aiMax = round($aiPrice * 1.07);
                }

                $syncUpdates = [
                    'ai_min_price' => $aiMin,
                    'ai_max_price' => $aiMax,
                    'total_price' => ($order->evaluation_type !== 'ai' && (float) ($order->expert_price ?? 0) > 0 && (float) $order->expert_price >= ($aiPrice / 10))
                        ? (float) $order->expert_price
                        : $aiPrice,
                ];

                // مزامنة سعر الخبير إذا كانت الباقة ذكية (ai) أو إذا كان سعر الخبير/نطاقه معطوباً (مثل 30.00 أو 0.00 - 0.00)
                $existingExpertPrice = (float) ($order->expert_price ?? 0);
                $existingExpertMin = (float) ($order->expert_min_price ?? 0);
                $existingExpertMax = (float) ($order->expert_max_price ?? 0);
                $expertIsBroken = $existingExpertPrice > 0 && (
                    $existingExpertPrice < ($aiPrice / 10) ||
                    $existingExpertMin <= 0 ||
                    $existingExpertMax <= 0
                );

                if (($order->evaluation_type === 'ai' && $order->expert_id) || $expertIsBroken) {
                    $syncUpdates['expert_price'] = $aiPrice;
                    $syncUpdates['expert_min_price'] = $aiMin;
                    $syncUpdates['expert_max_price'] = $aiMax;
                }

                // مزامنة سعر ثمّن إذا كان معطوباً أو بدون نطاق
                $existingThamnPrice = (float) ($order->thamn_price ?? 0);
                if ($existingThamnPrice > 0 && (
                    $existingThamnPrice < ($aiPrice / 10) ||
                    (float) ($order->thamn_min_price ?? 0) <= 0 ||
                    (float) ($order->thamn_max_price ?? 0) <= 0
                )) {
                    $syncUpdates['thamn_price'] = $aiPrice;
                    $syncUpdates['thamn_min_price'] = $aiMin;
                    $syncUpdates['thamn_max_price'] = $aiMax;
                }

                $order->update($syncUpdates);

                $newImgCount = $order->files()->where('type', 'image')->where('file_name', 'like', 'ai_generated_%')->count();
                $imgNote = $newImgCount > 0 ? " وتوليد {$newImgCount} صور جديدة مطابقة" : '';

                return back()->with('success', '✅ تم إعادة تقييم الطلب بالذكاء الاصطناعي بنجاح — السعر الاسترشادي: ' . number_format($aiPrice, 0) . ' ر.س (النطاق: ' . number_format($aiMin, 0) . ' - ' . number_format($aiMax, 0) . ' ر.س)' . $imgNote);
            }

            return back()->with('error', '⚠️ تعذر استخراج سعر التقييم من الذكاء الاصطناعي، يرجى مراجعة سجل الأخطاء (laravel.log) أو المحاولة مرة أخرى.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Manual aiEvaluate failed for order #{$order->id}: " . $e->getMessage());
            return back()->with('error', '❌ حدث خطأ أثناء تشغيل تقييم الذكاء الاصطناعي: ' . $e->getMessage());
        }
    }

    public function generateVirtualImage(Order $order)
    {
        try {
            $customPrompt = request('custom_prompt');
            $file = app(\App\Services\ThamnEvaluationService::class)->generateVirtualImageForOrder($order, $customPrompt, true);
            if ($file) {
                return back()->with('success', 'تم توليد الصورة الافتراضية بنجاح بواسطة الذكاء الاصطناعي وإرفاقها بالطلب.');
            }

            return back()->with('error', 'تعذر توليد الصورة من خادم الذكاء الاصطناعي، يرجى المحاولة مرة أخرى.');
        } catch (\Throwable $e) {
            return back()->with('error', 'حدث خطأ أثناء توليد الصورة: ' . $e->getMessage());
        }
    }

    /**
     * إرسال إشعار Firebase مخصص للعميل من لوحة تحكم الأدمن (مثلاً بعد إعادة تقييم الطلب أو تصحيح السعر)
     */
    public function sendCustomCustomerNotification(Request $request, Order $order)
    {
        if (!auth()->user()->hasAnyRole(['admin', 'superadmin'])) {
            abort(403, 'غير مسموح لك بهذا الإجراء');
        }

        $validated = $request->validate([
            'title' => 'required|string|max:150',
            'body'  => 'required|string|max:1000',
        ]);

        if (!$order->user) {
            return back()->with('error', '⚠️ لا يوجد عميل مرتبط بهذا الطلب.');
        }

        $title = trim($validated['title']);
        $body  = trim($validated['body']);

        // حفظ نسخة في جدول الإشعارات داخل التطبيق حتى تظهر للعميل في قائمة الإشعارات
        try {
            \Illuminate\Support\Facades\DB::table('notifications')->insert([
                'id'              => (string) \Illuminate\Support\Str::uuid(),
                'type'            => 'App\\Notifications\\OrderEvaluated',
                'notifiable_type' => get_class($order->user),
                'notifiable_id'   => $order->user_id,
                'data'            => json_encode([
                    'title'    => $title,
                    'body'     => $body,
                    'message'  => $body,
                    'order_id' => $order->id,
                    'type'     => 'order_re_evaluated',
                ], JSON_UNESCAPED_UNICODE),
                'read_at'         => null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        } catch (\Throwable $eDb) {
            \Illuminate\Support\Facades\Log::warning("Failed saving custom notification to DB for order #{$order->id}: " . $eDb->getMessage());
        }

        $tokens = array_values(array_filter((array) $order->user->getFcmTokens()));
        if (empty($tokens)) {
            return back()->with('warning', '⚠️ تم حفظ الإشعار داخل التطبيق، لكن لا يوجد جهاز (FCM Token) مسجّل لهذا العميل حالياً لإرسال إشعار فوري.');
        }

        try {
            $this->notifyByFirebase(
                $title,
                $body,
                $tokens,
                [
                    'data' => [
                        'user_id'  => $order->user_id,
                        'order_id' => $order->id,
                        'type'     => 'order_re_evaluated',
                    ],
                ]
            );

            return back()->with('success', '✅ تم إرسال إشعار Firebase للعميل بنجاح.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Custom FCM failed for order #{$order->id}: " . $e->getMessage());
            return back()->with('error', '❌ تعذر إرسال إشعار Firebase: ' . $e->getMessage());
        }
    }

    /**
     * Send organized WhatsApp & Email reply to customer regarding their objection
     */
    public function replyObjection(Request $request, Order $order)
    {
        $request->validate([
            'reply_message' => 'required|string|max:3000',
        ]);

        $replyText = $request->reply_message;

        // Save reply in database
        $order->update([
            'objection_admin_reply' => $replyText,
            'objection_replied_at' => now(),
        ]);

        $customer = $order->user;
        $sentWhatsapp = false;
        $sentEmail = false;

        // 1. Send WhatsApp message to Customer
        if ($customer && $customer->phone) {
            try {
                $sentWhatsapp = app(\App\Services\WhatsAppService::class)->sendMessage($customer->phone, $replyText);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Admin Objection Reply WhatsApp Failed: ' . $e->getMessage());
            }
        }

        // 2. Send Email to Customer
        if ($customer && $customer->email) {
            try {
                \Illuminate\Support\Facades\Mail::to($customer->email)->send(new \App\Mail\SystemNotificationMail(
                    "رد إدارة ثمن بخصوص احتجاجك على الطلب {$order->id} ⚖️",
                    $replyText,
                    route('orders.show', $order->id),
                    'عرض تفاصيل الطلب'
                ));
                $sentEmail = true;
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Admin Objection Reply Email Failed: ' . $e->getMessage());
            }
        }

        // 3. Send FCM Notification to Customer
        if ($customer) {
            $tokens = $customer->getFcmTokens();
            if (!empty($tokens)) {
                $isAr = ($customer->preferred_language ?? 'ar') === 'ar';
                $this->notifyByFirebase(
                    $isAr ? 'رد جديد على احتجاجك' : 'New reply to your objection',
                    $isAr ? "قامت إدارة ثمن بالرد على احتجاجك للطلب رقم {$order->id}" : "Thamn management has replied to your objection for order {$order->id}",
                    $tokens,
                    ['data' => ['order_id' => $order->id, 'type' => 'objection_replied']]
                );
            }
        }

        $notice = 'تم تسجيل الرد بنجاح';
        if ($sentWhatsapp && $sentEmail) {
            $notice .= ' وإرساله للعميل عبر واتساب والبريد الإلكتروني 🚀';
        } elseif ($sentWhatsapp) {
            $notice .= ' وإرساله للعميل عبر واتساب 🚀';
        } elseif ($sentEmail) {
            $notice .= ' وإرساله للعميل عبر البريد الإلكتروني 🚀';
        }

        return redirect()->back()->with('success', $notice);
    }

    /**
     * Send structured WhatsApp, Email and FCM to customer after expert resolves their objection
     */
    private function notifyCustomerObjectionResolution(Order $order, string $action, float $finalPrice, ?string $replyText): void
    {
        $customer = $order->user;
        $priceFormatted = number_format($finalPrice, 0) . ' ريال';

        // 1. WhatsApp
        if ($customer && $customer->phone) {
            $customerName = $customer->first_name ?: 'عميلنا العزيز';
            if ($action === 'keep_previous') {
                $msg = "يا هلا بك يا {$customerName} .. قام خبير منصة ثمن بمراجعة طلبك رقم {$order->id} واعتراضك المسجل 🔍\n\n"
                    . "بعد التدقيق والمقارنة الدقيقة مع معطيات السوق، قرر الخبير *تثبيت التقييم السابق: {$priceFormatted}*\n\n"
                    . ($replyText ? "📝 *توضيح الخبير:*\n{$replyText}\n\n" : "")
                    . "📱 تفضل بالدخول للتطبيق للاطلاع على تفاصيل التقرير الكامل.\n\n- فريق ثمن";
            } else {
                $msg = "يا هلا بك يا {$customerName} .. تم اعتماد نتيجة مراجعة طلبك رقم {$order->id} من قِبل خبير ثمن المعتمد بنجاح 🎯\n\n"
                    . "💰 *السعر المعتمد النهائي: {$priceFormatted}*\n\n"
                    . ($replyText ? "📝 *ملاحظات وتوضيح الخبير:*\n{$replyText}\n\n" : "")
                    . "📱 تفضل بالدخول للتطبيق للاطلاع على تفاصيل التقرير والشهادة المحدثة.\n\n- فريق ثمن";
            }
            try {
                app(\App\Services\WhatsAppService::class)->sendMessage($customer->phone, $msg);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Expert Objection WhatsApp Failed: ' . $e->getMessage());
            }
        }

        // 2. Email
        if ($customer && $customer->email) {
            try {
                \Illuminate\Support\Facades\Mail::to($customer->email)->send(new \App\Mail\SystemNotificationMail(
                    "نتيجة مراجعة اعتراضك على الطلب {$order->id} من خبير ثمن ⚖️",
                    ($action === 'keep_previous' 
                        ? "قام خبير ثمن بمراجعة اعتراضك وتقرر تثبيت السعر السابق ({$priceFormatted}).\n" . ($replyText ? "توضيح الخبير: {$replyText}" : "")
                        : "تم اعتماد تعديل التقييم للطلب {$order->id} ليصبح ({$priceFormatted}).\n" . ($replyText ? "توضيح الخبير: {$replyText}" : "")
                    ),
                    route('orders.show', $order->id),
                    'عرض تفاصيل الطلب'
                ));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Expert Objection Email Failed: ' . $e->getMessage());
            }
        }

        // 3. FCM
        if ($customer) {
            $tokens = $customer->getFcmTokens();
            if (!empty($tokens)) {
                $isAr = ($customer->preferred_language ?? 'ar') === 'ar';
                $this->notifyByFirebase(
                    $isAr ? 'تمت مراجعة اعتراضك من الخبير' : 'Your objection has been reviewed',
                    $action === 'keep_previous'
                        ? ($isAr ? "قام خبير ثمن بمراجعة طلبك وتثبيت التقييم على {$priceFormatted}" : "Expert reviewed your order and confirmed price at {$priceFormatted}")
                        : ($isAr ? "قام خبير ثمن باعتماد السعر المحدث ليصبح {$priceFormatted}" : "Expert approved adjusted price at {$priceFormatted}"),
                    $tokens,
                    ['data' => ['order_id' => $order->id, 'type' => 'objection_resolved']]
                );
            }
        }
    }

    /**
     * Send Customer Satisfaction Survey via WhatsApp.
     */
    public function sendCustomerSatisfactionSurvey(Order $order): void
    {
        try {
            if (!$order->user || empty($order->user->phone) || $order->survey_sent_at) {
                return;
            }

            $whatsapp = app(\App\Services\WhatsAppService::class);
            $customerName = trim($order->user->first_name . ' ' . $order->user->last_name) ?: 'عميلنا العزيز';

            // Generate signed quick-rating link valid for 30 days
            $rateUrl = \Illuminate\Support\Facades\URL::signedRoute('orders.rate.show', ['order' => $order->id]);

            $msg = \App\Services\WhatsAppService::getTemplate('customer_satisfaction_survey', [
                'id'   => $order->id,
                'name' => $customerName,
            ]);

            $msg .= \App\Services\WhatsAppService::formatActionLink('التقييم السريع خلال 5 ثوانٍ', $rateUrl, '⚡');

            $whatsapp->sendMessage($order->user->phone, $msg);

            $order->update(['survey_sent_at' => now()]);
        } catch (\Throwable $e) {
            \Log::error("Sending Customer Survey WhatsApp Failed (Order {$order->id}): " . $e->getMessage());
        }
    }
}

