<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Mail\ExpertRegistrationMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class ExpertRegistrationController extends Controller
{
    /**
     * Show the expert registration landing page
     */
    public function showForm()
    {
        $categories = \App\Models\Category::where('is_active', true)->get();
        $terms = \App\Models\TermCondition::where('is_active', true)->whereNotNull('file')->orderBy('sort_order')->first();

        $popupSettings = \App\Models\Setting::whereIn('key', [
            'expert_terms_popup_enabled',
            'expert_terms_popup_title',
            'expert_terms_popup_text',
            'expert_terms_popup_file',
            'expert_agreement_pdf',
        ])->pluck('value', 'key')->toArray();

        $popupFile = trim((string) ($popupSettings['expert_terms_popup_file'] ?? ''));
        $popupText = trim((string) ($popupSettings['expert_terms_popup_text'] ?? ''));

        // إذا لم يرفع الأدمن ملفاً خاصاً بالنافذة ولم يكتب نصاً، نستخدم ملف الاتفاقية العام إن وجد
        if ($popupFile === '' && $popupText === '' && !empty($popupSettings['expert_agreement_pdf'])) {
            $popupFile = trim((string) $popupSettings['expert_agreement_pdf']);
        }

        $popupFileExt = $popupFile !== '' ? strtolower(pathinfo($popupFile, PATHINFO_EXTENSION)) : '';
        $popupFileType = null;
        if ($popupFile !== '') {
            $popupFileType = in_array($popupFileExt, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? 'image' : 'pdf';
        }

        $termsPopup = [
            'enabled'   => ($popupSettings['expert_terms_popup_enabled'] ?? '1') === '1' && ($popupText !== '' || $popupFile !== ''),
            'title'     => trim((string) ($popupSettings['expert_terms_popup_title'] ?? '')) ?: 'الشروط والأحكام واتفاقية التعاون مع خبراء ثمّن',
            'text'      => $popupText,
            'file_url'  => $popupFile !== '' ? asset('storage/' . $popupFile) : null,
            'file_name' => $popupFile !== '' ? basename($popupFile) : null,
            'file_type' => $popupFileType,
        ];

        return view('public.expert-register', compact('categories', 'terms', 'termsPopup'));
    }

    /**
     * Preview the agreement as a generated PDF dynamically without filling actual signed details
     */
    public function previewAgreement()
    {
        $staticAgreement = \App\Models\Setting::where('key', 'expert_agreement_pdf')->value('value');
        if ($staticAgreement) {
            $path = storage_path('app/public/' . $staticAgreement);
            if (file_exists($path)) {
                return response()->file($path);
            }
        }

        $dummyDeclaration = new \App\Models\ArbitratorDeclaration([
            'full_name' => 'اسم الخبير (معاينة)',
            'national_id' => 'رقم الهوية',
            'phone' => 'رقم الجوال',
            'email' => 'البريد الإلكتروني',
            'signature' => null,
            'signed_at' => now(),
        ]);

        $pdf = \Mccarlosen\LaravelMpdf\Facades\LaravelMpdf::loadView('pdf.declaration', [
            'declaration' => $dummyDeclaration,
            'user' => null,
        ]);

        return $pdf->stream('preview_agreement.pdf');
    }

    /**
     * Handle expert registration form submission
     */
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'required|string|max:20',
            'nationality' => 'required|string|max:100',
            'city' => 'required|string|max:100',
            'bank_name' => 'nullable|string|max:255',
            'iban' => 'nullable|string|max:34',
            'experience' => 'nullable|string',
            'expertise' => 'nullable|string',
            'certificates' => 'nullable|string',
            'category_id' => 'required|exists:categories,id',
            'image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
            'attachments' => 'required|array|min:1',
            'attachments.*' => 'required|file|mimes:pdf,jpeg,png,jpg,webp|max:10240',
            'attachment_types' => 'required|array|min:1',
            'attachment_types.*' => 'required|string|in:شهادة,دورة,وثيقة عمل حر,سجل تجاري,مشهد,تعريف عمل,خبرة,اعتماد,تزكية,أخرى',
        ], [
            'first_name.required' => 'الاسم الأول مطلوب',
            'last_name.required' => 'اسم العائلة مطلوب',
            'email.required' => 'البريد الإلكتروني مطلوب',
            'email.email' => 'يرجى إدخال بريد إلكتروني صحيح',
            'email.unique' => 'البريد الإلكتروني مُسجل مسبقاً',
            'phone.required' => 'رقم الجوال مطلوب',
            'nationality.required' => 'يرجى اختيار الجنسية',
            'city.required' => 'يرجى إدخال المدينة',
            'category_id.required' => 'يرجى اختيار القسم الرئيسي للتقييم',
            'attachments.required' => 'يرجى رفع المرفقات؛ رفع المرفقات إجباري لتسهيل واعتماد عضويتك كخبير',
            'attachments.min' => 'يرجى رفع مرفق واحد على الأقل',
            'attachments.*.required' => 'الملف المرفوع غير صالح',
            'attachments.*.file' => 'الملف المرفوع غير صالح',
            'attachments.*.mimes' => 'يجب أن يكون المرفق ملف PDF أو صورة (JPG, PNG, WEBP)',
            'attachments.*.max' => 'الحد الأقصى لحجم المرفق هو 10 ميجابايت',
            'attachment_types.required' => 'يرجى تحديد نوع المرفق لكل ملف تم رفعه',
            'attachment_types.*.required' => 'يرجى تحديد نوع المرفق لكل ملف تم رفعه',
            'attachment_types.*.in' => 'نوع المرفق المحدد غير صالح',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $plainPassword = \Illuminate\Support\Str::random(10);
        $data = $request->except(['image', 'experience_certificate', 'attachments', 'attachment_types']);
        $data['password'] = Hash::make($plainPassword);
        $data['is_active'] = false; // Pending approval

        // Assign role_id if expert role exists
        $expertRole = \App\Models\Role::where('name', 'expert')->first();
        if ($expertRole) {
            $data['role_id'] = $expertRole->id;
        }

        \Illuminate\Support\Facades\DB::beginTransaction();
        $uploadedFiles = []; // لتتبع الملفات لحذفها لو صار خطأ

        // Handle Image Upload
        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $usersDir = public_path('uploads/users');
            if (!\Illuminate\Support\Facades\File::exists($usersDir)) {
                \Illuminate\Support\Facades\File::makeDirectory($usersDir, 0755, true);
            }
            $file = $request->file('image');
            $name = time() . '_' . \Illuminate\Support\Str::random(6) . '.' . $file->getClientOriginalExtension();
            $file->move($usersDir, $name);
            $data['image'] = $name;
            $uploadedFiles[] = $usersDir . '/' . $name;
        }

        // Handle Attachments Upload
        $attachmentsDir = public_path('uploads/experts/attachments');
        if (!\Illuminate\Support\Facades\File::exists($attachmentsDir)) {
            \Illuminate\Support\Facades\File::makeDirectory($attachmentsDir, 0755, true);
        }

        $savedAttachments = [];
        if ($request->hasFile('attachments')) {
            $types = $request->input('attachment_types', []);
            foreach ($request->file('attachments') as $idx => $file) {
                if ($file && $file->isValid()) {
                    $originalName = $file->getClientOriginalName();
                    $ext = $file->getClientOriginalExtension();
                    $name = time() . '_' . $idx . '_' . \Illuminate\Support\Str::random(8) . '.' . $ext;
                    $file->move($attachmentsDir, $name);
                    $fullPath = $attachmentsDir . '/' . $name;
                    $uploadedFiles[] = $fullPath;

                    $type = $types[$idx] ?? 'أخرى';
                    if (!in_array($type, \App\Models\ExpertAttachment::TYPES)) {
                        $type = 'أخرى';
                    }

                    $savedAttachments[] = [
                        'file_path' => $name,
                        'original_name' => $originalName,
                        'attachment_type' => $type,
                        'file_size' => @filesize($fullPath) ?: null,
                        'mime_type' => $file->getClientMimeType() ?: null,
                    ];
                }
            }
        }

        // Backward compatibility if single experience_certificate passed
        if (empty($savedAttachments) && $request->hasFile('experience_certificate')) {
            $file = $request->file('experience_certificate');
            $name = time() . '_cert.' . $file->getClientOriginalExtension();
            $file->move(public_path('uploads/experts/certificates'), $name);
            $data['experience_certificate'] = $name;
            $uploadedFiles[] = public_path('uploads/experts/certificates/' . $name);
        }

        try {
            $user = User::create($data);

            // Save attachments to expert_attachments table
            foreach ($savedAttachments as $att) {
                $user->expertAttachments()->create($att);
            }

            // Set primary certificate for backwards compatibility
            if (!empty($savedAttachments)) {
                $user->update(['experience_certificate' => $savedAttachments[0]['file_path']]);
            }

            // Assign expert role (Spatie)
            try {
                if (\Spatie\Permission\Models\Role::where('name', 'expert')->exists()) {
                    $user->assignRole('expert');
                }
            } catch (\Exception $e) {
                // Ignore if role doesn't exist to prevent crash
                \Log::warning('Role expert not found for assignment');
            }

            // 1. ========================================
            // إنشاء وتوليد الاتفاقية القانونية وحفظ الـ PDF
            // ========================================
            try {
                $token = \Illuminate\Support\Str::random(64);
                $declaration = \App\Models\ArbitratorDeclaration::create([
                    'user_id' => $user->id,
                    'token' => $token,
                    'full_name' => $user->first_name . ' ' . $user->last_name,
                    'national_id' => 'من التسجيل',
                    'phone' => $user->phone,
                    'email' => $user->email,
                    'nationality' => $user->nationality,
                    'city' => $user->city,
                    'expertise' => $user->expertise,
                    'signature' => null,
                    'signed_at' => now(),
                ]);

                                $staticAgreement = \App\Models\Setting::where('key', 'expert_agreement_pdf')->value('value');
                $pdfPath = 'declarations/' . $token . '.pdf';
                
                if ($staticAgreement && \Illuminate\Support\Facades\Storage::disk('public')->exists($staticAgreement)) {
                    // Copy the static file instead of generating it
                    \Illuminate\Support\Facades\Storage::disk('public')->copy($staticAgreement, $pdfPath);
                } else {
                    // Generate dynamic PDF
                    $pdf = \Mccarlosen\LaravelMpdf\Facades\LaravelMpdf::loadView('pdf.declaration', [
                        'declaration' => $declaration,
                        'user' => $user,
                    ]);
                    \Illuminate\Support\Facades\Storage::disk('public')->put($pdfPath, $pdf->output());
                }

                // تحديث مسار الـ PDF
                $declaration->update(['pdf_path' => $pdfPath]);
                $downloadUrl = route('declaration.download', ['token' => $token]);

                // 2. إرسال الإيميل مع مرفق PDF
                Mail::to($user->email)->send(
                    new \App\Mail\DeclarationSignedMail($declaration, $downloadUrl)
                );

                // إرسال واتساب للخبير بالإتفاقية
                $whatsapp = app(\App\Services\WhatsAppService::class);
                if ($user->phone) {
                    $expertMsg = app()->getLocale() === 'ar' 
                        ? "مرحباً بك {$user->first_name}\nشكراً لتسجيلك كخبير في منصة ثمن .. لقد استلمنا طلبك بنجاح\nتم تسجيل موافقتك على الاتفاقية القانونية للتعاون وتوليد ملف PDF الإلكتروني الخاص بك\nسيقوم فريقنا بمراجعة طلبك والتواصل معك قريباً"
                        : "Welcome {$user->first_name}\nThank you for registering as an expert on Thamn. We have successfully received your request.\nYour agreement to legal cooperation has been recorded.";
                    $expertMsg .= \App\Services\WhatsAppService::formatActionLink('تحميل نسختك من الاتفاقية', $downloadUrl, '📄');
                    $whatsapp->sendMessage($user->phone, $expertMsg);
                }
            } catch (\Exception $e) {
                \Log::error('Expert Auto-Declaration Failed: ' . $e->getMessage());
                // Throw to trigger rollback only if you consider PDF failure a catastrophic failure
                // throw $e; 
            }

            // 3. ========================================
            // تنبيه الإدارة (Admins) بتسجيل خبير جديد (بريد + واتساب للمشرف العام)
            // ========================================
            try {
                $admins = User::role('superadmin')->get();
                $msg = \App\Services\WhatsAppService::getTemplate('new_expert_reg', ['name' => $user->first_name . ' ' . $user->last_name]);
                $whatsapp = app(\App\Services\WhatsAppService::class);

                $adminLink = route('experts.show', $user->id);
                $adminMsg = $msg . \App\Services\WhatsAppService::formatActionLink('مراجعة بيانات الخبير وتفعيل حسابه', $adminLink, '👤');

                $adminEmail = config('mail.admin_email', 'thmmnapplic@gmail.com');
                try {
                    Mail::to($adminEmail)->send(new \App\Mail\SystemNotificationMail(
                        'مشرفنا الغالي .. خبير جديد سجل ووافق على الاتفاقية',
                        "فيه خبير جديد سجل بالمنصة باسم " . $user->first_name . " " . $user->last_name . "\n\nالخبير وافق على الاتفاقية القانونية وتم توليد ملف PDF في ملفه الشخصي\nادخل على لوحة التحكم وشيك على ملفه لتفعيل حسابه",
                        $adminLink,
                        'مراجعة بيانات الخبير'
                    ));
                } catch (\Throwable $mailEx) {
                    \Log::error('Expert Registration Admin Email Failed: ' . $mailEx->getMessage());
                }

                // تجميع أرقام واتساب المشرفين + الرقم الرسمي للمشرف العام من الإعدادات/التواصل كـ fallback مضمون
                $adminPhones = [];
                foreach ($admins as $admin) {
                    if (!empty($admin->phone)) {
                        $adminPhones[] = trim($admin->phone);
                    }
                }

                $fallbackAdminPhone = config('services.whatsapp.admin_phone')
                    ?: env('ADMIN_WHATSAPP_PHONE')
                    ?: (\App\Models\Contact::first()?->phone);

                if (!empty($fallbackAdminPhone)) {
                    $adminPhones[] = trim($fallbackAdminPhone);
                }

                // إزالة التكرار بناءً على الأرقام الصافية
                $sentDigits = [];
                foreach ($adminPhones as $phone) {
                    $digits = preg_replace('/\D+/', '', $phone);
                    if (empty($digits) || in_array($digits, $sentDigits, true)) {
                        continue;
                    }
                    $sentDigits[] = $digits;
                    try {
                        $whatsapp->sendMessage($phone, $adminMsg);
                    } catch (\Throwable $waEx) {
                        \Log::error("Expert Registration Admin WhatsApp Failed ({$phone}): " . $waEx->getMessage());
                    }
                }
            } catch (\Exception $e) {
                \Log::error('Expert Registration Admin Notification Failed: ' . $e->getMessage());
            }

            \Illuminate\Support\Facades\DB::commit();

            return response()->json([
                'status' => true,
                'message' => 'تم تسجيل طلبك بنجاح! وتم إرسال نسخة من الاتفاقية القانونية إلى إيميلك.',
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();

            // حذف الملفات التي تم رفعها قبل حدوث الخطأ
            foreach ($uploadedFiles as $file) {
                if (\Illuminate\Support\Facades\File::exists($file)) {
                    \Illuminate\Support\Facades\File::delete($file);
                }
            }

            \Log::error('Expert Registration Failed: ' . $e->getMessage());
            return response()->json([
                'status' => false,
                'message' => 'حدث خطأ أثناء حفظ البيانات، يرجى المحاولة لاحقاً. ' . $e->getMessage(),
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
