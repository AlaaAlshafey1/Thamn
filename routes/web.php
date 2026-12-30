<?php

use App\Http\Controllers\Admin\AboutController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\AppPageController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WithdrawalController;
use App\Http\Controllers\RefundRequestController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\QuestionStepController;
use App\Http\Controllers\TapPaymentController;
use App\Http\Controllers\TermConditionController;
use App\Http\Controllers\API\PaymentController;
use App\Http\Controllers\ColorController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\HomeStepController;
use App\Http\Controllers\IntroController;
use App\Http\Controllers\BannerController;

use App\Http\Controllers\ArbitratorDeclarationController;

Route::get('/', [App\Http\Controllers\PublicPageController::class, 'index'])->name('home');

// Public Pages for App Store Compliance
Route::get('/privacy-policy', [App\Http\Controllers\PublicPageController::class, 'privacy'])->name('public.privacy');
Route::get('/terms-conditions', [App\Http\Controllers\PublicPageController::class, 'terms'])->name('public.terms');
Route::get('/about-us', [App\Http\Controllers\PublicPageController::class, 'about'])->name('public.about');
Route::get('/contact-us', [App\Http\Controllers\PublicPageController::class, 'contact'])->name('public.contact');
Route::post('/contact-us', [App\Http\Controllers\PublicPageController::class, 'submitContact'])->name('public.contact.submit');

// Expert Registration
Route::get('/experts/agreement/preview', [App\Http\Controllers\ExpertRegistrationController::class, 'previewAgreement'])->name('experts.agreement.preview');
Route::get('/experts/register', [App\Http\Controllers\ExpertRegistrationController::class, 'showForm'])->name('experts.register');
Route::post('/experts/register', [App\Http\Controllers\ExpertRegistrationController::class, 'register'])->name('experts.register.submit');

// Dynamic Expert Membership Card (publicly viewable via QR code & shareable link)
Route::get('/experts/{user}/membership-card', [App\Http\Controllers\UserController::class, 'membershipCard'])->name('experts.membership-card');
Route::get('/experts/{user}/membership-card/pdf', [App\Http\Controllers\UserController::class, 'membershipCardPdf'])->name('experts.membership-card.pdf');

// Expert Login (OTP)
Route::get('/expert/login', [App\Http\Controllers\Auth\ExpertLoginController::class, 'showForm'])->name('expert.login');
Route::post('/expert/login/send-otp', [App\Http\Controllers\Auth\ExpertLoginController::class, 'sendOtp'])->name('expert.login.send-otp')->middleware('guest');
Route::post('/expert/login/verify-otp', [App\Http\Controllers\Auth\ExpertLoginController::class, 'verifyOtp'])->name('expert.login.verify-otp')->middleware('guest');
Route::get('/expert/auto-login/{user}', [App\Http\Controllers\Auth\ExpertLoginController::class, 'autoLogin'])->name('expert.auto-login')->middleware('signed');

// Short links used in WhatsApp messages (redirect to the original signed URL)
Route::get('/l/{code}', [App\Http\Controllers\ShortLinkController::class, 'redirect'])->name('short.link')->where('code', '[a-z0-9]+');

// Customer Satisfaction Survey 1-Click Rating
Route::get('/rate/order/{order}', [\App\Http\Controllers\OrderRatingController::class, 'show'])
    ->name('orders.rate.show');
Route::post('/rate/order/{order}', [\App\Http\Controllers\OrderRatingController::class, 'submit'])
    ->name('orders.rate.submit');

// ======= إقرار السرية للمحكمين المستقلين =======
Route::prefix('declaration')->group(function () {
    Route::get('/{token}', [ArbitratorDeclarationController::class, 'show'])->name('declaration.show');
    Route::post('/{token}', [ArbitratorDeclarationController::class, 'submit'])->name('declaration.submit');
    Route::get('/{token}/success', [ArbitratorDeclarationController::class, 'success'])->name('declaration.success');
    Route::get('/{token}/download', [ArbitratorDeclarationController::class, 'download'])->name('declaration.download');
});

