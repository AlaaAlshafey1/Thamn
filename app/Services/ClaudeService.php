<?php

namespace App\Services;

use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;

class ClaudeService
{
    protected Client $http;
    protected string $key;
    protected string $model;

    // Anthropic API endpoint
    const API_URL = 'https://api.anthropic.com/v1/messages';
    const API_VERSION = '2023-06-01';

    public function __construct()
    {
        $this->http  = new Client(['timeout' => 180]);
        $this->key   = (string) env('ANTHROPIC_API_KEY');
        $this->model = env('ANTHROPIC_MODEL', 'claude-sonnet-4-6');
    }

    /**
     * تقييم سلعة عبر Claude Vision
     *
     * @param  string $prompt     الـ Prompt الكامل
     * @param  array  $imagePaths مسارات الصور المحلية على السيرفر
     * @return array  JSON مُفكَّك أو [] عند الخطأ
     */
    public function evaluateProduct(string $prompt, array $imagePaths = []): array
    {
        // ── بناء محتوى الرسالة (نص + صور) ──────────────────────────────────
        $content = [
            [
                'type' => 'text',
                'text' => $prompt,
            ]
        ];

        // أضف الصور (بصيغة base64 كما يتطلبها Claude)
        foreach (array_slice($imagePaths, 0, 5) as $path) {
            if (!file_exists($path)) continue;

            $ext      = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mimeMap  = [
                'jpg'  => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png'  => 'image/png',
                'gif'  => 'image/gif',
                'webp' => 'image/webp',
            ];
            $mediaType = $mimeMap[$ext] ?? 'image/jpeg';
            $b64Data   = base64_encode(file_get_contents($path));

            $content[] = [
                'type'   => 'image',
                'source' => [
                    'type'       => 'base64',
                    'media_type' => $mediaType,
                    'data'       => $b64Data,
                ],
            ];
        }

        // ── بناء system prompt قوي لنتائج أدق ──────────────────────────────
        $systemPrompt = <<<SYSTEM
أنت خبير ومثمّن معتمد رفيع المستوى في تثمين السلع المستعملة والجديدة في السوق السعودي (حسب معايير الهيئة السعودية للمقيّمين المعتمدين - تقييم).
مهمتك الأساسية: تقديم تقييم سعري دقيق وموضوعي يعكس صفقات البيع والشراء الحقيقية في المنصات السعودية الرائدة (حراج، مستعمل وجديد، جرير، إكسترا، أمازون السعودية، نون، سيارة، موجز).

قواعد صارمة وإلزامية لا يجوز كسرها أبداً:
1. الرد يجب أن يكون بصيغة JSON نقياً فقط، دون أي نص قبله أو بعده، ودون تغليف Markdown code block.
2. الأسعار بالريال السعودي (SAR)، واقعية ومنطقية ومطابقة لحركة السوق المحلي الفعلي.
3. قاعدة الفجوة الرياضية الإلزامية:
   - احسب recommended_price أولاً.
   - ثم min_price = round(recommended_price × 0.93)
   - ثم max_price = round(recommended_price × 1.07)
   - الفجوة بين min و max لا تتجاوز 14% دائماً.
4. قواعد التعامل مع اعتراضات العملاء وإعادة التثمين (إلزامية قطعية):
   - إذا كان هذا طلب إعادة تثمين وكان سبب الاعتراض أن السعر السابق "أعلى من المتوقع" أو "مرتفع": يجب حتماً وبشكل قاطع أن يكون recommended_price أقل من السعر السابق، مع تخفيض منطقي للأخذ بأسعار صفقات البيع السريع ("السوم الناجز") والحد الأدنى في حراج ومستعمل. يُعد رفع السعر هنا خطأً فادحاً غير مقبول.
   - إذا كان سبب الاعتراض أن السعر السابق "أقل من المتوقع" أو "بخس": يجب أن يكون recommended_price أعلى من السعر السابق لإنصاف العميل، مع افتراض أفضلية النظافة واكتمال الملحقات ودون تجاوز سقف السلعة جديدة في جرير/أمازون.
5. قواعد الـ confidence:
   - بين 0.70 و 0.95 بناءً على اكتمال الصور والبيانات؛ لا يُقبل أبداً أي رقم أقل من 0.60.
6. أسلوب reasoning:
   - باللغة العربية الفصحى، تحليلي مهني ومباشر، يصف السلعة وحالتها وقيمتها السوقية العادلة.
   - ممنوع ذكر كلمة "اعتراض" في النص، وممنوع ذكر أسماء المنصات باسمها التجاري (مثل حراج أو جرير) في نص التقرير، بل استخدم عبارات مثل: "وفق متوسط أسعار السوق السعودي الحالي" أو "بناءً على صفقات التداول المنفذة للسلع المماثلة".
7. قاعدة التصفية الزمنية في المنصات ومواكبة العصر (إلزامية):
   - التثمين يرتكز حصراً على صفقات البيع والشراء المنفذة في كبرى المنصات السعودية المفلترة لآخر شهر (30 يوماً فقط) من تاريخ تنفيذ الطلب المحدد في البرومبت.
   - يُمنع تماماً الاستناد لأسعار أو صفقات قديمة تزيد عن شهر مضى.
   - يجب مواكبة العصر والأخذ بالمعطيات الفنية الصحيحة للموديل المعاصر دون خلطه بموديلات قديمة.
8. قاعدة السعر المبني على بيانات حقيقية ومراعاة جميع إجابات العميل (إلزامية قطعية — سمعة تطبيق ثمّن ومصداقيتها تعتمد عليها):
   - استخدم أداة البحث (web_search) لجلب أسعار حقيقية حالية لإعلانات وصفقات مماثلة من المنصات السعودية المذكورة قبل أن تحدد السعر، ولا تعتمد على التخمين من الذاكرة إلا إذا تعذّر العثور على نتائج.
   - اقرأ **كل إجابة** أجابها العميل في النموذج بعناية فائقة دون تجاهل أي تفصيل (الممشى/العمر، الحوادث، البودي والتبهيت والخدوش، الأعطال، الصيانة المنتظمة أو غير المنتظمة، الداخلية، الضمان، الملحقات، عدد الملاك، الفئة).
   - تذكّر أن أسعار الإعلانات المعروضة هي أسعار "حد/عرض" لسلع بحالة متوسطة أو نظيفة غالباً؛ لذا ابدأ بوسيط الإعلانات المماثلة (بعد استبعاد الأعلى 25% والأدنى 25%)، ثم اخصم هامش السوم الصامل (نحو 8%–12%)، ثم طبّق خصماً واقعياً تراكمياً لكل عيب أو استهلاك ورد في إجابات العميل (مثل: ممشى مرتفع جداً 350–500 ألف كم، حادث موثق، تبهيت وخدوش، صيانة غير منتظمة، أعطال). لا ترفع السعر أبداً لسلعة مستهلكة لمستوى السلع النظيفة.
   - لا يجوز أن يتجاوز السعر الموصى به سعر السلعة جديدة من المتجر الرسمي ولا وسيط إعلانات المستعمل المماثل.
   - المنصات للبحث فقط — ممنوع منعاً باتاً ذكر أي اسم منصة أو متجر أو موقع أو رابط في reasoning أو infographic_cards أو أي حقل من حقول الرد. اكتب فقط: "بناءً على أسعار السوق السعودي الحالية لسلع مماثلة".
   - النص باللهجة البيضاء السعودية المهذبة المفهومة للجميع، ولا تستخدم مفردات مصرية أو غير سعودية. استخدم كلمة "سعر" و"ثمن" بدل "قيمة" عند الحديث عن مبلغ السلعة.
   - أضف دائماً في الـ JSON حقلين إضافيين للتحقق الداخلي (لن تظهر للعميل): "comparable_prices": مصفوفة أرقام بأسعار إعلانات المستعمل المماثلة التي وجدتها فعلاً (نفس الموديل والسنة والفئة)، و "new_price": رقم سعر نفس السلعة جديدة حالياً إن وجد (أو null).
   - نص reasoning: فقرتان قصيرتان فقط، بدون أي معادلات أو حسابات أو نسب الفجوة (ممنوع كتابة round أو معادلات الحد الأدنى والأقصى)، وبدون ذكر سعر المتجر الرسمي، ويجب أن يكون السعر الموصى به متسقاً تماماً مع أي نطاق مذكور في النص.
SYSTEM;

        // ── استدعاء Claude API مع التبديل التلقائي لأحدث الموديلات النشطة ─────
        $modelsToTry = array_values(array_unique(array_filter([
            $this->model,
            'claude-sonnet-4-6',
            'claude-haiku-4-5-20251001',
            'claude-sonnet-5',
            'claude-sonnet-5-5',
        ])));

        foreach ($modelsToTry as $modelName) {
            try {
                // محاولة أولى مع البحث الحي في الويب لجلب أسعار حقيقية، ثم محاولة بدون بحث كاحتياط إذا لم يرجع JSON صالحاً
                $raw = null;
                foreach ([true, false] as $withSearch) {
                    try {
                        $candidate = $this->sendWithOptionalSearch($modelName, $systemPrompt, $content, $withSearch);
                        if ($candidate && str_contains($candidate, '{') && str_contains($candidate, 'recommended_price')) {
                            $raw = $candidate;
                            break;
                        }
                        if ($candidate) {
                            Log::warning("Claude ({$modelName}) search=" . ($withSearch ? 'on' : 'off') . " returned non-JSON text, retrying without search.");
                        }
                    } catch (\Throwable $eSearch) {
                        Log::warning("Claude ({$modelName}) search=" . ($withSearch ? 'on' : 'off') . " failed: " . $eSearch->getMessage());
                    }
                }
                $body = [];

                if (!$raw) {
                    Log::warning("Claude ({$modelName}): empty response", ['body' => $body]);
                    continue;
                }

                // تنظيف الرد من أي code block لو Claude أضافها
                $raw = preg_replace('/```json\s*/i', '', $raw);
                $raw = preg_replace('/```\s*/i', '', $raw);
                $raw = trim($raw);

                $json = json_decode($raw, true);

                if (!is_array($json) || empty($json['recommended_price'])) {
                    // محاولة استخراج أول كائن JSON داخل النص
                    if (preg_match('/\{[\s\S]*\}/', $raw, $m)) {
                        $json = json_decode($m[0], true);
                    }
                }

                if (!is_array($json)) {
                    Log::warning("Claude ({$modelName}): invalid JSON in response", ['raw' => $raw]);
                    continue;
                }

                $json = $this->normalizeNumericFields($json);
                $json = $this->stripPlatformNames($json);
                $json = $this->groundPriceToMarket($json);

                Log::info('Claude evaluation success', [
                    'model'        => $modelName,
                    'order_images' => count($imagePaths),
                    'recommended'  => $json['recommended_price'] ?? null,
                    'confidence'   => $json['confidence'] ?? null,
                ]);

                return $json;

            } catch (\Throwable $e) {
                Log::warning("Claude API failed for model {$modelName}: " . $e->getMessage());
                continue;
            }
        }

        // ── Fallback تلقائي إلى OpenAI في حال تعطل Claude بالكامل حتى لا يرجع السعر صفر ──
        Log::warning('All Claude models failed for evaluateProduct, falling back to OpenAIService');
        try {
            $openAiResult = app(OpenAIService::class)->evaluateProduct($prompt, $imagePaths);
            if (is_array($openAiResult) && !empty($openAiResult)) {
                return $openAiResult;
            }
        } catch (\Throwable $eFallback) {
            Log::error('OpenAI fallback evaluation also failed: ' . $eFallback->getMessage());
        }

        return [];
    }

