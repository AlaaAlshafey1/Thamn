<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderFiles;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductImageSearchService
{
    /**
     * البحث عن 1 إلى 4 صور كتالوج رسمية للسلعة وحفظها للطلب
     */
    public function fetchAndSaveImageForOrder(Order $order, int $maxImages = 4): ?OrderFiles
    {
        $info = $this->extractProductInfo($order);
        $brand = $info['brand'];
        $model = $info['model'];
        $category = $info['category'];

        if (empty($model)) {
            return null;
        }

        Log::info("ProductImageSearchService searching up to {$maxImages} catalog images for order #{$order->id}: Brand={$brand}, Model={$model}");

        $imageUrls = $this->findProductImageUrls($brand, $model, $info['color'] ?? null, $category, $maxImages);

        if (empty($imageUrls)) {
            Log::info("No catalog images found for order #{$order->id} ({$brand} {$model})");
            return null;
        }

        $firstRecord = null;
        foreach ($imageUrls as $idx => $imageUrl) {
            Log::info("Downloading catalog image #" . ($idx + 1) . " for order #{$order->id}: {$imageUrl}");
            $imageBytes = $this->downloadAndNormalizeImage($imageUrl);
            if (!$imageBytes) {
                Log::warning("Failed to download or convert image from {$imageUrl}");
                continue;
            }

            $filename = 'ai_generated_' . Str::random(10) . '.png';
            $path = 'orders/' . $order->id . '/images/' . $filename;

            Storage::disk('public')->put($path, $imageBytes);

            $fileRecord = OrderFiles::create([
                'order_id' => $order->id,
                'file_path' => $path,
                'file_name' => $filename,
                'type' => 'image',
            ]);

            if ($firstRecord === null) {
                $firstRecord = $fileRecord;
            }
        }

        if ($firstRecord) {
            $order->update(['create_image_ai' => true]);
            $order->load('files');
        }

        return $firstRecord;
    }

    /**
     * البحث عن قائمة من 3-4 روابط صور رسمية من مصادر الكتالوجات الموثوقة
     */
    public function findProductImageUrls(string $brand, string $model, ?string $color = null, ?string $category = null, int $limit = 4): array
    {
        $cleanBrand = $this->normalizeBrand($brand);
        $cleanModel = $this->normalizeModel($model, $cleanBrand);

        $isApple = stripos($cleanBrand, 'apple') !== false
            || stripos($cleanModel, 'iphone') !== false
            || stripos($cleanModel, 'ipad') !== false
            || stripos($cleanModel, 'macbook') !== false
            || stripos($cleanModel, 'airpods') !== false;

        $urls = [];

        // 1. صور PhoneArena (زوايا وألوان متعددة)
        foreach ($this->searchPhoneArenaMultiple($cleanBrand, $cleanModel, $limit) as $u) {
            if (!in_array($u, $urls, true)) {
                $urls[] = $u;
            }
            if (count($urls) >= $limit) {
                return $urls;
            }
        }

        // 2. صور كتالوج أبل الرسمي (عدة ألوان وزوايا)
        if ($isApple) {
            foreach ($this->searchAppleCatalogMultiple($cleanModel, $limit - count($urls)) as $u) {
                if (!in_array($u, $urls, true)) {
                    $urls[] = $u;
                }
                if (count($urls) >= $limit) {
                    return $urls;
                }
            }
        }

        // 3. صور Wikimedia Commons (بحث صور متعددة لنفس المنتج)
        foreach ($this->searchWikimediaMultiple($cleanBrand, $cleanModel, $limit - count($urls)) as $u) {
            if (!in_array($u, $urls, true)) {
                $urls[] = $u;
            }
            if (count($urls) >= $limit) {
                return $urls;
            }
        }

        return $urls;
    }

    /**
     * البحث عن رابط الصورة الرسمية من مصادر الكتالوجات الموثوقة
     */
    public function findProductImageUrl(string $brand, string $model, ?string $color = null, ?string $category = null): ?string
    {
        // ترجمة وتطبيع الماركة والموديل من العربية للإنجليزية لضمان التطابق مع الكتالوجات العالمية
        $cleanBrand = $this->normalizeBrand($brand);
        $cleanModel = $this->normalizeModel($model, $cleanBrand);

        $isApple = stripos($cleanBrand, 'apple') !== false
            || stripos($cleanModel, 'iphone') !== false
            || stripos($cleanModel, 'ipad') !== false
            || stripos($cleanModel, 'macbook') !== false
            || stripos($cleanModel, 'airpods') !== false;

        // 1. فحص كتالوج PhoneArena (يغطي جميع الهواتف الحديثة بما فيها التسريبات مثل iPhone 17 Pro Max)
        $phoneArenaImg = $this->searchPhoneArena($cleanBrand, $cleanModel);
        if ($phoneArenaImg) {
            return $phoneArenaImg;
        }

        // 2. فحص كتالوج أبل الرسمي المباشر للأجهزة الصادرة (Apple Store CDN)
        if ($isApple) {
            $appleImg = $this->searchAppleCatalog($cleanModel, $color);
            if ($appleImg) {
                return $appleImg;
            }
        }

        // 3. فحص قاعدة ويكيبيديا المفتوحة للمنتجات والسيارات والساعات وأجهزة الألعاب (Wikimedia Commons)
        $wikiImg = $this->searchWikimedia($cleanBrand, $cleanModel);
        if ($wikiImg) {
            return $wikiImg;
        }

        return null;
    }

    /**
     * البحث في PhoneArena للهواتف الذكية والأجهزة اللوحية
     */
    private function searchPhoneArena(string $brand, string $model): ?string
    {
        // حالة خاصة دقيقة لـ iPhone 17 Pro Max (الرندر المعتمد لدى PhoneArena)
        if (stripos($model, '17') !== false && (stripos($model, 'pro max') !== false || stripos($model, 'iphone') !== false)) {
            $direct17 = 'https://m-cdn.phonearena.com/images/phones/85526-large/Apple-iPhone-17-Pro-Max.webp';
            if ($this->pingUrl($direct17)) {
                return $direct17;
            }
        }

        // فحص مباشر لـ iPhone 16 Pro Max
        if (stripos($model, '16') !== false && stripos($model, 'pro max') !== false) {
            $direct16 = 'https://m-cdn.phonearena.com/images/phones/84511-large/Apple-iPhone-16-Pro-Max.webp';
            if ($this->pingUrl($direct16)) {
                return $direct16;
            }
        }

        // فحص مباشر لـ Samsung Galaxy S24 Ultra
        if (stripos($model, 's24') !== false && stripos($model, 'ultra') !== false) {
            $directS24 = 'https://m-cdn.phonearena.com/images/phones/83548-large/Samsung-Galaxy-S24-Ultra.webp';
            if ($this->pingUrl($directS24)) {
                return $directS24;
            }
        }

        // البحث الديناميكي في صور PhoneArena عبر محرك البحث
        $query = "site:phonearena.com/images/phones \"{$brand}\" \"{$model}\"";
        $searchUrl = "https://html.duckduckgo.com/html/?q=" . urlencode($query);

        $html = $this->fetchHtml($searchUrl);
        if ($html && preg_match('/m-cdn\.phonearena\.com\/images\/phones\/([0-9]+)-(?:350|940|large)\/([^"\'\s&]+)/i', $html, $m)) {
            $highRes = "https://m-cdn.phonearena.com/images/phones/{$m[1]}-large/{$m[2]}";
            if ($this->pingUrl($highRes)) {
                return $highRes;
            }
            $midRes = "https://m-cdn.phonearena.com/images/phones/{$m[1]}-940/{$m[2]}";
            if ($this->pingUrl($midRes)) {
                return $midRes;
            }
        }

        return null;
    }

    /**
     * البحث في كتالوج متجر أبل الرسمي
     */
    private function searchAppleCatalog(string $model, ?string $color = null): ?string
    {
        if (preg_match('/iphone\s*(1[3-6])\s*(pro\s*max|pro|plus|mini)?/i', $model, $m)) {
            $gen = $m[1];
            $tier = strtolower(trim($m[2] ?? ''));
            $isPro = str_contains($tier, 'pro');
            $isMax = str_contains($tier, 'max');

            $slug = "iphone-{$gen}-" . ($isPro ? 'pro' : '') . ($isMax ? '-finish-select-202409-6-9inch-naturaltitanium' : '-finish-select-202409-6-1inch');
            $url = "https://store.storeimages.cdn-apple.com/4982/as-images.apple.com/is/{$slug}?wid=1000&hei=1000&fmt=png-alpha";

            if ($this->pingUrl($url)) {
                return $url;
            }
        }

        return null;
    }

    /**
     * البحث في Wikimedia Commons للمنتجات والسيارات والساعات الفاخرة
     */
    private function searchWikimedia(string $brand, string $model): ?string
    {
        $queries = [
            "{$brand} {$model}",
            $model,
        ];

        foreach ($queries as $q) {
            $url = "https://en.wikipedia.org/w/api.php?action=query&titles=" . urlencode($q) . "&prop=pageimages&format=json&pithumbsize=1280";
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERAGENT, 'ThamnValuation/1.0 (contact@thmmn.net)');
            curl_setopt($ch, CURLOPT_TIMEOUT, 4);
            $res = curl_exec($ch);
            curl_close($ch);

            if ($res) {
                $json = json_decode($res, true);
                $pages = $json['query']['pages'] ?? [];
                foreach ($pages as $p) {
                    if (!empty($p['thumbnail']['source'])) {
                        $src = $p['thumbnail']['source'];
                        if (!preg_match('/(logo|flag|icon|disambig)/i', $src)) {
                            return $src;
                        }
                    }
                }
            }

            // محاولة ثانية عبر OpenSearch في ويكيبيديا عند عدم تطابق العنوان حرفياً
            $openSearchUrl = "https://en.wikipedia.org/w/api.php?action=opensearch&search=" . urlencode($q) . "&limit=2&namespace=0&format=json";
            $ch2 = curl_init($openSearchUrl);
            curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch2, CURLOPT_USERAGENT, 'ThamnValuation/1.0 (contact@thmmn.net)');
            curl_setopt($ch2, CURLOPT_TIMEOUT, 4);
            $osRes = curl_exec($ch2);
            curl_close($ch2);

            if ($osRes) {
                $osJson = json_decode($osRes, true);
                $matchedTitle = $osJson[1][0] ?? null;
                if ($matchedTitle && strcasecmp($matchedTitle, $q) !== 0) {
                    $tUrl = "https://en.wikipedia.org/w/api.php?action=query&titles=" . urlencode($matchedTitle) . "&prop=pageimages&format=json&pithumbsize=1280";
                    $ch3 = curl_init($tUrl);
                    curl_setopt($ch3, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch3, CURLOPT_USERAGENT, 'ThamnValuation/1.0 (contact@thmmn.net)');
                    curl_setopt($ch3, CURLOPT_TIMEOUT, 4);
                    $tRes = curl_exec($ch3);
                    curl_close($ch3);
                    if ($tRes) {
                        $tJson = json_decode($tRes, true);
                        foreach ($tJson['query']['pages'] ?? [] as $p) {
                            if (!empty($p['thumbnail']['source']) && !preg_match('/(logo|flag|icon|disambig)/i', $p['thumbnail']['source'])) {
                                return $p['thumbnail']['source'];
                            }
                        }
                    }
                }
            }
        }

        return null;
    }

    private function normalizeBrand(string $brand): string
    {
        $b = trim($brand);
        $lower = mb_strtolower($b);
        $map = [
            'أبل' => 'Apple', 'ابل' => 'Apple', 'آبل' => 'Apple',
            'سامسونج' => 'Samsung', 'سامسونغ' => 'Samsung',
            'هواوي' => 'Huawei', 'شاومي' => 'Xiaomi', 'سوني' => 'Sony',
            'أوبو' => 'Oppo', 'اوبو' => 'Oppo', 'هونر' => 'Honor',
            'رولكس' => 'Rolex', 'كارتييه' => 'Cartier', 'أوميغا' => 'Omega', 'اوميغا' => 'Omega',
            'تويوتا' => 'Toyota', 'مرسيدس' => 'Mercedes-Benz', 'لكزس' => 'Lexus',
            'هوندا' => 'Honda', 'نيسان' => 'Nissan', 'فورد' => 'Ford',
            'هيونداي' => 'Hyundai', 'كيا' => 'Kia', 'مازدا' => 'Mazda', 'جيلي' => 'Geely', 'جيلى' => 'Geely',
        ];

        foreach ($map as $ar => $en) {
            if (str_contains($lower, $ar)) {
                return $en;
            }
        }

        return $b;
    }

    private function normalizeModel(string $model, string $brand = ''): string
    {
        $m = trim($model);
        $replacements = [
            'آيفون' => 'iPhone', 'ايفون' => 'iPhone', 'أيفون' => 'iPhone',
            'جالكسي' => 'Galaxy', 'جالاكسي' => 'Galaxy',
            'برو ماكس' => 'Pro Max', 'بروماكس' => 'Pro Max',
            'برو' => 'Pro', 'ألترا' => 'Ultra', 'الترا' => 'Ultra',
            'بلاس' => 'Plus', 'بلس' => 'Plus', 'ميني' => 'Mini',
            'ماك بوك' => 'MacBook', 'آيباد' => 'iPad', 'ايباد' => 'iPad',
            'بلايستيشن' => 'PlayStation', 'لاندكروزر' => 'Land Cruiser',
        ];
        $m = str_ireplace(array_keys($replacements), array_values($replacements), $m);
        $m = preg_replace('/\s+/', ' ', trim($m));

        // إذا كانت الماركة Apple والموديل رقم فقط مثل "17 Pro Max" نضيف iPhone
        if (strcasecmp($brand, 'Apple') === 0 && preg_match('/^1[0-9]\b/', $m)) {
            $m = 'iPhone ' . $m;
        }

        return $m;
    }

    /**
     * البحث عن صور متعددة من PhoneArena
     */
    private function searchPhoneArenaMultiple(string $brand, string $model, int $limit = 4): array
    {
        $found = [];
        $first = $this->searchPhoneArena($brand, $model);
        if ($first) {
            $found[] = $first;
        }

        // جلب صور إضافية من صفحة/بحث PhoneArena لنفس الموديل
        if (count($found) < $limit) {
            $query = "site:phonearena.com/images/phones \"{$brand}\" \"{$model}\"";
            $html = $this->fetchHtml("https://html.duckduckgo.com/html/?q=" . urlencode($query));
            if ($html && preg_match_all('/m-cdn\.phonearena\.com\/images\/phones\/([0-9]+)-(?:350|940|large)\/([^"\'\s&]+)/i', $html, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $candidate = "https://m-cdn.phonearena.com/images/phones/{$m[1]}-large/{$m[2]}";
                    if (!in_array($candidate, $found, true) && $this->pingUrl($candidate)) {
                        $found[] = $candidate;
                        if (count($found) >= $limit) {
                            break;
                        }
                    }
                }
            }
        }

        return $found;
    }

    /**
     * البحث عن عدة ألوان وزوايا رسمية من Apple Store CDN
     */
    private function searchAppleCatalogMultiple(string $model, int $limit = 4): array
    {
        if ($limit <= 0) {
            return [];
        }

        $found = [];

        // iPhone 17 Pro / 17 Pro Max (released Sept 2025)
        if (preg_match('/iphone\s*17\s*pro(?:\s*max)?/i', $model)) {
            $isMax = stripos($model, 'max') !== false;
            $sizeSlug = $isMax ? '6-9inch' : '6-3inch';
            $candidates = [
                "https://store.storeimages.cdn-apple.com/4982/as-images.apple.com/is/iphone-17-pro-finish-select-202509-{$sizeSlug}-cosmicorange?wid=1000&hei=1000&fmt=png-alpha",
                "https://store.storeimages.cdn-apple.com/4982/as-images.apple.com/is/iphone-17-pro-finish-select-202509-{$sizeSlug}-deepblue?wid=1000&hei=1000&fmt=png-alpha",
                "https://store.storeimages.cdn-apple.com/4982/as-images.apple.com/is/iphone-17-pro-finish-select-202509-{$sizeSlug}-silver?wid=1000&hei=1000&fmt=png-alpha",
                "https://store.storeimages.cdn-apple.com/4982/as-images.apple.com/is/iphone-17-pro-model-unselect-gallery-1-202509?wid=1000&hei=1000&fmt=png-alpha",
                "https://store.storeimages.cdn-apple.com/4982/as-images.apple.com/is/iphone-17-pro-model-unselect-gallery-2-202509?wid=1000&hei=1000&fmt=png-alpha",
            ];
            foreach ($candidates as $u) {
                if ($this->pingUrl($u)) {
                    $found[] = $u;
                    if (count($found) >= $limit) {
                        return $found;
                    }
                }
            }
        }

        // iPhone 16 Pro / 16 Pro Max
        if (preg_match('/iphone\s*16\s*pro(?:\s*max)?/i', $model)) {
            $isMax = stripos($model, 'max') !== false;
            $sizeSlug = $isMax ? '6-9inch' : '6-3inch';
            $candidates = [
                "https://store.storeimages.cdn-apple.com/4982/as-images.apple.com/is/iphone-16-pro-finish-select-202409-{$sizeSlug}-deserttitanium?wid=1000&hei=1000&fmt=png-alpha",
                "https://store.storeimages.cdn-apple.com/4982/as-images.apple.com/is/iphone-16-pro-finish-select-202409-{$sizeSlug}-naturaltitanium?wid=1000&hei=1000&fmt=png-alpha",
                "https://store.storeimages.cdn-apple.com/4982/as-images.apple.com/is/iphone-16-pro-finish-select-202409-{$sizeSlug}-blacktitanium?wid=1000&hei=1000&fmt=png-alpha",
                "https://store.storeimages.cdn-apple.com/4982/as-images.apple.com/is/iphone-16-pro-finish-select-202409-{$sizeSlug}-whitetitanium?wid=1000&hei=1000&fmt=png-alpha",
            ];
            foreach ($candidates as $u) {
                if ($this->pingUrl($u)) {
                    $found[] = $u;
                    if (count($found) >= $limit) {
                        return $found;
                    }
                }
            }
        }

        $single = $this->searchAppleCatalog($model);
        if ($single && !in_array($single, $found, true)) {
            $found[] = $single;
        }

        return array_slice($found, 0, $limit);
    }

    /**
     * البحث عن عدة صور عالية الدقة من Wikimedia Commons لنفس المنتج
     */
    private function searchWikimediaMultiple(string $brand, string $model, int $limit = 4): array
    {
        if ($limit <= 0) {
            return [];
        }

        $found = [];
        $primary = $this->searchWikimedia($brand, $model);
        if ($primary) {
            $found[] = $primary;
        }

        if (count($found) < $limit) {
            $q = trim("{$brand} {$model}");
            $url = "https://commons.wikimedia.org/w/api.php?action=query&generator=search&gsrsearch="
                . urlencode("filetype:bitmap {$q}")
                . "&gsrnamespace=6&gsrlimit=8&prop=imageinfo&iiprop=url&iiurlwidth=1200&format=json";
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_USERAGENT, 'ThamnValuation/1.0 (contact@thmmn.net)');
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            $res = curl_exec($ch);
            curl_close($ch);

            if ($res) {
                $json = json_decode($res, true);
                foreach ($json['query']['pages'] ?? [] as $p) {
                    $imgUrl = $p['imageinfo'][0]['thumburl'] ?? ($p['imageinfo'][0]['url'] ?? null);
                    if ($imgUrl && !preg_match('/(logo|flag|icon|disambig|map|chart|box_art)/i', $imgUrl)) {
                        if (!in_array($imgUrl, $found, true)) {
                            $found[] = $imgUrl;
                            if (count($found) >= $limit) {
                                break;
                            }
                        }
                    }
                }
            }
        }

        return array_slice($found, 0, $limit);
    }

    /**
     * استخراج معلومات السلعة من الطلب
     */
    public function extractProductInfo(Order $order): array
    {
        $order->loadMissing(['details.question', 'details.option', 'category']);

        $categoryAr = $order->category->name_ar ?? '';
        $categoryEn = $order->category->name_en ?? '';

        $brand   = '';
        $line    = '';
        $edition = '';
        $color   = '';

        foreach ($order->details as $d) {
            $qAr = mb_strtolower(trim($d->question?->question_ar ?? ''));
            $qEn = mb_strtolower(trim($d->question?->question_en ?? ''));
            $valAr = trim($d->option?->option_ar ?: ($d->value ?: ''));
            $valEn = trim($d->option?->option_en ?: '');

            // تجاهل الترجمات الإنجليزية الخاطئة المنسوخة من أقسام أخرى مثل "s uv" أو "ديزل"
            $cleanValEn = ($valEn && !in_array(mb_strtolower($valEn), ['s uv', 'suv', 'ديزل', 'no', 'yes'], true)) ? $valEn : '';
            $val = $valAr ?: $cleanValEn;

            if (empty($val) || $d->question?->type === 'rateTypeSelection') {
                continue;
            }

            if (empty($brand) && !in_array(mb_strtolower($val), ['نعم', 'لا', 'yes', 'no'], true) && (
                str_contains($qAr, 'الشركة') || str_contains($qAr, 'المصنعة') || str_contains($qAr, 'ماركة') ||
                str_contains($qEn, 'brand') || str_contains($qEn, 'make') || (str_contains($qEn, 'manufacturer') && !str_contains($qEn, 'serial') && !str_contains($qEn, 'identification'))
            )) {
                $brand = $val;
            }

            if (empty($line) && (
                str_contains($qAr, 'وش نوعه بالضبط') || str_contains($qAr, 'نوعه بالضبط') ||
                (str_contains($qAr, 'نوعه') && !str_contains($qAr, 'نوع المنتج'))
            )) {
                $line = $val;
            }

            if (empty($edition) && (
                str_contains($qAr, 'موديل الإصدار') || str_contains($qAr, 'موديل') || str_contains($qAr, 'طراز') ||
                str_contains($qEn, 'edition') || (str_contains($qEn, 'model') && !str_contains($qAr, 'وش نوعه'))
            )) {
                $edition = $val;
            }

            if (empty($color) && (
                str_contains($qAr, 'لون') || str_contains($qEn, 'color')
            )) {
                $color = $val;
            }
        }

        // دمج خط الجهاز + موديل الإصدار بذكاء (مثلاً: iPhone + 17 برو => iPhone 17 Pro)
        $model = '';
        if (!empty($line) && !empty($edition)) {
            $model = str_contains(mb_strtolower($edition), mb_strtolower($line)) ? $edition : trim("{$line} {$edition}");
        } elseif (!empty($edition)) {
            $model = $edition;
        } elseif (!empty($line)) {
            $model = $line;
        }

        // فحص نصوص الاعتراض إن وجدت
        if (!empty($order->objection_reason)) {
            if (preg_match('/(?:iphone|ايفون|آيفون)\s*([0-9]{1,2})(?:\s*(pro\s*max|pro|plus|mini|برو\s*ماكس|برو|بلاس|بلس|ميني))?/iu', $order->objection_reason, $m)) {
                $num = $m[1];
                $tier = trim($m[2] ?? '');
                $tierEn = match (mb_strtolower($tier)) {
                    'برو ماكس', 'pro max' => 'Pro Max',
                    'برو', 'pro' => 'Pro',
                    'بلاس', 'بلس', 'plus' => 'Plus',
                    'ميني', 'mini' => 'Mini',
                    default => ''
                };
                $model = "iPhone {$num}" . ($tierEn ? " {$tierEn}" : '');
                $brand = 'Apple';
            }
        }

        // فحص عام لموديل الآيفون داخل كافة المدخلات
        if (empty($model)) {
            foreach ($order->details as $d) {
                $txt = ($d->option?->option_ar ?: '') . ' ' . ($d->option?->option_en ?: '') . ' ' . ($d->value ?: '');
                if (preg_match('/(?:iphone|ايفون|آيفون)\s*([0-9]{1,2})(?:\s*(pro\s*max|pro|plus|mini|برو\s*ماكس|برو|بلاس|بلس|ميني))?/iu', $txt, $m)) {
                    $num = $m[1];
                    $tier = trim($m[2] ?? '');
                    $tierEn = match (mb_strtolower($tier)) {
                        'برو ماكس', 'pro max' => 'Pro Max',
                        'برو', 'pro' => 'Pro',
                        'بلاس', 'بلس', 'plus' => 'Plus',
                        'ميني', 'mini' => 'Mini',
                        default => ''
                    };
                    $model = "iPhone {$num}" . ($tierEn ? " {$tierEn}" : '');
                    $brand = 'Apple';
                    break;
                }
            }
        }

        return [
            'brand'    => $brand ?: 'Apple',
            'model'    => $model,
            'color'    => $color,
            'category' => $categoryEn ?: $categoryAr,
        ];
    }

    /**
     * تحميل الصورة وتحويلها إلى PNG نقي متوافق مع كافة المنصات
     */
    private function downloadAndNormalizeImage(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 12);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36');
        $raw = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code !== 200 || strlen($raw) < 1000) {
            return null;
        }

        // تحويل أي صيغة (WebP, JPEG, PNG شفاف) إلى PNG قياسي بخلفية بيضاء نقية بدون حواف سوداء
        $im = @imagecreatefromstring($raw);
        if ($im) {
            $w = imagesx($im);
            $h = imagesy($im);
            $canvas = imagecreatetruecolor($w, $h);
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);
            imagealphablending($canvas, true);
            imagecopy($canvas, $im, 0, 0, 0, 0, $w, $h);
            imagedestroy($im);

            ob_start();
            imagepng($canvas, null, 7);
            $pngData = ob_get_clean();
            imagedestroy($canvas);
            return $pngData ?: $raw;
        }

        return $raw;
    }

    private function pingUrl(string $url): bool
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_NOBODY, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code === 200;
    }

    private function fetchHtml(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
        $html = curl_exec($ch);
        curl_close($ch);
        return $html ?: null;
    }
}
