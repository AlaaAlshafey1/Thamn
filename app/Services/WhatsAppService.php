<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    private string $baseUrl;
    private string $token;

    public function __construct()
    {
        $instance = (string) (config('services.ultramsg.instance') ?? '');
        $this->token = (string) (config('services.ultramsg.token') ?? '');
        $this->baseUrl = "https://api.ultramsg.com/{$instance}";
    }

    /**
     * Send a WhatsApp message
     * 
     * @param string $phone Phone number with country code (e.g., 9665xxxxxxxx)
     * @param string $message The message in Saudi Colloquial
     * @return bool
     */
    public function sendMessage($phone, $message)
    {
        // Sanitize phone: remove +, spaces, and leading 00
        $phone = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($phone, '05')) {
            $phone = '966' . substr($phone, 1);
        }

        // Real tappable button via WhatsApp Cloud API (if configured)
        if ($this->sendWithButton($phone, $message)) {
            return true;
        }

        try {
            $response = Http::withoutVerifying()->asForm()->post("{$this->baseUrl}/messages/chat", [
                'token' => $this->token,
                'to' => $phone,
                'body' => $message,
                'priority' => 1, // Low priority = أبطأ = أأمن
            ]);


            if ($response->json('sent') === 'true') {
                Log::info("WhatsApp Notification sent to $phone");
                return true;
            }

            Log::error("WhatsApp failed to $phone", $response->json());
            return false;

        } catch (\Exception $e) {
            Log::error("WhatsApp exception: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send a message that ends with an action link (see formatActionLink) as a
     * WhatsApp Cloud API template with a real tappable URL button.
     *
     * Returns false when Cloud API is not configured, when the message has no
     * short action link, or when Meta rejects the request, so the caller falls
     * back to the normal UltraMsg text message.
     */
    private function sendWithButton(string $phone, string $message): bool
    {
        $cfg = config('services.whatsapp_cloud');
        if (empty($cfg['token']) || empty($cfg['phone_id'])) {
            return false;
        }

        // ...text...\n\n{icon} *{label}* ⬅️\n{https://host/l/{code}}
        if (!preg_match('/^(.*?)\n\n\S+ \*(.+?)\* ⬅️\n\S*\/l\/([a-z0-9]+)\s*$/su', $message, $m)) {
            return false;
        }

        [, $text, $label, $code] = $m;

        $templates = $cfg['templates'];
        $template = match (true) {
            str_contains($label, 'فاتورة')            => $templates['invoice'],
            str_contains($label, 'تسجيل الدخول')      => $templates['login'],
            str_contains($label, 'الاتفاقية')         => $templates['document'],
            default                                   => $templates['order'],
        };

        // Template variables cannot contain new lines, tabs or 4+ consecutive spaces
        $body = trim(preg_replace('/\s*\n+\s*/u', ' .. ', trim($text)));
        $body = preg_replace('/ {2,}/u', ' ', $body);

        try {
            $response = Http::withToken($cfg['token'])
                ->post("https://graph.facebook.com/{$cfg['version']}/{$cfg['phone_id']}/messages", [
                    'messaging_product' => 'whatsapp',
                    'to'                => $phone,
                    'type'              => 'template',
                    'template'          => [
                        'name'       => $template,
                        'language'   => ['code' => $cfg['language']],
                        'components' => [
                            [
                                'type'       => 'body',
                                'parameters' => [['type' => 'text', 'text' => $body]],
                            ],
                            [
                                'type'       => 'button',
                                'sub_type'   => 'url',
                                'index'      => '0',
                                'parameters' => [['type' => 'text', 'text' => $code]],
                            ],
                        ],
                    ],
                ]);

            if ($response->successful()) {
                Log::info("WhatsApp Cloud button message sent to $phone ($template)");
                return true;
            }

            Log::warning("WhatsApp Cloud failed to $phone, falling back to UltraMsg", $response->json() ?? []);
        } catch (\Throwable $e) {
            Log::warning('WhatsApp Cloud exception, falling back to UltraMsg: ' . $e->getMessage());
        }

        return false;
    }
    /**
     * Send Image message
     */
    public function sendImage($phone, $imagePath, $caption = '')
    {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        try {
            $response = Http::withoutVerifying()->asForm()->post("{$this->baseUrl}/messages/image", [
                'token' => $this->token,
                'to' => $phone,
                'image' => $imagePath,
                'caption' => $caption,
            ]);
            return $response->json('sent') === 'true';
        } catch (\Exception $e) {
            Log::error("WhatsApp sendImage error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * إرسال صورة دليل "رحلة الطلب للخبير المتعاون" للخبير مع كل طلب تثمين جديد (بدون أي نص أو تعليق)
     * مع حماية ضد التكرار: لا تُرسل نفس الصورة لنفس الرقم أكثر من مرة خلال 15 دقيقة
     */
    public function sendExpertOrderJourneyImage($phone, string $caption = '', bool $force = false): bool
    {
        if (empty($phone)) {
            return false;
        }

        $normalizedPhone = preg_replace('/[^0-9]/', '', (string) $phone);
        if (str_starts_with($normalizedPhone, '05')) {
            $normalizedPhone = '966' . substr($normalizedPhone, 1);
        }

        if (!$force) {
            $lockKey = "thamn_wa_journey_sent_{$normalizedPhone}";
            if (!\Illuminate\Support\Facades\Cache::add($lockKey, true, now()->addMinutes(15))) {
                Log::info("Skipped duplicate expert journey image for {$normalizedPhone} (already sent within 15m).");
                return false;
            }
        }

        $localPath = public_path('assets/emails/expert_order_journey.jpg');
        if (!is_file($localPath)) {
            return false;
        }

        $raw = @file_get_contents($localPath);
        if ($raw === false) {
            return false;
        }

        return $this->sendImage($normalizedPhone, base64_encode($raw), $caption);
    }

    /**
     * Send Video message
     */
    public function sendVideo($phone, $videoPath, $caption = '')
    {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        try {
            $response = Http::withoutVerifying()->asForm()->post("{$this->baseUrl}/messages/video", [
                'token' => $this->token,
                'to' => $phone,
                'video' => $videoPath,
                'caption' => $caption,
            ]);
            return $response->json('sent') === 'true';
        } catch (\Exception $e) {
            Log::error("WhatsApp sendVideo error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send Document/File message
     */
    public function sendDocument($phone, $filePath, $fileName, $caption = '')
    {
        $phone = preg_replace('/[^0-9]/', '', $phone);
        try {
            $response = Http::withoutVerifying()->asForm()->post("{$this->baseUrl}/messages/document", [
                'token' => $this->token,
                'to' => $phone,
                'document' => $filePath,
                'filename' => $fileName,
                'caption' => $caption,
            ]);
            return $response->json('sent') === 'true';
        } catch (\Exception $e) {
            Log::error("WhatsApp sendDocument error: " . $e->getMessage());
            return false;
        }
    }

    public function getStatus()
    {
        try {
            $response = Http::withoutVerifying()->get("{$this->baseUrl}/instance/status", [
                'token' => $this->token,
            ]);
            $data = $response->json();

            // Normalize status based on UltraMsg response structure
            if (isset($data['status']['accountStatus']['status'])) {
                $data['account_status'] = $data['status']['accountStatus']['status'];
            }

            return $data;

        } catch (\Exception $e) {
            Log::error("WhatsApp getStatus exception: " . $e->getMessage());
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }


    /**
     * Get QR Code
     */
    public function getQrCode()
    {
        return "{$this->baseUrl}/instance/qr?token={$this->token}";
    }

    /**
     * Logout / Disconnect
     */
    public function logout()
    {
        try {
            $response = Http::withoutVerifying()->asForm()->post("{$this->baseUrl}/instance/logout", [
                'token' => $this->token,
            ]);
            return $response->json();

        } catch (\Exception $e) {
            return ['status' => 'error', 'message' => $e->getMessage()];
        }
    }


    /**
     * Saudi Dialect Messages Templates
     */
    public static function getTemplate($type, $data = [])
    {
        $name = $data['name'] ?? '';
        $amount = $data['amount'] ?? '';
        $category = $data['category'] ?? '';
        $id = $data['id'] ?? '';
        
        $templates = [
            'new_expert_reg' => "مشرفنا الغالي .. فيه خبير جديد يبي ينضم لثمّن .. اسم الخبير {$name} .. شيك على بياناته باللوحة وخلص أموره يا بطل",
            'new_withdrawal' => "الخبير {$name} يبي يسحب أرباحه بمبلغ {$amount} ريال .. تكفى لا تبطي عليه وراجع الطلب الحين",
            'new_order_expert' => "يا خبير ثمّن .. جاك طلب تثمين جديد بقسمك [{$category}] ادخل استلمه الحين قبل يطير عليك",
            'order_accepted_other' => "معوض خير يا غالي .. الطلب رقم {$id} استلمه خبير ثاني .. خلك قريب للطلبات الجاية",
            'order_accepted_expert' => "كفو يا وحش .. استلمت الطلب رقم {$id} .. تكفى نبي فزعتك تسرع بالتقييم عشان العميل ينتظرك",
            'order_paid_customer' => "يا هلا والله .. تم استلام مبلغك لطلبك رقم {$id} .. طلبك الحين عند أفضل خبرائنا وخلك قريب بنبشرك قريب",
            'order_evaluating_customer' => "أبشر بالخير .. خبيرنا المختص بدأ الحين يشتغل على طلبك رقم {$id} .. شوي ويكون التقييم عندك",
            'order_ready_customer' => "أبشر بالخير\nتقييم طلبك رقم {$id} صار جاهز الحين تفضل شيك عليه بالتطبيق وعطنا رايك",
            'welcome_social' => "يا هلا والله بك يا {$name} في ثمّن .. نورتنا وشرفتنا وأي خدمة حنا بالخدمة",
            'withdrawal_approved' => "أبشر بالخير .. تمت الموافقة على طلب سحب أرباحك بمبلغ {$amount} ريال .. الحوالة في طريقها",
            'withdrawal_rejected' => "عذرا .. تم رفض طلب سحب الأرباح الخاص بك .. لمزيد من التفاصيل يرجى مراجعة لوحة التحكم أو التواصل مع الدعم",
            'expert_approved'  => "تستاهل .. تم تفعيل حسابك كخبير في تطبيق ثمّن .. الحين تقدر تستلم طلبات التثمين وتبدأ رحلتك معنا",
            'expert_order_done'=> "كفو  خبير ثمّن  ( الوافي ) .. أكملت تثمين الطلب رقم {$id} بنجاح .. وصلت للعميل نتيجة التثمين الحين .. نتطلع لطلبات أكثر معانا",
            'expert_evaluation_warning' => "تنبيه يا غالي .. مر أكثر من ساعة على استلامك الطلب رقم {$id} وما تم التقييم للحين .. فضلا قيّم في أسرع وقت عشان ما يسحب الطلب",
            'expert_order_withdrawn' => "للأسف خبيرنا العزيز ⚠️\nتم سحب الطلب رقم [{$id}] منك نظراً لتجاوز المهلة المحددة دون إنجاز التقييم، وتمت إعادته للمنافسة بين الخبراء.\nنرجو منك سرعة الرد وإنجاز الطلبات القادمة في وقتها حرصاً على استمرار عضويتك وتميزك معنا في تطبيق ثمّن 🤝",
            'order_reopened_for_experts' => "يا خبير ثمّن ⚡\nيوجد طلب تثمين متاح الآن للمنافسة في قسم [{$category}] (طلب رقم {$id}) بحاجة لتقييمك وخبرتك 🎯\nادخل استلمه الآن وبادر بتقييمه واكسب أرباحك 💰",

            // ─── تذكيرات الخبير كل 30 دقيقة ───
            'expert_reminder_30m' => "يا هلا خبيرنا الغالي 👋\nنود تذكيرك بالطلب رقم [{$id}]{$category} اللي استلمته قبل 30 دقيقة ⏱️\nالعميل ينتظر نتيجتك بفارغ الصبر.. تكفى نبي فزعتك تسرع بالتقييم وتخلصه بأسرع وقت 🤝",
            'expert_reminder_60m' => "تنبيه خبيرنا العزيز ⚠️\nمرت ساعة كاملة على استلامك للطلب رقم [{$id}]{$category} وما تم إنجاز التقييم حتى الآن ⏳\nفضلاً الإسراع بإنهاء التقييم لضمان جودة الخدمة ورضا العميل، ولتجنب سحب الطلب من حسابك.",
            'expert_reminder_90m' => "إنذار عاجل خبيرنا 🚨\nمرت ساعة ونصف على استلامك للطلب رقم [{$id}]{$category}!\nتبقى وقت محدود جداً قبل أن يقوم النظام بسحب الطلب وإتاحته للخبراء الآخرين.. نرجو الدخول وتقييم الطلب فوراً.",
            'expert_reminder_repeat' => "تذكير عاجل خبيرنا ⏱️\nالطلب رقم [{$id}]{$category} بانتظار اعتمادك النهائي في أقرب لحظة.. نأمل سرعة إنهائه الآن حرصاً على وقت العميل.",

            // ─── رسائل تطمين العميل كل 30 دقيقة (الخبير مشغول بطلبات أخرى والرجاء الصبر) ───
            'customer_reassurance_30m' => "يا هلا والله بك يا {$name} في ثمّن 🌟\nنود طمأنتك بأن خبيرنا المعتمد استلم طلبك رقم [{$id}] وشغال على فحصه وتدقيقه.. ولأن خبيرنا يحرص على التدقيق وقد يكون مرتبطاً بإنهاء بعض الفحوصات والطلبات السابقة نرجو منك التكرم بالتحلي بقليل من الصبر 🤝\nوبإذن الله تقريرك المعتمد يوصلك في أقرب وقت ✨\n\n- فريق ثمّن",
            'customer_reassurance_60m' => "أهلاً بك مجدداً يا {$name} 👋\nطلبك رقم [{$id}] ما زال قيد الفحص المتأني لدى خبيرنا المختص.. التدقيق الدقيق يأخذ بعض الوقت لضمان مطابقة تفاصيل السلعة وأسعار السوق العادلة 🔍\nنقدر ونشكر لك سعة صدرك وصبرك الجميل، وقريب جداً بنبشرك بالنتيجة 🎯\n\n- فريق ثمّن",
            'customer_reassurance_90m' => "مرحباً بك يا {$name} 🤍\nنتابع طلبك رقم [{$id}] أولاً بأول، ونود إبلاغك بأنه وصل لمراحله النهائية لدى الخبير المعتمد ⏳\nنشكرك جزيل الشكر على صبرك وتفهمك.. دقائق وتكون النتيجة بين يديك 🚀\n\n- فريق ثمّن",
            'customer_reassurance_repeat' => "يا هلا بك يا {$name}.. نود طمأنتك بأن طلبك رقم [{$id}] في مرحلة المراجعة والاعتماد النهائي لدى الخبير، وسنوافيك بالتقرير فور اعتماده.. شكراً لصبرك وثقتك بنا ✨\n\n- فريق ثمّن",

            // ─── استبيان رضا العميل بعد إنجاز التثمين ───
            'customer_satisfaction_survey' => "يا هلا بك يا {$name} في ثمّن 🌟\nتم إنجاز وتجهيز تقييم طلبك رقم [{$id}] بنجاح!\n\nيهمنا جداً معرفة مدى رضاك عن تجربة التثمين والخدمة، فضلاً اختر تقييمك معنا:\n\n😍 5 - ممتازة\n🙂 4 - جيدة\n😐 3 - متوسطة\n🙁 2 - سيئة\n😡 1 - سيئة جداً\n\n💬 يمكنك الرد مباشرة برقم تقييمك (من 1 إلى 5) في هذه المحادثة",
            'survey_reply_positive' => "نشكرك جزيل الشكر يا {$name} على تقييمك الرائع وثقتك الغالية في ثمّن 🌟\nسعداء دائماً بخدمتك ونتطلع لخدمتك في طلباتك القادمة بكل تميز 🤍\n\n- فريق ثمّن",
            'survey_reply_neutral' => "شكراً لك يا {$name} على تقييمك ومشاركتك لنا 🤝\nنعمل دائماً على تطوير خدماتنا لتكون تجربتك القادمة ممتازة بكل المقاييس ✨\n\n- فريق ثمّن",
            'survey_reply_negative' => "نعتذر منك بشدة يا {$name} عن عدم رضاك.. ملاحظتك محل اهتمامنا البالغ ورضاك هو غايتنا 🤝\nسيقوم فريق العناية بالعملاء بالتواصل معك مباشرة لمتابعة تفاصيل طلبك ومعالجة أي إشكالية فوراً بإذن الله 🙏\n\n- فريق ثمّن",
        ];

        return $templates[$type] ?? $type;
    }

    /**
     * Format a Call-To-Action action link for WhatsApp
     * E.g.
     * 📄 *اعرض الفاتورة* ⬅️
     * https://...
     *
     * @param string $label Action text (e.g. اعرض الفاتورة)
     * @param string $url Destination URL
     * @param string $icon Emoji icon (e.g. 📄, 🔐, 🔍)
     * @return string
     */
    public static function formatActionLink(string $label, string $url, string $icon = '🔗'): string
    {
        // Long signed URLs look suspicious in chat, so send a short clean link instead
        $shortUrl = \App\Models\ShortLink::shorten($url, $label);

        return "\n\n{$icon} *{$label}* ⬅️\n{$shortUrl}";
    }
}

