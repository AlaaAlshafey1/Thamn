<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Term;
use Illuminate\Http\Request;
use App\Models\About;
use App\Models\Color;
use App\Models\Faq;
use App\Models\Contact;
use App\Models\TermCondition;
use App\Models\User;
use App\Models\HomeStep;
use App\Models\Intro;
use App\Models\TapPayment;
use App\Models\Setting;
use App\Http\Resources\InvoiceResource;

class SettingsController extends Controller
{
    /**
     * Get color configuration
     * GET /settings/colors
     */
    public function colors()
    {
        // جلب كل الألوان
        $colors = Color::orderBy('group')->get();

        // ترتيبهم حسب المجموعة
        $grouped = $colors->groupBy('group')->map(function ($group) {
            return $group->pluck('value', 'key');
        });

        return response()->json([
            'status' => true,
            'data' => $grouped
        ]);
    }

    /**
     * Get intro page content
     * GET /settings/intro
     */
    public function intro(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $intros = Intro::where('is_active', 1)
            ->orderBy('sort_order')
            ->get();

        if ($intros->isEmpty()) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar' ? 'لم يتم العثور على محتوى المقدمة' : 'Intro content not found',
                'data' => []
            ], 404);
        }

        $data = $intros->map(function ($intro) use ($lang) {
            return [
                'id' => $intro->id,
                'page' => $intro->page,
                'title' => $intro->getTitle($lang),
                'subTitle' => $intro->getSubTitle($lang),
                'description' => $intro->getDescription($lang),
                'image' => $intro->getImageUrl(),
                'media_type' => $intro->getMediaType(),
            ];
        });

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم إرجاع محتوى المقدمة بنجاح' : 'Intro content fetched successfully',
            'data' => $data
        ]);
    }

    /**
     * Get home steps content
     * GET /settings/home-steps
     */
    public function homeSteps(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $homeSteps = HomeStep::where('is_active', 1)
            ->orderBy('sort_order')
            ->get();

        if ($homeSteps->isEmpty()) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar' ? 'لم يتم العثور على خطوات الصفحة الرئيسية' : 'Home steps content not found',
                'data' => []
            ], 404);
        }

        $data = $homeSteps->map(function ($homeStep) use ($lang) {
            return [
                'id' => $homeStep->id,
                'title' => $homeStep->getTitle($lang),
                'subTitle' => $homeStep->getSubTitle($lang),
                'desc' => $homeStep->getDesc($lang),
                'type' => $homeStep->type,
                'items' => $homeStep->getLocalizedItems($lang)
            ];
        });

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم إرجاع خطوات الصفحة الرئيسية بنجاح' : 'Home steps fetched successfully',
            'data' => $data
        ]);
    }

    /**
     * Get user notification settings
     * GET /settings/notifications
     */
    public function notificationSettings(Request $request)
    {
        $user = $request->user();
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        // Assuming notification settings are stored in user table or related table
        // Adjust based on your actual database schema
        $settings = [
            'news_enabled' => $user->news_enabled,
            'email_enabled' => $user->email_enabled,
            'sms_enabled' => $user->sms_enabled,
        ];

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم إرجاع إعدادات الإشعارات بنجاح' : 'Notification settings fetched successfully',
            'data' => $settings
        ]);
    }

    /**
     * Update user notification settings
     * PUT /settings/notifications
     */
    public function updateNotificationSettings(Request $request)
    {
        $user = $request->user();
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $validated = $request->validate([
            'news_enabled' => 'sometimes|boolean',
            'email_enabled' => 'sometimes|boolean',
            'sms_enabled' => 'sometimes|boolean',
        ]);

        // Update user notification preferences
        $user->update($validated);

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم تحديث إعدادات الإشعارات بنجاح' : 'Notification settings updated successfully',
            'data' => [
                'news_enabled' => $user->news_enabled,
                'email_enabled' => $user->email_enabled,
                'sms_enabled' => $user->sms_enabled,
            ]
        ]);
    }

    /**
     * Get about page content
     * GET /settings/about
     */
    public function about(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $about = About::where('type', 'about')->first();

        if (!$about) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar' ? 'لم يتم العثور على صفحة عن ثمن' : 'About page not found',
                'data' => null
            ], 404);
        }

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم إرجاع محتوى صفحة عن ثمن بنجاح' : 'About page fetched successfully',
            'data' => [
                'content' => $lang === 'ar' ? $about->content_ar : $about->content_en,
                'image' => $about->image ? full_url($about->image) : null,
            ]
        ]);
    }

    /**
     * Get FAQ list
     * GET /settings/faq
     */
    public function faq(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $faqs = Faq::all()->map(function ($faq) use ($lang) {
            return [
                'id' => $faq->id,
                'category' => $faq->category,
                'question' => $lang === 'ar' ? $faq->question_ar : $faq->question_en,
                'answer' => $lang === 'ar' ? $faq->answer_ar : $faq->answer_en,
            ];
        });

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم إرجاع الأسئلة الشائعة بنجاح' : 'FAQ fetched successfully',
            'data' => $faqs
        ]);
    }

    /**
     * Get contact information
     * GET /settings/contact
     */
    public function contact(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        // Get the first contact record (since there should be only one main contact info)
        $contact = Contact::first();

        // Get social media links from casted array
        $socialMedia = [];
        if ($contact && is_array($contact->social_media)) {
            $socials = $contact->social_media;
            if (count($socials) > 0) {
                $socialMedia = collect($socials)->map(function ($item) use ($lang) {
                    return [
                        'name' => $item['name'] ?? '',
                        'icon' => $item['icon'] ?? $this->getDefaultIcon($item['name'] ?? ''),
                        'url' => $item['url'] ?? ''
                    ];
                });
            }
        }

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم إرجاع معلومات الاتصال بنجاح' : 'Contact information fetched successfully',
            'data' => [
                'phone' => $contact ? $contact->phone : '+20 123 456 7890',
                'email' => $contact ? $contact->email : 'support@thamin.com',
                'social_media' => empty($socialMedia) ? $this->getDefaultSocialMedia() : $socialMedia
            ]
        ]);
    }

    /**
     * Submit contact form
     * POST /settings/contact
     */
    public function submitContact(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'phone' => 'nullable|string|max:20',
            'subject' => 'nullable|string|max:255',
            'message' => 'required|string|max:5000',
        ]);

        // Store contact message in database or send email
        // You may need to create a ContactMessage model and migration
        // For now, we'll just return success
        // ContactMessage::create($validated);

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم إرسال رسالتك بنجاح' : 'Your message has been sent successfully',
            'data' => null
        ]);
    }

    /**
     * Get sale-specific terms (for "التثمين والبيع" flow)
     * GET /settings/sale-terms
     */
    public function saleTerms(Request $request)
    {
        // TODO: Implement saleTerms method
    }

    public function terms(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $terms = TermCondition::where('is_active', 1)
            ->orderBy('sort_order')
            ->get();

        if ($terms->isEmpty()) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar' ? 'لم يتم العثور على الشروط و الاحكام' : 'Terms not found',
                'data' => []
            ], 404);
        }

        $data = $terms->map(function ($term) use ($lang) {
            $isSaleTerm = $term->type === 'sale_terms';
            return [
                'id' => $term->id,
                'type' => $term->type ?? 'general',
                'title' => $lang === 'ar' ? $term->title_ar : $term->title_en,
                'content' => $lang === 'ar' ? $term->content_ar : $term->content_en,
                // 'quran_verse' => $isSaleTerm ? "بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ\n\nوَأَوْفُوا بِعَهْدِ اللَّهِ إِذَا عَاهَدتُّمْ وَلَا تَنقُضُوا الْأَيْمَانَ بَعْدَ تَوْكِيدِهَا وَقَدْ جَعَلْتُمُ اللَّهَ عَلَيْكُمْ كَفِيلًا ۚ إِنَّ اللَّهَ يَعْلَمُ مَا تَفْعَلُونَ\n\nصَدَقَ اللَّهُ الْعَظِيمُ" : null,
                'checkbox_label' => $isSaleTerm 
                    ? ($lang === 'ar' 
                        ? ($term->checkbox_label_ar ?? "أتعهد وأقسم بالله العظيم أن ادفع عمولة التطبيق ( 1 % ) من قيمة السلعة في حال تم بيعها عن طريق التطبيق")
                        : ($term->checkbox_label_en ?? "I swear by Almighty Allah to pay the application commission (1%) from the value of the item if it is sold through the application.")
                    ) 
                    : null,
                'file' => $term->file ? asset($term->file) : null,
            ];
        });

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم إرجاع الشروط والأحكام بنجاح' : 'Terms & conditions fetched successfully',
            'data' => $data
        ]);
    }

    /**
     * Get privacy policy
     * GET /settings/privacy
     */
    public function privacy(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $privacy = About::where('type', 'privacy')->first();

        if (!$privacy) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar' ? 'لم يتم العثور على سياسة الخصوصية' : 'Privacy policy not found',
                'data' => null
            ], 404);
        }

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم إرجاع سياسة الخصوصية بنجاح' : 'Privacy policy fetched successfully',
            'data' => [
                'content' => $lang === 'ar' ? $privacy->content_ar : $privacy->content_en
            ]
        ]);
    }

    /**
     * Get any page content by type from About model
     * GET /settings/pages/{type}
     */
    public function getPage(Request $request, $type)
    {
        $lang = strtolower($request->header('Accept-Language', 'en'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'en';

        $page = About::where('type', $type)->first();

        if (!$page) {
            return response()->json([
                'status' => false,
                'message' => $lang === 'ar' ? 'الصفحة غير موجودة' : 'Page not found',
                'data' => null
            ], 404);
        }

        return response()->json([
            'status' => true,
            'message' => $lang === 'ar' ? 'تم إرجاع محتوى الصفحة بنجاح' : 'Page content fetched successfully',
            'data' => [
                'type' => $page->type,
                'content' => $lang === 'ar' ? $page->content_ar : $page->content_en,
                'image' => $page->image ? full_url($page->image) : null,
            ]
        ]);
    }

    /**
     * Get default social media array (fallback)
     */
    private function getDefaultSocialMedia()
    {
        return [
            [
                'name' => 'Facebook',
                'icon' => '${AssetsManager.facebook}',
                'url' => 'https://facebook.com/thamin'
            ],
            [
                'name' => 'Twitter',
                'icon' => '${AssetsManager.x}',
                'url' => 'https://twitter.com/thamin'
            ],
            [
                'name' => 'Instagram',
                'icon' => '${AssetsManager.instagram}',
                'url' => 'https://instagram.com/thamin'
            ],
            [
                'name' => 'LinkedIn',
                'icon' => '${AssetsManager.linkedin}',
                'url' => 'https://linkedin.com/company/thamin'
            ],
            [
                'name' => 'Tiktok',
                'icon' => '${AssetsManager.tiktok}',
                'url' => 'https://tiktok.com/company/thamin'
            ],
            [
                'name' => 'Youtube',
                'icon' => '${AssetsManager.youtube}',
                'url' => 'https://youtube.com/company/thamin'
            ]
        ];
    }

    /**
     * Get default icon based on social media name
     */
    private function getDefaultIcon($name)
    {
        $icons = [
            'Facebook' => '${AssetsManager.facebook}',
            'Twitter' => '${AssetsManager.x}',
            'Instagram' => '${AssetsManager.instagram}',
            'LinkedIn' => '${AssetsManager.linkedin}',
            'Tiktok' => '${AssetsManager.tiktok}',
            'Youtube' => '${AssetsManager.youtube}',
        ];

        return $icons[$name] ?? '${AssetsManager.link}';
    }

    /**
     * Get user invoices
     * GET /settings/invoices
     */
    public function invoices(Request $request)
    {
        $user = $request->user();

        $payments = TapPayment::whereHas('order', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })->with('order.category')->latest()->get();

        return InvoiceResource::collection($payments);
    }

    /**
     * Get objection / re-evaluation predefined reasons
     * GET /settings/objection-reasons
     */
    public function objectionReasons(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', 'ar'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'ar';

        return response()->json([
            'data' => \App\Models\ObjectionReason::getFormattedData($lang),
        ]);
    }

    /**
     * General settings index
     * GET /settings
     */
    public function index(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', 'ar'));
        $lang = in_array($lang, ['ar', 'en']) ? $lang : 'ar';
        $isAr = $lang === 'ar';

        $androidVersion = Setting::where('key', 'android_app_version')->value('value') ?: '1.0.0';
        $iosVersion = Setting::where('key', 'ios_app_version')->value('value') ?: '1.0.0';
        $androidStoreUrl = Setting::where('key', 'android_store_url')->value('value') ?: 'https://play.google.com/store/apps/details?id=com.thamn.app';
        $iosStoreUrl = Setting::where('key', 'ios_store_url')->value('value') ?: 'https://apps.apple.com/app/id6470000000';
        $androidForce = (bool) Setting::where('key', 'android_force_update')->value('value');
        $iosForce = (bool) Setting::where('key', 'ios_force_update')->value('value');

        // نصوص العناوين والوصف مع وجود Fallback احتياطي افتراضي دائماً
        $defaultTitle = $isAr ? 'حدّث تطبيقك وكمل معنا' : 'Update Your App & Continue With Us';
        $defaultDesc  = $isAr ? 'يتوفر إصدار جديد، يرجى تحديث التطبيق للمتابعة.' : 'A new version is available, please update the app to continue.';

        $updateTitle = $isAr
            ? (Setting::where('key', 'app_update_title_ar')->value('value') ?: $defaultTitle)
            : (Setting::where('key', 'app_update_title_en')->value('value') ?: $defaultTitle);

        $updateDesc = $isAr
            ? (Setting::where('key', 'app_update_description_ar')->value('value') ?: (Setting::where('key', 'app_update_message_ar')->value('value') ?: $defaultDesc))
            : (Setting::where('key', 'app_update_description_en')->value('value') ?: (Setting::where('key', 'app_update_message_en')->value('value') ?: $defaultDesc));

        return response()->json([
            'status' => true,
            'data' => [
                'objection_reasons' => \App\Models\ObjectionReason::getFormattedData($lang),
                'app_versions' => [
                    'android' => [
                        'latest_version' => $androidVersion,
                        'store_url'      => $androidStoreUrl,
                        'force_update'   => $androidForce,
                    ],
                    'ios' => [
                        'latest_version' => $iosVersion,
                        'store_url'      => $iosStoreUrl,
                        'force_update'   => $iosForce,
                    ],
                    'update_title'       => $updateTitle,
                    'update_description' => $updateDesc,
                    'update_message'     => $updateDesc,
                ],
            ],
        ]);
    }

    /**
     * Check if mobile app needs update
     * POST or GET /settings/check-version or /check-version
     *
     * Request parameters:
     * - platform: 'android' or 'ios' (required)
     * - version: string, e.g. '1.0.0' (required)
     */
    public function checkVersion(Request $request)
    {
        $request->validate([
            'platform' => 'required|string|in:android,ios,Android,iOS,IOS,Ios',
            'version'  => 'required|string',
        ]);

        $lang = strtolower($request->header('Accept-Language', $request->input('lang', 'ar')));
        $isAr = str_starts_with($lang, 'ar');

        $platform = strtolower(trim($request->platform));
        // Strip any leading 'v' or 'V' (e.g. 'v1.0.1' -> '1.0.1')
        $clientVersion = ltrim(trim($request->version), 'vV');

        // Fetch latest version configured in Dashboard
        $dashboardVersion = Setting::where('key', "{$platform}_app_version")->value('value') ?: '1.0.0';
        $dashboardVersion = ltrim(trim($dashboardVersion), 'vV');

        // Comparison:
        // If clientVersion < dashboardVersion => needs_update = true
        // If clientVersion >= dashboardVersion => needs_update = false
        $needsUpdate = version_compare($clientVersion, $dashboardVersion, '<');

        // Store URL
        $storeUrl = Setting::where('key', "{$platform}_store_url")->value('value') ?: '';
        if (empty($storeUrl)) {
            $storeUrl = $platform === 'android'
                ? 'https://play.google.com/store/apps/details?id=com.thamn.app'
                : 'https://apps.apple.com/app/id6470000000';
        }

        // Force update flag
        $forceUpdate = (bool) (Setting::where('key', "{$platform}_force_update")->value('value') ?? false);

        // نصوص العناوين والوصف مع وجود Fallback احتياطي جاهز دائماً
        if ($needsUpdate) {
            $defaultTitle = $isAr ? 'حدّث تطبيقك وكمل معنا' : 'Update Your App & Continue With Us';
            $defaultDesc  = $isAr ? 'يتوفر إصدار جديد، يرجى تحديث التطبيق للمتابعة.' : 'A new version is available, please update the app to continue.';

            $configuredTitle = $isAr
                ? Setting::where('key', 'app_update_title_ar')->value('value')
                : Setting::where('key', 'app_update_title_en')->value('value');

            $configuredDesc = $isAr
                ? (Setting::where('key', 'app_update_description_ar')->value('value') ?: Setting::where('key', 'app_update_message_ar')->value('value'))
                : (Setting::where('key', 'app_update_description_en')->value('value') ?: Setting::where('key', 'app_update_message_en')->value('value'));

            $updateTitle = !empty(trim($configuredTitle ?? '')) ? trim($configuredTitle) : $defaultTitle;
            $updateDescription = !empty(trim($configuredDesc ?? '')) ? trim($configuredDesc) : $defaultDesc;
        } else {
            $updateTitle = $isAr ? 'أنت تستخدم أحدث إصدار' : 'You are up to date';
            $updateDescription = $isAr ? 'أنت تستخدم أحدث إصدار من التطبيق.' : 'You are using the latest version of the app.';
        }

        return response()->json([
            'status'  => true,
            'message' => $updateDescription,
            'data'    => [
                'needs_update'       => (bool) $needsUpdate,
                'force_update'       => $needsUpdate ? (bool) $forceUpdate : false,
                'platform'           => $platform,
                'current_version'    => $clientVersion,
                'latest_version'     => $dashboardVersion,
                'store_url'          => $storeUrl,
                'update_title'       => $updateTitle,
                'update_description' => $updateDescription,
                'update_message'     => $updateDescription,
            ],
        ]);
    }

    /**
     * Get all app versions and store URLs
     * GET /settings/app-versions
     */
    public function appVersions(Request $request)
    {
        $lang = strtolower($request->header('Accept-Language', $request->input('lang', 'ar')));
        $isAr = str_starts_with($lang, 'ar');

        $androidVersion = Setting::where('key', 'android_app_version')->value('value') ?: '1.0.0';
        $iosVersion = Setting::where('key', 'ios_app_version')->value('value') ?: '1.0.0';
        $androidStoreUrl = Setting::where('key', 'android_store_url')->value('value') ?: 'https://play.google.com/store/apps/details?id=com.thamn.app';
        $iosStoreUrl = Setting::where('key', 'ios_store_url')->value('value') ?: 'https://apps.apple.com/app/id6470000000';
        $androidForce = (bool) Setting::where('key', 'android_force_update')->value('value');
        $iosForce = (bool) Setting::where('key', 'ios_force_update')->value('value');

        $defaultTitle = $isAr ? 'حدّث تطبيقك وكمل معنا' : 'Update Your App & Continue With Us';
        $defaultDesc  = $isAr ? 'يتوفر إصدار جديد، يرجى تحديث التطبيق للمتابعة.' : 'A new version is available, please update the app to continue.';

        $updateTitle = $isAr
            ? (Setting::where('key', 'app_update_title_ar')->value('value') ?: $defaultTitle)
            : (Setting::where('key', 'app_update_title_en')->value('value') ?: $defaultTitle);

        $updateDesc = $isAr
            ? (Setting::where('key', 'app_update_description_ar')->value('value') ?: (Setting::where('key', 'app_update_message_ar')->value('value') ?: $defaultDesc))
            : (Setting::where('key', 'app_update_description_en')->value('value') ?: (Setting::where('key', 'app_update_message_en')->value('value') ?: $defaultDesc));

        return response()->json([
            'status' => true,
            'data'   => [
                'android' => [
                    'latest_version' => $androidVersion,
                    'store_url'      => $androidStoreUrl,
                    'force_update'   => $androidForce,
                ],
                'ios' => [
                    'latest_version' => $iosVersion,
                    'store_url'      => $iosStoreUrl,
                    'force_update'   => $iosForce,
                ],
                'update_title'       => $updateTitle,
                'update_description' => $updateDesc,
                'update_message'     => $updateDesc,
            ],
        ]);
    }
}