Route::get('/dashboard', function () {
    if (auth()->check() && auth()->user()->hasRole('expert')) {
        $user = auth()->user();
        $stats = [
            'orders_completed' => $user->expertOrders()->whereIn('status', ['estimated', 'finished', 'completed'])->count(),
            'balance'          => $user->expert_balance ?? 0,
            'pending_orders'   => $user->expertOrders()->where('status', 'beingEstimated')->count(),
            'orders_count'     => $user->expertOrders()->count(),
        ];
        $recentOrders = $user->expertOrders()->latest()->take(5)->get();
        return view('layouts.expert-dashboard', compact('stats', 'recentOrders'));
    }
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

// Moyasar: صفحة وسيطة يوجَّه إليها المستخدم بعد الدفع (من الويب)
Route::get(
    '/payment/order/{orderId}',
    [PaymentController::class, 'redirect']
)->name('payment.redirect');

// Moyasar: مسار وسيط للتعامل مع نتيجة الدفع وتوجيهها للمسارات القديمة الخاصة بـ Tap
Route::get('/moyasar/callback', function (\Illuminate\Http\Request $request) {
    $status = $request->query('status'); // paid, failed, etc.
    $id = $request->query('id'); // pay_xxx

    if ($status === 'paid') {
        return redirect()->to(url('/payment/callback/package_sucess?id=' . $id . '&status=' . $status));
    } else {
        return redirect()->to(url('/payment/callback/package_error?id=' . $id . '&status=' . $status));
    }
})->name('moyasar.callback');

// Moyasar: صفحة الدفع المستضافة عندنا (مؤمنة برابط مشفر)
Route::get('/moyasar/checkout/{orderId}', function ($orderId) {
    $order = \App\Models\Order::with('user')->findOrFail($orderId);
    $callbackUrl = url("/moyasar/callback");
    return view('payment.moyasar_checkout', compact('order', 'callbackUrl'));
})->name('moyasar.checkout')->middleware('signed');

// Moyasar: صفحة معاينة واختبار التصميم للتطوير (بدون قيود التوقيع وتدعم الأوردرات التجريبية)
Route::get('/test/moyasar-preview/{orderId?}', function ($orderId = 10) {
    try {
        $order = \App\Models\Order::with('user')->find($orderId);
    } catch (\Throwable $e) {
        $order = null;
    }

    if (!$order) {
        $order = new \App\Models\Order([
            'total_price' => 30.00,
            'status' => 'notPaid',
        ]);
        $order->id = $orderId;
    }

    $callbackUrl = url("/moyasar/callback");
    return view('payment.moyasar_checkout', compact('order', 'callbackUrl'));
})->name('test.moyasar.preview');

// Routes قديمة محفوظة للتوافق (يمكن حذفها لاحقاً)
Route::get('/payment/callback/package_sucess', [PaymentController::class, 'callback'])->name('payment.callback');
Route::get('/payment/callback/package_error', [PaymentController::class, 'callback_error'])->name('payment.callback.failure');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::resource('roles', RoleController::class);
    Route::post('roles/import', [RoleController::class, 'import'])->name('roles.import');
    Route::get('roles/export', [RoleController::class, 'export'])->name('roles.export');
    Route::resource('users', controller: \App\Http\Controllers\UserController::class);

    Route::prefix('experts')->group(function () {
        Route::get('/', [UserController::class, 'experts'])->name('experts.index');
        Route::get('/create', [UserController::class, 'createExpert'])->name('experts.create');
        Route::get('/{user}', [\App\Http\Controllers\UserController::class, 'showExpert'])
            ->name('experts.show');
        Route::post('/store', [UserController::class, 'storeExpert'])->name('experts.store');
        Route::get('/{user}/edit', [UserController::class, 'editExpert'])->name('experts.edit');
        Route::put('/{user}', [UserController::class, 'updateExpert'])->name('experts.update');

        // ======= إقرار السرية والتفعيل وبطاقة العضوية =======
        Route::post('/{user}/send-declaration', [UserController::class, 'sendDeclaration'])->name('experts.sendDeclaration');
        Route::post('/{user}/activate', [UserController::class, 'toggleActivate'])->name('experts.activate');
        Route::post('/{user}/send-membership-card', [UserController::class, 'sendMembershipCard'])->name('experts.sendMembershipCard');
    });
    // Expert Routes
    Route::get('/withdrawals/create', [WithdrawalController::class, 'create'])->name('withdrawals.create');
    Route::post('/withdrawals', [WithdrawalController::class, 'store'])->name('withdrawals.store');
    Route::get('/withdrawals/my', [WithdrawalController::class, 'myWithdrawals'])->name('withdrawals.my');

    // Admin Routes
    Route::get('/withdrawals', [WithdrawalController::class, 'index'])->name('withdrawals.index');
    Route::get('/withdrawals/{id}/show', [WithdrawalController::class, 'show'])->name('withdrawals.show');
    Route::post('/withdrawals/{id}/approve', [WithdrawalController::class, 'approve'])->name('withdrawals.approve');
    Route::post('/withdrawals/{id}/reject', [WithdrawalController::class, 'reject'])->name('withdrawals.reject');

    // Refund Routes
    Route::get('/refunds', [RefundRequestController::class, 'index'])->name('refunds.index');
    Route::get('/refunds/create/{order}', [RefundRequestController::class, 'create'])->name('refunds.create');
    Route::post('/refunds', [RefundRequestController::class, 'store'])->name('refunds.store');
    Route::post('/refunds/{id}/process', [RefundRequestController::class, 'process'])->name('refunds.process');


    Route::post('categories/reorder', [CategoryController::class, 'reorder'])->name('categories.reorder');
    Route::resource('categories', CategoryController::class);
    Route::post('questions/duplicate-section', [QuestionController::class, 'duplicateSection'])->name('questions.duplicateSection');
    Route::resource('questions', QuestionController::class);
    Route::post('questions/reorder', [QuestionController::class, 'reorder'])->name('questions.reorder');
    Route::post('questions/toggle-active', [QuestionController::class, 'toggleActive'])->name('questions.toggleActive');
    Route::post('questions/{question}/duplicate', [QuestionController::class, 'duplicate'])->name('questions.duplicate');
    Route::post('questions/options/{option}/image', [QuestionController::class, 'updateOptionImage'])->name('questions.options.image');
    Route::post('questions/{question}/options/images', [QuestionController::class, 'bulkOptionImages'])->name('questions.options.bulkImages');
    Route::resource('app_pages', AppPageController::class);
    Route::resource('terms', TermConditionController::class);
    Route::resource('question_steps', QuestionStepController::class);
    Route::resource('contacts', ContactController::class);
    Route::prefix('pages')->group(function () {
        Route::get('{type?}', [PageController::class, 'index'])->name('pages.index');
        Route::get('create/{type?}', [PageController::class, 'create'])->name('pages.create');
        Route::post('store', [PageController::class, 'store'])->name('pages.store');
        Route::get('edit/{id}', [PageController::class, 'edit'])->name('pages.edit');
        Route::put('update/{id}', [PageController::class, 'update'])->name('pages.update');
        Route::delete('destroy/{id}', [PageController::class, 'destroy'])->name('pages.destroy');
    });
    Route::resource('faqs', FaqController::class);
    Route::resource('colors', ColorController::class);
    Route::resource('home_steps', HomeStepController::class);
    Route::resource('intros', IntroController::class);
    Route::resource('banners', BannerController::class);



    Route::get('orders', [OrderController::class, 'index'])
        ->name('orders.index');

    Route::get('orders/create', [OrderController::class, 'create'])
        ->name('orders.create');

    Route::get('orders/{order}', [OrderController::class, 'show'])
        ->name('orders.show');

    Route::post('orders/{order}/status', [OrderController::class, 'updateStatus'])
        ->name('orders.updateStatus');

    Route::post('/orders', [OrderController::class, 'store'])->name('orders.store');
    Route::post('orders/{order}/evaluate', [OrderController::class, 'expertEvaluate'])->name('orders.expert.evaluate');

    // Expert Notifications (Web Polling)
    Route::get('/expert/notifications', function () {
        $notifications = auth()->user()->notifications()->latest()->take(20)->get()->map(function ($n) {
            return [
                'id'         => $n->id,
                'title'      => $n->data['title'] ?? 'إشعار جديد',
                'message'    => $n->data['message'] ?? '',
                'order_id'   => $n->data['order_id'] ?? null,
                'type'       => $n->data['type'] ?? 'general',
                'read'       => !is_null($n->read_at),
                'time'       => $n->created_at->diffForHumans(),
            ];
        });
        $unread = auth()->user()->unreadNotifications()->count();
        return response()->json(['notifications' => $notifications, 'unread' => $unread]);
    })->name('expert.notifications.fetch')->middleware('auth');

    Route::post('/expert/notifications/{id}/read', function ($id) {
        $n = auth()->user()->notifications()->where('id', $id)->first();
        if ($n) $n->markAsRead();
        return response()->json(['ok' => true]);
    })->name('expert.notifications.read')->middleware('auth');

    Route::post('/expert/notifications/read-all', function () {
        auth()->user()->unreadNotifications->markAsRead();
        return response()->json(['ok' => true]);
    })->name('expert.notifications.readAll')->middleware('auth');
    Route::post('/orders/{order}/price', [OrderController::class, 'updatePrice'])
        ->name('orders.updatePrice');

    Route::post('/orders/{order}/ai-evaluate', [OrderController::class, 'aiEvaluate'])
        ->name('orders.ai.evaluate');

    Route::post('/orders/{order}/notify-update', [OrderController::class, 'sendCustomCustomerNotification'])
        ->name('orders.notify.update');

    Route::post('/orders/{order}/generate-image', [OrderController::class, 'generateVirtualImage'])
        ->name('orders.generateImage');

    Route::get('payments', [TapPaymentController::class, 'index'])->name('payments.index');
    Route::get('payments/{payment}', [TapPaymentController::class, 'show'])->name('payments.show');
    Route::delete('payments/{payment}', [TapPaymentController::class, 'destroy'])->name('payments.destroy');

    Route::post('/orders/assign-expert', [OrderController::class, 'assignExpert'])->name('orders.assignExpert');

    Route::post(
        '/orders/{order}/thamn-evaluate',
        [OrderController::class, 'thamnEvaluate']
    )->name('orders.thamn.evaluate');

    // الرد على احتجاج العميل عبر واتساب وإيميل
    Route::post('/orders/{order}/objection-reply', [OrderController::class, 'replyObjection'])
        ->name('orders.objection.reply');

    // WhatsApp Settings
    Route::get('/whatsapp', [\App\Http\Controllers\Admin\WhatsAppController::class, 'index'])->name('admin.whatsapp.index');
    Route::post('/whatsapp/logout', [\App\Http\Controllers\Admin\WhatsAppController::class, 'logout'])->name('admin.whatsapp.logout');

    // Customer Satisfaction & Ratings (CSAT)
    Route::get('/ratings', [\App\Http\Controllers\Admin\RatingController::class, 'index'])->name('admin.ratings.index');
    Route::post('/ratings/{rating}/resolve', [\App\Http\Controllers\Admin\RatingController::class, 'resolve'])->name('admin.ratings.resolve');

    // Manual Notifications Center
    Route::get('/notifications-center', [\App\Http\Controllers\Admin\NotificationController::class, 'index'])->name('admin.notifications.index');
    Route::post('/notifications-center/send', [\App\Http\Controllers\Admin\NotificationController::class, 'send'])->name('admin.notifications.send');

    // Live Admin Activity Notifications (Header Bell + View All 10/10)
    Route::get('/admin/activity-notifications', [\App\Http\Controllers\Admin\ActivityNotificationController::class, 'index'])->name('admin.activity-notifications.index');
    Route::get('/admin/activity-notifications/feed', [\App\Http\Controllers\Admin\ActivityNotificationController::class, 'feed'])->name('admin.activity-notifications.feed');
    Route::post('/admin/activity-notifications/read', [\App\Http\Controllers\Admin\ActivityNotificationController::class, 'markRead'])->name('admin.activity-notifications.read');
    Route::post('/admin/activity-notifications/read-all', [\App\Http\Controllers\Admin\ActivityNotificationController::class, 'markAllRead'])->name('admin.activity-notifications.readAll');

    // AI Dashboard Route
    Route::post('/ai/ask', [\App\Http\Controllers\Admin\DashboardController::class, 'askAI'])->name('admin.ai.ask');

    // General Settings
    Route::get('/settings', [\App\Http\Controllers\Admin\SettingController::class, 'index'])->name('admin.settings.index');
    Route::post('/settings', [\App\Http\Controllers\Admin\SettingController::class, 'store'])->name('admin.settings.store');
    Route::post('/settings/app-versions', [\App\Http\Controllers\Admin\SettingController::class, 'updateAppVersions'])->name('admin.settings.app-versions');
    Route::post('/settings/expert-terms-popup', [\App\Http\Controllers\Admin\SettingController::class, 'updateExpertTermsPopup'])->name('admin.settings.expert-terms-popup');

    // Objection Reasons Management (أسباب الاحتجاج)
    Route::post('/settings/objection-reasons/form-title', [\App\Http\Controllers\Admin\ObjectionReasonController::class, 'updateFormTitle'])->name('admin.objection-reasons.form-title');
    Route::post('/settings/objection-reasons', [\App\Http\Controllers\Admin\ObjectionReasonController::class, 'store'])->name('admin.objection-reasons.store');
    Route::put('/settings/objection-reasons/{id}', [\App\Http\Controllers\Admin\ObjectionReasonController::class, 'update'])->name('admin.objection-reasons.update');
    Route::delete('/settings/objection-reasons/{id}', [\App\Http\Controllers\Admin\ObjectionReasonController::class, 'destroy'])->name('admin.objection-reasons.destroy');
    Route::post('/settings/objection-reasons/{id}/toggle', [\App\Http\Controllers\Admin\ObjectionReasonController::class, 'toggle'])->name('admin.objection-reasons.toggle');

    // AI Valuation Ratings
    Route::resource('ai-valuation-ratings', \App\Http\Controllers\Admin\AiValuationRatingController::class, ['as' => 'admin']);

});