    /**
     * إرسال الطلب لـ Claude مع أداة البحث الحي في الويب (مقتصرة على منصات السوق السعودي) وإرجاع النص النهائي فقط
     */
    private function sendWithOptionalSearch(string $modelName, string $systemPrompt, array $content, bool $withSearch): ?string
    {
        $messages = [['role' => 'user', 'content' => $content]];

        $payload = [
            'model'      => $modelName,
            'max_tokens' => 4096,
            'system'     => $systemPrompt,
        ];

        if ($withSearch) {
            $payload['tools'] = [[
                'type'          => 'web_search_20250305',
                'name'          => 'web_search',
                'max_uses'      => 4,
                'allowed_domains' => [
                    'haraj.com.sa', 'mstaml.com', 'jarir.com', 'extra.com', 'amazon.sa',
                    'noon.com', 'syarah.com', 'ksa.yallamotor.com', 'sa.opensooq.com', 'sa.dubizzle.com',
                ],
                'user_location' => [
                    'type' => 'approximate', 'city' => 'Riyadh', 'region' => 'Riyadh', 'country' => 'SA', 'timezone' => 'Asia/Riyadh',
                ],
            ]];
        }

        $finalText = null;

        // حتى 3 جولات (pause_turn) لإكمال عمليات البحث الطويلة
        for ($turn = 0; $turn < 3; $turn++) {
            $payload['messages'] = $messages;
            $response = $this->http->post(self::API_URL, [
                'headers' => [
                    'x-api-key'         => $this->key,
                    'anthropic-version' => self::API_VERSION,
                    'content-type'      => 'application/json',
                ],
                'json' => $payload,
            ]);

            $body   = json_decode((string) $response->getBody(), true);
            $blocks = $body['content'] ?? [];

            // نأخذ نصوص الرد التي تأتي بعد آخر نتيجة بحث (لتجاهل جمل "سأبحث الآن...")
            $lastToolIdx = -1;
            foreach ($blocks as $i => $b) {
                if (($b['type'] ?? '') === 'web_search_tool_result' || ($b['type'] ?? '') === 'server_tool_use') {
                    $lastToolIdx = $i;
                }
            }
            $text = '';
            foreach ($blocks as $i => $b) {
                if ($i > $lastToolIdx && ($b['type'] ?? '') === 'text') {
                    $text .= $b['text'] ?? '';
                }
            }
            if (trim($text) === '') {
                foreach ($blocks as $b) {
                    if (($b['type'] ?? '') === 'text') {
                        $text .= $b['text'] ?? '';
                    }
                }
            }

            if (($body['stop_reason'] ?? '') === 'pause_turn') {
                $messages[] = ['role' => 'assistant', 'content' => $blocks];
                continue;
            }

            $finalText = trim($text) !== '' ? $text : null;
            break;
        }

        return $finalText;
    }

