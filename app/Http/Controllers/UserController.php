<?php
namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\User;
use App\Models\Role;
use App\Models\ArbitratorDeclaration;
use App\Mail\ArbitratorDeclarationMail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Http\Request;

class UserController extends Controller
{
public function index()
{
    $users = User::doesntHave('roles')->get();

    return view('users.index', compact('users'));
}
public function experts(Request $request)
{
    $sort = $request->get('sort', 'desc') === 'asc' ? 'asc' : 'desc';

    $users = User::role('expert')
        ->with(['declaration', 'category'])
        ->withCount('expertOrders') // عدد الطلبات اللي قيمها
        ->orderBy('created_at', $sort)
        ->orderBy('id', $sort)
        ->get();

    return view('users.experts.index', compact('users', 'sort'));
}


    public function showExpert(User $user)
    {
        if (!$user->hasRole('expert')) {
            return redirect()->back()->with('error', 'هذا المستخدم ليس خبيرًا');
        }

        $orders = $user->expertOrders()->get();
        $ordersCount = $orders->count();
        $totalEarned = $ordersCount * 4;

        $bank = [
            'bank_name'      => $user->bank_name ?? 'مصرف الراجحي',
            'iban'           => $user->iban ?? 'SA0000000000000000000000',
            'account_number' => $user->account_number ?? '1234567890',
            'account_name'   => $user->first_name . ' ' . $user->last_name,
            'swift'          => $user->swift ?? 'RJHISARI',
        ];

        // جلب وثيقة الإقرار إن وجدت
        $user->load('declaration');

        return view('users.expert_show', compact('user', 'orders', 'ordersCount', 'totalEarned', 'bank'));
    }



    public function create()
    {
        $roles = Role::where("name","!=","superadmin")->get();
        return view('users.create', compact('roles'));
    }
    public function createExpert()
    {
        $categories = \App\Models\Category::all();
        $roles = Role::where("name","!=","superadmin")->get();
        return view('users.experts.create', compact('roles', 'categories'));
    }

    public function store(UserRequest $request)
    {
        $data = $request->validated();

        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $name = time() . '.' . $file->getClientOriginalExtension();
            $file->move(public_path('uploads/users'), $name);
            $data['image'] = $name;
        }

        $data['password'] = Hash::make($data['password']);
        $user = User::create($data);

        if ($request->role_id) {
            $user->assignRole(Role::find($request->role_id)->name);
        }

        return redirect()->route('users.index')->with('success', 'تم إضافة المستخدم بنجاح');
    }
public function storeExpert(UserRequest $request)
{
    $data = $request->validated();

    // رفع الصورة
    if ($request->hasFile('image')) {
        $file = $request->file('image');
        $name = time() . '.' . $file->getClientOriginalExtension();
        $file->move(public_path('uploads/users'), $name);
        $data['image'] = $name;
    }

    // رفع شهادة الخبرة (لو موجودة)
    if ($request->hasFile('experience_certificate')) {
        $file = $request->file('experience_certificate');
        $name = time() . '_cert.' . $file->getClientOriginalExtension();
        $file->move(public_path('uploads/experts/certificates'), $name);
        $data['experience_certificate'] = $name;
    }

    if (empty($data['membership_number'])) {
        unset($data['membership_number']);
    }

    $data['password'] = Hash::make($data['password']);

    $user = User::create($data);

    // Assign role expert
    try {
        $user->syncRoles(['expert']);
    } catch (\Exception $e) {
        \Log::warning('Failed assigning expert role: ' . $e->getMessage());
    }

    // Notify Expert via WhatsApp & Email (with Membership Card) if created as active
    if ($user->is_active) {
        $this->sendExpertActivationNotifications($user);
    }

    return redirect()->route('experts.index')->with('success', 'تم إضافة الخبير بنجاح');
}
    public function editExpert(User $user)
    {
        // لو مش خبير
        if (!$user->hasRole('expert')) {
            return redirect()->back()->with('error', 'هذا المستخدم ليس خبيرًا');
        }

        $categories = \App\Models\Category::all();
        $roles = Role::where("name","!=","superadmin")->get();
        return view('users.experts.edit', compact('user', 'roles', 'categories'));
    }