Route::get('lang/{locale}', function ($locale) {
    if (in_array($locale, ['ar', 'en'])) {
        session(['locale' => $locale]);
        app()->setLocale($locale);
    }
    return redirect()->back();
})->name('change.language');

require __DIR__ . '/auth.php';


// =============================================
// DEV ONLY — Email Previews  (local env only)
// Visit: http://localhost:8000/preview/email/{name}
// =============================================
if (app()->environment('local')) {

    Route::get('/preview/email/{name?}', function ($name = 'otp') {
        app()->setLocale('ar');

        // Mock objects for templates that need DB models
        $fakeUser = new stdClass();
        $fakeUser->first_name = 'علاء';
        $fakeUser->last_name  = 'الشافعي';
        $fakeUser->email      = 'alaa@example.com';

        $fakeCategory = new stdClass();
        $fakeCategory->name_ar = 'سيارات فاخرة';
        $fakeCategory->name_en = 'Luxury Cars';

        $fakeOrder = new stdClass();
        $fakeOrder->id               = 2456;
        $fakeOrder->price            = 450;
        $fakeOrder->created_at       = now();
        $fakeOrder->category         = $fakeCategory;
        $fakeOrder->ai_min_price     = 38000;
        $fakeOrder->ai_max_price     = 46000;
        $fakeOrder->ai_price         = 42000;
        $fakeOrder->ai_reasoning     = 'السيارة بحالة ممتازة. الكيلومتراج منخفض نسبياً والمحرك بدون مشاكل. السوق الحالي يدعم هذا السعر.';
        $fakeOrder->user             = $fakeUser;
        $fakeOrder->re_evaluation_count = 0;

        $fakeWithdrawal = new stdClass();
        $fakeWithdrawal->amount     = 1250.00;
        $fakeWithdrawal->iban       = 'SA0380000000608010167519';
        $fakeWithdrawal->created_at = now();
        $fakeWithdrawal->user       = $fakeUser;

        $fakeArbitrator = new stdClass();
        $fakeArbitrator->full_name = 'محمد عبدالله';

        $fakeDeclaration = new stdClass();
        $fakeDeclaration->full_name = 'محمد عبدالله';
        $fakeDeclaration->pdf_path  = null;

        $templates = [
            'otp'                    => ['emails.otp',                    ['otp' => '35716', 'userName' => 'علاء']],
            'reset_password'         => ['emails.reset_password_otp',     ['otp' => '98341', 'userName' => 'علاء']],
            'welcome'                => ['emails.welcome',                 ['user' => $fakeUser, 'title' => 'مرحباً بك']],
            'expert_registration'    => ['emails.expert_registration',     ['user' => $fakeUser, 'password' => 'Secret@123']],
            'valuation_result'       => ['emails.valuation_result',        [
                'order' => $fakeOrder, 'evaluationType' => 'ai',
                'minPrice' => 38000, 'maxPrice' => 46000, 'recommendedPrice' => 42000,
                'reasoning' => $fakeOrder->ai_reasoning, 'categoryName' => 'سيارات فاخرة', 'canReEvaluate' => true,
            ]],
            'admin_withdrawal'       => ['emails.admin_withdrawal',        ['withdrawal' => $fakeWithdrawal]],
            'arbitrator_declaration' => ['emails.arbitrator_declaration',  ['arbitrator' => $fakeArbitrator, 'declarationUrl' => 'https://thmmn.net/sign']],
            'declaration_signed'     => ['emails.declaration_signed',      ['declaration' => $fakeDeclaration, 'downloadUrl' => 'https://thmmn.net/download']],
            'expert_valuation'       => ['emails.expert_valuation',        ['order' => $fakeOrder, 'expert' => $fakeUser]],
            'invoice'                => ['emails.invoice',                 ['order' => $fakeOrder]],
            'system_notification'    => ['emails.system_notification',     ['title' => 'إشعار تجريبي', 'messageBody' => 'هذا إشعار تجريبي من منصة ثمن للتأكد من أن كل شيء يعمل بشكل سليم.', 'actionUrl' => 'https://thmmn.net']],
            'expert_declaration'     => ['emails.expert_declaration',      ['arbitrator' => $fakeArbitrator, 'declarationUrl' => 'https://thmmn.net/sign']],
        ];

        if (!isset($templates[$name])) {
            abort(404, "Email template '{$name}' not found.");
        }

        [$view, $data] = $templates[$name];

        // Prepend the nav bar
        $nav = view('emails._preview_nav', ['name' => $name])->render();
        $email = view($view, $data)->render();
        return $nav . $email;

    })->name('preview.email');
}