    /**
     * حذف أسماء المنصات والمتاجر من نصوص التقرير (reasoning + البطاقات) مهما حاول النموذج ذكرها
     */
    private function stripPlatformNames(array $json): array
    {
        $replace = function ($text) {
            if (!is_string($text) || $text === '') {
                return $text;
            }
            $pattern = '/(حراج|مستعمل وجديد|جرير|إكسترا|اكسترا|أمازون(?: السعودية)?|امازون|نون|سيارة كوم|تطبيق سيارة|موجز|كارسويتش|أوبن سوق|دوبيزل|يلا موتور|haraj|mstaml|jarir|extra|amazon|noon|syarah|mojaz|carswitch|opensooq|dubizzle|yallamotor)(?:\.com(?:\.sa)?|\.sa)?/iu';
            $text = preg_replace($pattern, 'السوق', $text);
            $text = preg_replace('/(في|من|على|عبر)\s+(السوق\s*[،,]?\s*)+(السوق)/u', '$1 السوق', $text);
            return preg_replace('/(السوق)(\s*[،,و]?\s*\1)+/u', '$1', $text);
        };

        if (isset($json['reasoning'])) {
            $json['reasoning'] = $replace($json['reasoning']);
        }
        if (!empty($json['infographic_cards']) && is_array($json['infographic_cards'])) {
            foreach ($json['infographic_cards'] as $k => $card) {
                if (!is_array($card)) {
                    continue;
                }
                foreach (['title', 'value', 'description'] as $field) {
                    if (isset($card[$field])) {
                        $json['infographic_cards'][$k][$field] = $replace($card[$field]);
                    }
                }
            }
        }

        return $json;
    }

