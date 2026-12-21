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
        $color = $info['color'] ?? null;
        $year = $info['year'] ?? null;
        $size = $info['size'] ?? null;

        if (empty($model)) {
            return null;
        }

        Log::info("ProductImageSearchService searching up to {$maxImages} catalog images for order #{$order->id}: Brand={$brand}, Model={$model}, Color={$color}, Year={$year}, Size={$size}");

        $imageUrls = $this->findProductImageUrls($brand, $model, $color, $category, $maxImages, $year, $size);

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
     * البحث عن قائمة من 1-4 روابط صور رسمية مطابقة للون والمواصفات من مصادر الكتالوجات الموثوقة
     */
    public function findProductImageUrls(
        string $brand,
        string $model,
        ?string $color = null,
        ?string $category = null,
        int $limit = 4,
        ?string $year = null,
        ?string $size = null
    ): array {
        $cleanBrand = $this->normalizeBrand($brand);
        $cleanModel = $this->normalizeModel($model, $cleanBrand);
        $colorEn    = $this->normalizeColorEnglish($color);

        $isApple = stripos($cleanBrand, 'apple') !== false
            || stripos($cleanModel, 'iphone') !== false
            || stripos($cleanModel, 'ipad') !== false
            || stripos($cleanModel, 'macbook') !== false
            || stripos($cleanModel, 'airpods') !== false;

        $urls = [];

        // 1. لأجهزة أبل: نبدأ بكتالوج أبل الرسمي أولاً لأنه يوفر زوايا متعددة لنفس اللون المختار بدقة 100%
        if ($isApple) {
            $appleUrls = $this->searchAppleCatalogMultiple($cleanModel, $color, $size, $limit);
            foreach ($appleUrls as $u) {
                if (!in_array($u, $urls, true)) {
                    $urls[] = $u;
                }
            }
            // إذا وجدنا صوراً مطابقة تماماً للون المطلوب من أبل، نكتفي بها ولا نخلط معها ألواناً مختلفة من مصادر أخرى
            if (!empty($urls) && !empty($colorEn)) {
                return array_slice($urls, 0, $limit);
            }
            if (count($urls) >= $limit) {
                return array_slice($urls, 0, $limit);
            }
        }

        // 2. صور PhoneArena (زوايا متعددة مع تفضيل اللون المختار)
        foreach ($this->searchPhoneArenaMultiple($cleanBrand, $cleanModel, $limit - count($urls), $colorEn) as $u) {
            if (!in_array($u, $urls, true)) {
                $urls[] = $u;
            }
            if (count($urls) >= $limit) {
                return $urls;
            }
        }

        // 3. صور Wikimedia Commons (بحث صور متعددة مطابقة للون وسنة الصنع)
        foreach ($this->searchWikimediaMultiple($cleanBrand, $cleanModel, $limit - count($urls), $colorEn, $year) as $u) {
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
    private function searchPhoneArenaMultiple(string $brand, string $model, int $limit = 4, ?string $colorEn = null): array
    {
        if ($limit <= 0) {
            return [];
        }

        $found = [];

        // إذا كان اللون محدداً نبحث أولاً مع اللون في PhoneArena
        if (!empty($colorEn)) {
            $queryWithColor = "site:phonearena.com/images/phones \"{$brand}\" \"{$model}\" \"{$colorEn}\"";
            $html = $this->fetchHtml("https://html.duckduckgo.com/html/?q=" . urlencode($queryWithColor));
            if ($html && preg_match_all('/m-cdn\.phonearena\.com\/images\/phones\/([0-9]+)-(?:350|940|large)\/([^"\'\s&]+)/i', $html, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $candidate = "https://m-cdn.phonearena.com/images/phones/{$m[1]}-large/{$m[2]}";
                    if (!in_array($candidate, $found, true) && $this->pingUrl($candidate)) {
                        $found[] = $candidate;
                        if (count($found) >= $limit) {
                            return $found;
                        }
                    }
                }
            }
        }

        $first = $this->searchPhoneArena($brand, $model);
        if ($first && !in_array($first, $found, true)) {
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
     * البحث عن زوايا متعددة رسمية من Apple Store CDN مطابقة للون والمقاس المختار من إجابات العميل
     */
    private function searchAppleCatalogMultiple(string $model, ?string $color = null, ?string $size = null, int $limit = 4): array
    {
        if ($limit <= 0) {
            return [];
        }

        $found = [];
        $colorKey = $this->detectColorFamily($color);

        // تحديد مقاس الشاشة بدقة (من إجابة المقاس أو من وجود كلمة Max)
        $isMax = stripos($model, 'max') !== false || ($size && preg_match('/6\.9|6\.7/', $size));
        $isPro = stripos($model, 'pro') !== false;
        $isPlus = stripos($model, 'plus') !== false;

        $baseUrl = 'https://store.storeimages.cdn-apple.com/4982/as-images.apple.com/is/';
        $suffix  = '?wid=1200&fmt=png-alpha';

        // دالة مساعدة لجلب جميع زوايا لون معين (الرئيسية + AV1 + AV2 + AV3 + AV4)
        $collectAnglesForSlug = function (string $slug) use ($baseUrl, $suffix, $limit, &$found): void {
            $variants = ['', '_AV1', '_AV2', '_AV3', '_AV4'];
            foreach ($variants as $v) {
                if (count($found) >= $limit) {
                    return;
                }
                $url = "{$baseUrl}{$slug}{$v}{$suffix}";
                if (!in_array($url, $found, true) && $this->pingUrl($url)) {
                    $found[] = $url;
                }
            }
        };

        // 1. iPhone 17 Pro / 17 Pro Max (released Sept 2025)
        if (preg_match('/iphone\s*17\s*pro(?:\s*max)?/i', $model)) {
            $sizeSlug = $isMax ? '6-9inch' : '6-3inch';
            $colorMap = [
                'blue'   => 'deepblue',
                'orange' => 'cosmicorange',
                'silver' => 'silver',
                'white'  => 'silver',
                'gray'   => 'silver',
                'black'  => 'deepblue',
            ];

            if ($colorKey && isset($colorMap[$colorKey])) {
                // اللون المختار فقط بكل زواياه الرسمية!
                $collectAnglesForSlug("iphone-17-pro-finish-select-202509-{$sizeSlug}-{$colorMap[$colorKey]}");
                if (!empty($found)) {
                    return array_slice($found, 0, $limit);
                }
            }

            // إذا لم يحدد العميل لوناً: نعرض الألوان الرسمية
            foreach (['deepblue', 'cosmicorange', 'silver'] as $cSlug) {
                $url = "{$baseUrl}iphone-17-pro-finish-select-202509-{$sizeSlug}-{$cSlug}{$suffix}";
                if ($this->pingUrl($url)) {
                    $found[] = $url;
                    if (count($found) >= $limit) {
                        return $found;
                    }
                }
            }
        }

        // 2. iPhone 16 Pro / 16 Pro Max (Sept 2024)
        if (preg_match('/iphone\s*16\s*pro(?:\s*max)?/i', $model)) {
            $sizeSlug = $isMax ? '6-9inch' : '6-3inch';
            $colorMap = [
                'gold'   => 'deserttitanium',
                'beige'  => 'deserttitanium',
                'orange' => 'deserttitanium',
                'gray'   => 'naturaltitanium',
                'natural'=> 'naturaltitanium',
                'black'  => 'blacktitanium',
                'white'  => 'whitetitanium',
                'silver' => 'whitetitanium',
            ];

            if ($colorKey && isset($colorMap[$colorKey])) {
                $collectAnglesForSlug("iphone-16-pro-finish-select-202409-{$sizeSlug}-{$colorMap[$colorKey]}");
                if (!empty($found)) {
                    return array_slice($found, 0, $limit);
                }
            }

            foreach (['deserttitanium', 'naturaltitanium', 'blacktitanium', 'whitetitanium'] as $cSlug) {
                $url = "{$baseUrl}iphone-16-pro-finish-select-202409-{$sizeSlug}-{$cSlug}{$suffix}";
                if ($this->pingUrl($url)) {
                    $found[] = $url;
                    if (count($found) >= $limit) {
                        return $found;
                    }
                }
            }
        }

        // 3. iPhone 16 / 16 Plus (Sept 2024)
        if (preg_match('/iphone\s*16(?:\s*plus)?$/i', $model) && !$isPro) {
            $sizeSlug = $isPlus ? '6-7inch' : '6-1inch';
            $colorMap = [
                'blue'   => 'ultramarine',
                'green'  => 'teal',
                'pink'   => 'pink',
                'white'  => 'white',
                'silver' => 'white',
                'black'  => 'black',
            ];
            if ($colorKey && isset($colorMap[$colorKey])) {
                $collectAnglesForSlug("iphone-16-finish-select-202409-{$sizeSlug}-{$colorMap[$colorKey]}");
                if (!empty($found)) {
                    return array_slice($found, 0, $limit);
                }
            }
        }

        // 4. iPhone 15 Pro / 15 Pro Max (Sept 2023)
        if (preg_match('/iphone\s*15\s*pro(?:\s*max)?/i', $model)) {
            $sizeSlug = $isMax ? '6-7inch' : '6-1inch';
            $colorMap = [
                'blue'    => 'bluetitanium',
                'gray'    => 'naturaltitanium',
                'natural' => 'naturaltitanium',
                'black'   => 'blacktitanium',
                'white'   => 'whitetitanium',
                'silver'  => 'whitetitanium',
            ];
            if ($colorKey && isset($colorMap[$colorKey])) {
                $collectAnglesForSlug("iphone-15-pro-finish-select-202309-{$sizeSlug}-{$colorMap[$colorKey]}");
                if (!empty($found)) {
                    return array_slice($found, 0, $limit);
                }
            }
        }

        $single = $this->searchAppleCatalog($model, $color);
        if ($single && !in_array($single, $found, true)) {
            $found[] = $single;
        }

        return array_slice($found, 0, $limit);
    }

    /**
     * البحث عن عدة صور عالية الدقة من Wikimedia Commons لنفس المنتج مع مطابقة اللون وسنة الصنع
     */
    private function searchWikimediaMultiple(
        string $brand,
        string $model,
        int $limit = 4,
        ?string $colorEn = null,
        ?string $year = null
    ): array {
        if ($limit <= 0) {
            return [];
        }

        $found = [];

        // بناء استعلامات مرتبة من الأكثر دقة (ماركة + موديل + سنة + لون) إلى الأعم
        $searchQueries = [];
        if ($colorEn && $year) {
            $searchQueries[] = trim("{$brand} {$model} {$year} {$colorEn}");
        }
        if ($colorEn) {
            $searchQueries[] = trim("{$brand} {$model} {$colorEn}");
        }
        if ($year) {
            $searchQueries[] = trim("{$brand} {$model} {$year}");
        }
        $searchQueries[] = trim("{$brand} {$model}");

        foreach (array_unique($searchQueries) as $q) {
            if (count($found) >= $limit) {
                break;
            }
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

        if (empty($found)) {
            $primary = $this->searchWikimedia($brand, $model);
            if ($primary) {
                $found[] = $primary;
            }
        }

        return array_slice($found, 0, $limit);
    }

    /**
     * تحديد عائلة اللون بدقة من النص العربي أو الإنجليزي
     */
    private function detectColorFamily(?string $color): ?string
    {
        if (empty($color)) {
            return null;
        }
        $c = mb_strtolower(trim($color));

        if (str_contains($c, 'نيلي') || str_contains($c, 'كحلي') || str_contains($c, 'أزرق') || str_contains($c, 'ازرق') || str_contains($c, 'blue') || str_contains($c, 'ultramarine') || str_contains($c, 'navy')) {
            return 'blue';
        }
        if (str_contains($c, 'برتقالي') || str_contains($c, 'نحاسي') || str_contains($c, 'orange') || str_contains($c, 'cosmic')) {
            return 'orange';
        }
        if (str_contains($c, 'صحراوي') || str_contains($c, 'ذهبي') || str_contains($c, 'desert') || str_contains($c, 'gold')) {
            return 'gold';
        }
        if (str_contains($c, 'فضي') || str_contains($c, 'سلفر') || str_contains($c, 'silver')) {
            return 'silver';
        }
        if (str_contains($c, 'أبيض') || str_contains($c, 'ابيض') || str_contains($c, 'لؤلؤي') || str_contains($c, 'white') || str_contains($c, 'starlight')) {
            return 'white';
        }
        if (str_contains($c, 'طبيعي') || str_contains($c, 'natural')) {
            return 'natural';
        }
        if (str_contains($c, 'رمادي') || str_contains($c, 'رصاصي') || str_contains($c, 'gray') || str_contains($c, 'grey') || str_contains($c, 'graphite')) {
            return 'gray';
        }
        if (str_contains($c, 'أسود') || str_contains($c, 'اسود') || str_contains($c, 'داكن') || str_contains($c, 'فحمي') || str_contains($c, 'black') || str_contains($c, 'midnight')) {
            return 'black';
        }
        if (str_contains($c, 'أخضر') || str_contains($c, 'اخضر') || str_contains($c, 'زيتي') || str_contains($c, 'green') || str_contains($c, 'teal')) {
            return 'green';
        }
        if (str_contains($c, 'وردي') || str_contains($c, 'زهري') || str_contains($c, 'بينك') || str_contains($c, 'pink')) {
            return 'pink';
        }
        if (str_contains($c, 'بنفسجي') || str_contains($c, 'موف') || str_contains($c, 'purple') || str_contains($c, 'lavender')) {
            return 'purple';
        }
        if (str_contains($c, 'أحمر') || str_contains($c, 'احمر') || str_contains($c, 'عنابي') || str_contains($c, 'red')) {
            return 'red';
        }
        if (str_contains($c, 'بيج') || str_contains($c, 'كريمي') || str_contains($c, 'beige')) {
            return 'beige';
        }
        if (str_contains($c, 'بني') || str_contains($c, 'برونزي') || str_contains($c, 'brown') || str_contains($c, 'bronze')) {
            return 'brown';
        }

        return null;
    }

    /**
     * تحويل اللون إلى اسم إنجليزي نظيف للبحث في الكتالوجات العالمية
     */
    private function normalizeColorEnglish(?string $color): ?string
    {
        if (empty($color)) {
            return null;
        }
        if (preg_match('/\b(deep\s*blue|cosmic\s*orange|desert\s*titanium|natural\s*titanium|black\s*titanium|white\s*titanium|blue\s*titanium|ultramarine|silver|gold|black|white|red|green|blue|gray|grey|purple|pink|orange|beige|brown)\b/i', $color, $m)) {
            return ucwords(strtolower(preg_replace('/\s+/', ' ', trim($m[1]))));
        }

        $family = $this->detectColorFamily($color);
        return match ($family) {
            'blue'    => 'Deep Blue',
            'orange'  => 'Cosmic Orange',
            'gold'    => 'Gold',
            'silver'  => 'Silver',
            'white'   => 'White',
            'natural' => 'Natural Titanium',
            'gray'    => 'Gray',
            'black'   => 'Black',
            'green'   => 'Green',
            'pink'    => 'Pink',
            'purple'  => 'Purple',
            'red'     => 'Red',
            'beige'   => 'Beige',
            'brown'   => 'Brown',
            default   => null,
        };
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
        $year    = '';
        $size    = '';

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
                str_contains($qAr, 'لون') || str_contains($qAr, 'اللون') || str_contains($qEn, 'color') || str_contains($qEn, 'finish')
            )) {
                $color = trim($valAr . ($cleanValEn && !str_contains($valAr, $cleanValEn) ? ' ' . $cleanValEn : ''));
            }

            if (empty($year) && (
                str_contains($qAr, 'سنة الصنع') || str_contains($qAr, 'سنة') || str_contains($qEn, 'year')
            ) && preg_match('/\b(19|20)\d{2}\b/', $val, $ym)) {
                $year = $ym[0];
            }

            if (empty($size) && (
                str_contains($qAr, 'مقاس') || str_contains($qAr, 'حجم') || str_contains($qEn, 'size')
            )) {
                $size = $val;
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
            'year'     => $year,
            'size'     => $size,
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