public function updateExpert(UserRequest $request, User $user)
{
    if (!$user->hasRole('expert')) {
        return redirect()->back()->with('error', 'هذا المستخدم ليس خبيرًا');
    }

    $data = $request->validated();

    if ($request->hasFile('image') && $request->file('image')->isValid()) {
        if ($user->image && file_exists(public_path('uploads/users/' . $user->image))) {
            unlink(public_path('uploads/users/' . $user->image));
        }
        $file = $request->file('image');
        $name = time() . '.' . $file->getClientOriginalExtension();
        $file->move(public_path('uploads/users'), $name);
        $data['image'] = $name;
    }

    if ($request->hasFile('experience_certificate')) {
        if ($user->experience_certificate && file_exists(public_path('uploads/experts/certificates/' . $user->experience_certificate))) {
            unlink(public_path('uploads/experts/certificates/' . $user->experience_certificate));
        }
        $file = $request->file('experience_certificate');
        $name = time() . '_cert.' . $file->getClientOriginalExtension();
        $file->move(public_path('uploads/experts/certificates'), $name);
        $data['experience_certificate'] = $name;
    }

    if (!empty($data['password'])) {
        $data['password'] = Hash::make($data['password']);
    } else {
        unset($data['password']);
    }

    if (empty($data['membership_number'])) {
        unset($data['membership_number']);
    }

    $wasActive = (bool) $user->is_active;
    $user->update($data);
    $user->refresh();

    // مزامنة المدينة مع وثيقة الإقرار إن وجدت
    if ($user->declaration && !empty($data['city'])) {
        $user->declaration->update(['city' => $data['city']]);
    }

    $user->syncRoles(['expert']); 

    // If activated now, send WhatsApp & Email with Membership Card PDF
    $successMsg = 'تم تحديث بيانات الخبير بنجاح';
    if (!$wasActive && (bool) $user->is_active) {
        $result = $this->sendExpertActivationNotifications($user);
        $channels = $result['channels'] ?? [];
        if (!empty($channels)) {
            $successMsg = '✅ تم تفعيل الخبير وإرسال بطاقة العضوية عبر: ' . implode(' و ', $channels);
        }
    }

    return redirect()->route('experts.index')->with('success', $successMsg);
}

    public function edit(User $user)
    {
        $roles = Role::where("name","!=","superadmin")->get();
        return view('users.edit', compact('user', 'roles'));
    }

    public function update(UserRequest $request, User $user)
    {
        $data = $request->validated();

        // ✅ لو فيه صورة جديدة فقط
        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            // احذف القديمة إن وجدت
            if ($user->image && file_exists(public_path('uploads/users/' . $user->image))) {
                unlink(public_path('uploads/users/' . $user->image));
            }

            $file = $request->file('image');
            $name = time() . '.' . $file->getClientOriginalExtension();
            $file->move(public_path('uploads/users'), $name);
            $data['image'] = $name;
        }

        if (!empty($data['password'])) {
            $data['password'] = Hash::make($data['password']);
        } else {
            unset($data['password']);
        }

        $user->update($data);

        if ($request->role_id) {
            $user->syncRoles(Role::find($request->role_id)->name);
        }

        return redirect()->route('users.index')->with('success', 'تم تحديث المستخدم بنجاح');
    }

    /**
     * إرسال وثيقة الإقرار للخبير بالبريد الإلكتروني
     */
    public function sendDeclaration(User $user)
    {
        // إنشاء أو جلب token الإقرار
        $declaration = ArbitratorDeclaration::firstOrCreate(
            ['user_id' => $user->id],
            ['token' => Str::random(64)]
        );

        $url = route('declaration.show', ['token' => $declaration->token]);

        try {
            Mail::to($user->email)->send(new ArbitratorDeclarationMail($user, $url));
            return redirect()->route('experts.show', $user->id)
                ->with('success', '✅ تم إرسال رابط وثيقة الإقرار إلى ' . $user->email . ' بنجاح');
        } catch (\Exception $e) {
            \Log::error('Declaration Mail Failed: ' . $e->getMessage());
            return redirect()->route('experts.show', $user->id)
                ->with('error', '❌ فشل إرسال الإيميل: ' . $e->getMessage());
        }
    }

    /**
     * تفعيل / إيقاف الخبير وإرسال بطاقة العضوية تلقائياً عند التفعيل
     */
    public function toggleActivate(User $user)
    {
        $wasActive = $user->is_active;
        $user->update(['is_active' => !$wasActive]);

        if (!$wasActive && $user->is_active) {
            $this->sendExpertActivationNotifications($user);
            return redirect()->route('experts.show', $user->id)
                ->with('success', '✅ تم تفعيل الخبير بنجاح، وتم إرسال بيانات الدخول وبطاقة العضوية إلى بريده وواتسابه');
        } else {
            return redirect()->route('experts.show', $user->id)
                ->with('success', '⏸️ تم إيقاف تفعيل الخبير');
        }
    }

    /**
     * عرض صفحة بطاقة العضوية الديناميكية للخبير (متاحة عبر الداشبورد ورمز QR)
     */
    public function membershipCard(User $user)
    {
        if (empty($user->membership_number)) {
            $user->update(['membership_number' => User::generateMembershipNumber()]);
        }

        $user->load(['category', 'declaration']);

        return view('experts.membership-card', compact('user'));
    }

    /**
     * تحميل بطاقة العضوية كملف PDF مباشرة
     */
    public function membershipCardPdf(User $user)
    {
        $pdfInfo = app(\App\Services\MembershipCardService::class)->generatePdf($user);

        return response()->download($pdfInfo['full_path'], $pdfInfo['filename'], [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * إرسال / إعادة إرسال بطاقة العضوية (PDF مرفق + رابط) للخبير يدوياً عبر البريد والواتساب
     */
    public function sendMembershipCard(User $user)
    {
        $result = app(\App\Services\MembershipCardService::class)->sendToExpert($user, null, false);
        $sentChannels = $result['channels'] ?? [];

        if (empty($sentChannels)) {
            return redirect()->back()->with('error', '❌ تعذر إرسال بطاقة العضوية، يرجى التأكد من وجود رقم جوال أو بريد إلكتروني للخبير.');
        }

        return redirect()->back()
            ->with('success', '✅ تم إرسال بطاقة العضوية (ملف PDF مرفق + رابط البطاقة) للخبير بنجاح عبر: ' . implode(' و ', $sentChannels));
    }

    /**
     * إرسال إشعارات تفعيل حساب الخبير (واتساب + إيميل) مرفقة بملف بطاقة العضوية PDF ورابط الدخول التلقائي
     */
    protected function sendExpertActivationNotifications(User $user): array
    {
        $loginLink = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'expert.auto-login',
            now()->addDays(30),
            ['user' => $user->id, 'redirect' => route('orders.index')]
        );

        return app(\App\Services\MembershipCardService::class)->sendToExpert($user, $loginLink, true);
    }

    public function destroy(User $user)
    {
        if ($user->image && file_exists(public_path('uploads/users/' . $user->image))) {
            unlink(public_path('uploads/users/' . $user->image));
        }

        $user->forceDelete();
        return redirect()->route('users.index')->with('success', 'تم حذف المستخدم بنجاح');
    }
}