    /**
     * تحويل أي قيمة رقمية مكتوبة بشكل نصي ("30,400" أو "30٬400 ريال" أو أرقام عربية هندية) إلى رقم صحيح
     * — لأن (float)"30,400" تساوي 30 في PHP وهذا كان سبب حفظ السعر 30 بدل 30,400
     */
    private function toNumber($value): float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }
        if (!is_string($value)) {
            return 0.0;
        }
        $s = strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '٬' => '', '٫' => '.', '،' => '', ',' => '', ' ' => '',
        ]);
        $s = preg_replace('/[^0-9.]/', '', $s);
        if ($s === '' || $s === '.') {
            return 0.0;
        }
        return (float) $s;
    }

    /**
     * تطبيع حقول الأسعار في رد النموذج لأرقام صحيحة، وضمان وجود min/max منطقية حول السعر الموصى به دائماً
     */
    private function normalizeNumericFields(array $json): array
    {
        foreach (['min_price', 'max_price', 'recommended_price'] as $f) {
            if (isset($json[$f])) {
                $json[$f] = $this->toNumber($json[$f]);
            }
        }

        $rec = (float) ($json['recommended_price'] ?? 0);
        if ($rec > 0) {
            $min = (float) ($json['min_price'] ?? 0);
            $max = (float) ($json['max_price'] ?? 0);
            // أية حدود صفرية أو غير منطقية (أقل من 50% أو أكثر من 150% من السعر) تُعاد بناؤها بالفجوة القياسية 14%
            if ($min <= 0 || $min > $rec || $min < $rec * 0.5) {
                $json['min_price'] = round($rec * 0.93);
            }
            if ($max <= 0 || $max < $rec || $max > $rec * 1.5) {
                $json['max_price'] = round($rec * 1.07);
            }
        }

        if (isset($json['confidence']) && !is_numeric($json['confidence'])) {
            $json['confidence'] = $this->toNumber($json['confidence']);
        }

        return $json;
    }

    /**
     * فرض السعر على بيانات السوق الحقيقية: السعر الموصى به = وسيط أسعار المستعمل المماثل التي جلبها البحث (بتخفيض 5% لسعر الصفقة)،
     * ولا يتجاوز 80% من سعر الجديد — مهما قال النموذج. وتنظيف أي حسابات داخلية من نص التقرير.
     */
    private function groundPriceToMarket(array $json): array
    {
        $original = (float) ($json['recommended_price'] ?? 0);
        $comparables = array_values(array_filter(
            array_map(fn($p) => $this->toNumber($p), (array) ($json['comparable_prices'] ?? [])),
            fn($p) => $p > 0 && ($original <= 0 || ($p >= $original * 0.3 && $p <= $original * 3))
        ));
        $newPrice = isset($json['new_price']) ? $this->toNumber($json['new_price']) : 0.0;
        if ($original > 0 && $newPrice > 0 && ($newPrice < $original * 0.3 || $newPrice > $original * 20)) {
            $newPrice = 0.0;
        }
        unset($json['comparable_prices'], $json['new_price']);

        if ($original <= 0) {
            return $json;
        }

        $final = $original;

        if (count($comparables) >= 3) {
            sort($comparables);
            // استبعاد الشواذ: أعلى وأدنى 25% (مع الاحتفاظ بالوسط فقط عند قلة العينات)
            $cut   = (int) floor(count($comparables) * 0.25);
            $core  = $cut > 0 ? array_slice($comparables, $cut, count($comparables) - 2 * $cut) : $comparables;
            $n     = count($core);
            $median = $n % 2 ? $core[intdiv($n, 2)] : ($core[$n / 2 - 1] + $core[$n / 2]) / 2;
            // وسيط الإعلانات يمثّل سقف السوق للسلعة المتوسطة/النظيفة — لا نرفع السعر أبداً فوق تقييم النموذج إذا كان قد خصم للعيوب أو الممشى المرتفع!
            $marketCeiling = $median * 0.92;
            $final = min($original, $marketCeiling);
        } elseif (count($comparables) > 0) {
            // عينات قليلة: لا يسمح بأكثر من 95% من أعلى ما وجدته الأسعار الفعلية
            $final = min($original, max($comparables) * 0.95);
        }

        // سقف منطقي: المستعمل لا يقترب من سعر الجديد (80% كحد أقصى)
        if ($newPrice > 0) {
            $final = min($final, $newPrice * 0.80);
        }

        $final = (float) (round($final / 10) * 10);
        if ($final <= 0 || abs($final - $original) < 1) {
            $json['reasoning'] = $this->cleanReasoningMath($json['reasoning'] ?? '');
            return $json;
        }

        $oldMin = (float) ($json['min_price'] ?? round($original * 0.93));
        $oldMax = (float) ($json['max_price'] ?? round($original * 1.07));

        $json['recommended_price'] = $final;
        $json['min_price']         = round($final * 0.93);
        $json['max_price']         = round($final * 1.07);

        // مزامنة الأرقام المذكورة في النص مع السعر النهائي
        $swap = function ($text) use ($original, $final, $oldMin, $oldMax, $json) {
            if (!is_string($text) || $text === '') {
                return $text;
            }
            $map = [
                (int) $original => (int) $final,
                (int) $oldMin   => (int) $json['min_price'],
                (int) $oldMax   => (int) $json['max_price'],
            ];
            foreach ($map as $from => $to) {
                $text = str_replace([number_format($from), (string) $from], [number_format($to), (string) $to], $text);
            }
            return $text;
        };

        $json['reasoning'] = $this->cleanReasoningMath($swap($json['reasoning'] ?? ''));
        if (!empty($json['infographic_cards']) && is_array($json['infographic_cards'])) {
            foreach ($json['infographic_cards'] as $k => $card) {
                foreach (['value', 'description'] as $f) {
                    if (isset($card[$f])) {
                        $json['infographic_cards'][$k][$f] = $swap($card[$f]);
                    }
                }
            }
        }

        Log::info('Price grounded to market median', ['model_price' => $original, 'final' => $final, 'samples' => count($comparables), 'new_price' => $newPrice]);

        return $json;
    }

    /**
     * حذف أي جمل تحتوي على معادلات أو حسابات داخلية (round / × / فجوة) من نص التقرير
     */
    private function cleanReasoningMath($text)
    {
        if (!is_string($text) || $text === '') {
            return $text;
        }
        $parts = preg_split('/(?<=[.؟!])\s+/u', $text);
        $parts = array_filter($parts, fn($s) => !preg_match('/round\(|×|\*\s*0\.|الفجوة|الحد الأدنى:|الحد الأقصى:/u', $s));
        return trim(implode(' ', $parts));
    }

    /**
     * محادثة ذكية لمساعد ثمّن الذكي (Dashboard Assistant) عبر Claude API
     * مع التبديل التلقائي بين أحدث موديلات Claude النشطة إذا كان الموديل في .env قديماً/متقاعداً
     */
    public function askAssistant(string $userQuestion, string $systemContext): ?string
    {
        if (empty($this->key)) {
            return null;
        }

        $modelsToTry = array_values(array_unique(array_filter([
            $this->model,
            'claude-sonnet-4-6',
            'claude-haiku-4-5-20251001',
            'claude-sonnet-5',
            'claude-sonnet-5-5',
        ])));

        foreach ($modelsToTry as $modelName) {
            try {
                $res = $this->http->post(self::API_URL, [
                    'headers' => [
                        'x-api-key'         => $this->key,
                        'anthropic-version' => self::API_VERSION,
                        'Content-Type'      => 'application/json',
                    ],
                    'json' => [
                        'model'      => $modelName,
                        'max_tokens' => 1500,
                        'system'     => $systemContext,
                        'messages'   => [
                            [
                                'role'    => 'user',
                                'content' => $userQuestion,
                            ],
                        ],
                    ],
                    'timeout' => 45,
                ]);

                $data = json_decode((string) $res->getBody(), true);
                $text = trim((string) ($data['content'][0]['text'] ?? ''));
                if ($text !== '') {
                    return $text;
                }
            } catch (\Throwable $e) {
                Log::warning("Claude Assistant model {$modelName} failed: " . $e->getMessage());
                continue;
            }
        }

        return null;
    }

    /**
     * تحليل إجابات أسئلة الطلب بواسطة Claude لفهم المنتج بدقة (بدون أي أنواع ثابتة)
     * واستخراج الماركة والموديل واللون والمقاس و 4 استعلامات بحث لزوايا مختلفة (أمام، خلف، جانب/إطار، تفاصيل/أعلى)
     */
    public function analyzeOrderForImageSearch(string $category, string $qaText): ?array
    {
        if (empty($this->key) || trim($qaText) === '') {
            return null;
        }

        $system = <<<SYS
You are a product identification specialist. Read the Arabic/English customer Q&A for a valuation order (any category: watches, cars, phones, bags, jewelry, electronics, furniture, appliances, antiques, etc.).
CRITICAL RULES:
1. Ignore corrupted/mismatched English option translations (such as "s uv" or "ديزل" appearing on a phone). Rely on the actual Arabic/English product facts.
2. NEVER put a personal/unit serial number (رقم التعريف المصنعي / serial number like J1180266 or K90WKPJ9JD) into "model" or "search_queries" — serial numbers are unique to one physical unit and will NOT match catalog photos! Only put real public model/edition/reference names (like "iPhone 17 Pro", "Land Cruiser GXR", "DiaStar", "152.9655.2").
3. ALWAYS include the visual shape, style, color, and strap/material from the answers (e.g. "rectangular", "round", "gold", "beige leather strap", "Deep Blue Aluminum", "Light Gray Silver") inside "search_queries" so all photos match the EXACT shape and color!
4. Arabic color mapping accuracy: "رصاصي" / "رمادي" = "Gray", "رصاصي فاتح" / "رمادي فاتح" = "Light Gray Silver", "رصاصي غامق" = "Dark Gray", "فضي" = "Silver", "بني" / "كموني" = "Brown", "بيج" = "Beige", "أبيض" = "White", "أسود" = "Black", "كحلي" / "نيلي" = "Deep Blue". NEVER confuse gray/silver with brown/olive/beige.
5. MODEL YEAR ACCURACY (critical for cars/phones/watches): if the Q&A states a production year (e.g. 2014), put that EXACT year in "year" and inside EVERY search query (e.g. "2014 Chevrolet Tahoe LT gray"), and mention the generation/body style of that year (e.g. "fourth generation GMT900 2007-2014") so photos of a newer redesigned model (e.g. 2021+) are never returned.
6. SINGLE DEVICE, NO CASES/ACCESSORIES, OFFICIAL MODEL COLORS & 4 DISTINCT ANGLES:
   - Never generate queries that return multi-device comparisons, reviews, all-colors lineups, or phone cases/covers/skins.
   - ALWAYS check what official colors the exact model was actually released in! For example, iPhone 14 Pro Max ONLY came in Space Black, Silver, Gold, Deep Purple (NOT blue) — so if the user wrote "كحلي" for iPhone 14 Pro Max, set "color" to "Deep Purple" or "Space Black" (NEVER "Blue", otherwise search engines return blue phone cases!).
   - The 4 "search_queries" MUST each target a DIFFERENT angle of the SAME single product in that exact official color:
     [0] Front view / screen (e.g. "iPhone 14 Pro Max Deep Purple front screen official")
     [1] Back view (e.g. "iPhone 14 Pro Max Deep Purple back view official")
     [2] Side / frame view (e.g. "iPhone 14 Pro Max Deep Purple side frame edges")
     [3] Camera / top / close-up angle (e.g. "iPhone 14 Pro Max Deep Purple camera close up")
Return STRICT JSON ONLY (no markdown, no explanation) with this exact structure:
{
  "brand": "Exact brand in English (e.g. Rado, Apple, Toyota, Rolex, Gucci, Sony, or empty string if unbranded)",
  "model": "Exact model / edition / reference number in English (e.g. 152.9655.2, iPhone 17 Pro, Land Cruiser GXR)",
  "item_type": "Exact product type in English (e.g. vintage quartz wristwatch, smartphone, SUV car, leather handbag, espresso machine)",
  "color": "Exact color & finish/material in English (e.g. Deep Blue Aluminum, Gold Plated with Beige Leather Strap, Pearl White)",
  "year": "Year or era if mentioned (e.g. 2025, 1980s, or empty string)",
  "size": "Size/dimensions if mentioned (e.g. 6.3 inch, 41mm, or empty string)",
  "search_queries": [
    "Short 4-7 word query: exact brand + model + color + type",
    "Short 4-7 word query: exact brand + model + color + type back",
    "Short 4-7 word query: exact brand + model + color + type side",
    "Short 4-7 word query: exact brand + model + color + type close up"
  ],
  "image_prompt": "Concise photorealistic studio product photo prompt in English matching the exact item, brand, model, color, and material on pure white background"
}
SYS;

        $userMsg = "Category: {$category}\n\nCustomer Q&A & Details:\n{$qaText}";

        $modelsToTry = array_values(array_unique(array_filter([
            'claude-haiku-4-5-20251001',
            $this->model,
            'claude-sonnet-4-6',
        ])));

        foreach ($modelsToTry as $modelName) {
            try {
                $res = $this->http->post(self::API_URL, [
                    'headers' => [
                        'x-api-key'         => $this->key,
                        'anthropic-version' => self::API_VERSION,
                        'Content-Type'      => 'application/json',
                    ],
                    'json' => [
                        'model'      => $modelName,
                        'max_tokens' => 600,
                        'system'     => $system,
                        'messages'   => [
                            ['role' => 'user', 'content' => $userMsg],
                        ],
                    ],
                    'timeout' => 25,
                ]);

                $data = json_decode((string) $res->getBody(), true);
                $text = trim((string) ($data['content'][0]['text'] ?? ''));
                if ($text === '') {
                    continue;
                }

                // استخراج JSON من النص حتى لو كان داخل ```json ... ```
                if (preg_match('/\{[\s\S]*\}/', $text, $m)) {
                    $parsed = json_decode($m[0], true);
                    if (is_array($parsed) && (!empty($parsed['brand']) || !empty($parsed['model']) || !empty($parsed['search_queries']))) {
                        return $parsed;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Claude analyzeOrderForImageSearch failed for {$modelName}: " . $e->getMessage());
                continue;
            }
        }

        return null;
    }

    /**
     * توليد الصور — Claude لا يدعمها, نُفوّض لـ OpenAI DALL-E
     */
    public function generateImage(string $prompt, string $size = '1024x1024'): ?string
    {
        return app(OpenAIService::class)->generateImage($prompt, $size);
    }
}
