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
                $response = $this->http->post(self::API_URL, [
                    'headers' => [
                        'x-api-key'         => $this->key,
                        'anthropic-version' => self::API_VERSION,
                        'content-type'      => 'application/json',
                    ],
                    'json' => [
                        'model'      => $modelName,
                        'max_tokens' => 2048,
                        'system'     => $systemPrompt,
                        'messages'   => [
                            [
                                'role'    => 'user',
                                'content' => $content,
                            ]
                        ],
                    ],
                ]);

                $body = json_decode((string) $response->getBody(), true);
                $raw  = $body['content'][0]['text'] ?? null;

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
3. ALWAYS include the visual shape, style, color, and strap/material from the answers (e.g. "rectangular", "round", "gold", "beige leather strap", "Deep Blue Aluminum") inside "search_queries" so all photos match the EXACT shape and color!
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
