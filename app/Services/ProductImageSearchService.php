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
        $itemType = $info['item_type'] ?? null;
        $extraTerms = $info['extra_terms'] ?? null;
        $aiQueries = $info['search_queries'] ?? [];

        if (empty($brand) && empty($model) && empty($itemType) && empty($aiQueries)) {
            return null;
        }

        Log::info("ProductImageSearchService (AI-driven) searching up to {$maxImages} images for order #{$order->id}: Brand={$brand}, Model={$model}, Type={$itemType}, Color={$color}, Year={$year}, Size={$size}, Queries=" . json_encode($aiQueries, JSON_UNESCAPED_UNICODE));

        $imageUrls = $this->findProductImageUrls($brand, $model, $color, $category, max($maxImages * 2, 6), $year, $size, $itemType, $extraTerms, $aiQueries);

        if (empty($imageUrls)) {
            Log::info("No catalog images found for order #{$order->id} ({$brand} {$model})");
            return null;
        }

        $firstRecord = null;
        $savedCount = 0;
        $savedHashes = [];
        foreach ($imageUrls as $idx => $imageUrl) {
            if ($savedCount >= $maxImages) {
                break;
            }
            Log::info("Downloading catalog image #" . ($savedCount + 1) . " for order #{$order->id}: {$imageUrl}");
            $imageBytes = $this->downloadAndNormalizeImage($imageUrl);
            if (!$imageBytes) {
                Log::warning("Failed to download or convert image from {$imageUrl}");
                continue;
            }

            // منع حفظ نفس الصورة مرتين أو صور متطابقة بصرياً (حتى لو اختلفت روابطها أو مقاساتها)
            $imgHash = $this->computePerceptualHash($imageBytes);
            if ($imgHash !== null) {
                $isVisualDuplicate = false;
                foreach ($savedHashes as $prevHash) {
                    if ($this->hammingDistance($imgHash, $prevHash) <= 8) {
                        $isVisualDuplicate = true;
                        break;
                    }
                }
                if ($isVisualDuplicate) {
                    Log::info("Skipping visually duplicate image for order #{$order->id}: {$imageUrl}");
                    continue;
                }
                $savedHashes[] = $imgHash;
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

            $savedCount++;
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
     * البحث عن قائمة من 1-4 روابط صور مطابقة تماماً لفهم الذكاء الاصطناعي لإجابات الطلب
     */
    public function findProductImageUrls(
        string $brand,
        string $model,
        ?string $color = null,
        ?string $category = null,
        int $limit = 4,
        ?string $year = null,
        ?string $size = null,
        ?string $itemType = null,
        ?string $extraTerms = null,
        array $aiQueries = []
    ): array {
        $cleanBrand = $this->normalizeBrand($brand);
        $cleanModel = $this->normalizeModel($model, $cleanBrand);
        $colorEn    = $this->normalizeColorEnglish($color) ?: trim((string) $color);
        $typeEn     = $this->normalizeItemType($itemType, $category) ?: trim((string) $itemType);

        $isApple = stripos($cleanBrand, 'apple') !== false
            || stripos($cleanModel, 'iphone') !== false
            || stripos($cleanModel, 'ipad') !== false
            || stripos($cleanModel, 'macbook') !== false
            || stripos($cleanModel, 'airpods') !== false;

        $isPhone = $isApple
            || stripos($typeEn, 'phone') !== false
            || stripos((string) $category, 'mobile') !== false
            || stripos((string) $category, 'phone') !== false
            || str_contains(mb_strtolower((string) $category), 'جوال')
            || stripos($cleanModel, 'galaxy') !== false
            || stripos($cleanModel, 'pixel') !== false;

        $urls = [];

        // 1. لأجهزة أبل فقط (عندما يفهم الـ AI أن السلعة فعلاً من أبل): كتالوج أبل الرسمي بزوايا متعددة لنفس اللون والمقاس
        if ($isApple) {
            $appleUrls = $this->searchAppleCatalogMultiple($cleanModel, $color, $size, $limit);
            foreach ($appleUrls as $u) {
                if (!in_array($u, $urls, true)) {
                    $urls[] = $u;
                }
            }
            if (!empty($urls) && !empty($colorEn)) {
                return array_slice($urls, 0, $limit);
            }
            if (count($urls) >= $limit) {
                return array_slice($urls, 0, $limit);
            }
        }

        // 2. البحث الذكي المعتمد على استعلامات Claude مع تجميع الصور من نفس المنتج/الإعلان وضمان تطابق اللون والموديل 100%
        if (!empty($aiQueries)) {
            $mustKeywords = array_values(array_filter([
                $cleanBrand,
                $cleanModel !== '' ? explode(' ', $cleanModel)[0] : '',
            ], fn($k) => mb_strlen($k) >= 3));

            $scoreTerms = array_values(array_unique(array_filter(array_merge(
                [$cleanBrand, $cleanModel, $colorEn, $year, $typeEn],
                preg_split('/[\s,\/\-]+/', trim("{$cleanModel} {$colorEn} {$typeEn}")) ?: []
            ), fn($k) => mb_strlen(trim((string) $k)) >= 3)));

            $colorFamily = $this->detectColorFamily($color ?: $colorEn);
            $wantedYear  = (preg_match('/\b(19[89]\d|20[0-3]\d)\b/', (string) $year, $ym)) ? (int) $ym[1] : null;

            foreach ($this->searchWebByAiQueries($aiQueries, $limit - count($urls), $mustKeywords, $scoreTerms, $colorFamily, $wantedYear) as $u) {
                if (!in_array($u, $urls, true)) {
                    $urls[] = $u;
                }
                if (count($urls) >= $limit) {
                    return $urls;
                }
            }
            // إذا وجدنا صوراً موحدة الموديل من نفس الإعلان/المنتج، نكتفي بها ولا نخلط معها موديلات مختلفة من مصادر أخرى
            if (!empty($urls)) {
                return array_slice($urls, 0, $limit);
            }
        }

        // 3. للهواتف الذكية فقط كخيار إضافي: صور PhoneArena
        if ($isPhone && count($urls) < $limit) {
            foreach ($this->searchPhoneArenaMultiple($cleanBrand, $cleanModel, $limit - count($urls), $colorEn) as $u) {
                if (!in_array($u, $urls, true)) {
                    $urls[] = $u;
                }
                if (count($urls) >= $limit) {
                    return $urls;
                }
            }
        }

        // 4. بحث الويب العام إن بقيت خانات فارغة
        if (count($urls) < $limit) {
            foreach ($this->searchWebProductImagesMultiple($cleanBrand, $cleanModel, $typeEn, $colorEn, $year, $extraTerms, $limit - count($urls)) as $u) {
                if (!in_array($u, $urls, true)) {
                    $urls[] = $u;
                }
                if (count($urls) >= $limit) {
                    return $urls;
                }
            }
        }

        // 5. صور Wikimedia Commons كخيار احتياطي أخير
        if (count($urls) < $limit) {
            foreach ($this->searchWikimediaMultiple($cleanBrand, trim("{$cleanModel} {$typeEn}"), $limit - count($urls), $colorEn, $year) as $u) {
                if (!in_array($u, $urls, true)) {
                    $urls[] = $u;
                }
                if (count($urls) >= $limit) {
                    return $urls;
                }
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
        if ($b === '') {
            return '';
        }
        $lower = mb_strtolower($b);
        $map = [
            // هواتف وإلكترونيات
            'أبل' => 'Apple', 'ابل' => 'Apple', 'آبل' => 'Apple',
            'سامسونج' => 'Samsung', 'سامسونغ' => 'Samsung',
            'هواوي' => 'Huawei', 'شاومي' => 'Xiaomi', 'سوني' => 'Sony',
            'أوبو' => 'Oppo', 'اوبو' => 'Oppo', 'هونر' => 'Honor',
            'ديل' => 'Dell', 'اتش بي' => 'HP', 'إتش بي' => 'HP', 'لينوفو' => 'Lenovo', 'أسوس' => 'Asus', 'اسوس' => 'Asus',
            'كانون' => 'Canon', 'نيكون' => 'Nikon', 'بلايستيشن' => 'PlayStation', 'نينتندو' => 'Nintendo',
            // ساعات وكماليات فاخرة
            'رادو' => 'Rado', 'رولكس' => 'Rolex', 'كارتييه' => 'Cartier', 'أوميغا' => 'Omega', 'اوميغا' => 'Omega',
            'سيكو' => 'Seiko', 'تيسو' => 'Tissot', 'كاسيو' => 'Casio', 'لونجين' => 'Longines',
            'بريتلينغ' => 'Breitling', 'هوبلو' => 'Hublot', 'باتيك فيليب' => 'Patek Philippe',
            'تاغ هوير' => 'TAG Heuer', 'سيتيزن' => 'Citizen', 'أوديمار بيغيه' => 'Audemars Piguet',
            'مون بلان' => 'Montblanc', 'لويس فيتون' => 'Louis Vuitton', 'غوتشي' => 'Gucci', 'جوتشي' => 'Gucci',
            'شانيل' => 'Chanel', 'ديور' => 'Dior', 'هيرميس' => 'Hermes', 'برادا' => 'Prada', 'بربري' => 'Burberry',
            // سيارات
            'تويوتا' => 'Toyota', 'مرسيدس' => 'Mercedes-Benz', 'لكزس' => 'Lexus', 'بي ام دبليو' => 'BMW', 'بي إم دبليو' => 'BMW',
            'هوندا' => 'Honda', 'نيسان' => 'Nissan', 'فورد' => 'Ford', 'شيفروليه' => 'Chevrolet', 'جمس' => 'GMC',
            'هيونداي' => 'Hyundai', 'هونداي' => 'Hyundai', 'كيا' => 'Kia', 'مازدا' => 'Mazda', 'جيلي' => 'Geely', 'جيلى' => 'Geely',
            'شانجان' => 'Changan', 'هافال' => 'Haval', 'بورش' => 'Porsche', 'أودي' => 'Audi', 'لاند روفر' => 'Land Rover',
        ];

        foreach ($map as $ar => $en) {
            if (str_contains($lower, $ar)) {
                return $en;
            }
        }

        return $b;
    }

    private function normalizeItemType(?string $itemType, ?string $category): string
    {
        $combined = mb_strtolower(trim(($itemType ?? '') . ' ' . ($category ?? '')));
        if (str_contains($combined, 'ساع') || str_contains($combined, 'watch')) return 'watch';
        if (str_contains($combined, 'سيار') || str_contains($combined, 'car')) return 'car';
        if (str_contains($combined, 'جوال') || str_contains($combined, 'هاتف') || str_contains($combined, 'phone') || str_contains($combined, 'mobile')) return 'smartphone';
        if (str_contains($combined, 'شنط') || str_contains($combined, 'حقيب') || str_contains($combined, 'bag')) return 'handbag';
        if (str_contains($combined, 'نظار') || str_contains($combined, 'glasses') || str_contains($combined, 'sunglass')) return 'sunglasses';
        if (str_contains($combined, 'عطر') || str_contains($combined, 'perfume')) return 'perfume';
        if (str_contains($combined, 'لابتوب') || str_contains($combined, 'حاسب') || str_contains($combined, 'laptop')) return 'laptop';
        if (str_contains($combined, 'كاميرا') || str_contains($combined, 'camera')) return 'camera';
        if (str_contains($combined, 'خاتم') || str_contains($combined, 'ذهب') || str_contains($combined, 'مجوهرات') || str_contains($combined, 'jewelry')) return 'jewelry';
        if (str_contains($combined, 'قلم') || str_contains($combined, 'pen')) return 'luxury pen';
        return '';
    }

    /**
     * تنفيذ استعلامات Claude عبر Bing Async مع تجميع النتائج حسب صفحة المنتج الواحدة (purl)
     * بحيث تخرج جميع الصور لنفس الموديل والشكل واللون 100% (لا يخلط أبداً بين ألوان متعارضة أو موديلين مختلفين)
     */
    private function searchWebByAiQueries(array $aiQueries, int $limit = 4, array $mustKeywords = [], array $scoreTerms = [], ?string $colorFamily = null, ?int $wantedYear = null): array
    {
        if ($limit <= 0 || empty($aiQueries)) {
            return [];
        }

        // نجمع المرشحين من كل استعلام (أمامي، خلفي، جانبي، تفصيلي) مع حفظ رقم الاستعلام لتنويع الزوايا
        $collectCards = function (?string $useColorFamily, ?int $useWantedYear) use ($aiQueries, $mustKeywords, $scoreTerms): array {
            $cards = [];
            $seen  = [];
            foreach (array_slice($aiQueries, 0, 4) as $qIdx => $q) {
                $q = trim((string) $q);
                if (mb_strlen($q) < 3) {
                    continue;
                }
                foreach ($this->fetchVerifiedBingAsyncCards($q, $mustKeywords, $scoreTerms, 15, $useColorFamily, $useWantedYear) as $card) {
                    if (isset($seen[$card['url']])) {
                        continue;
                    }
                    $seen[$card['url']] = true;
                    $card['query_idx'] = $qIdx;
                    $cards[] = $card;
                }
            }
            return $cards;
        };

        // المحاولة 1: تطابق صارم للون + السنة + الموديل
        $allCards = $collectCards($colorFamily, $wantedYear);

        // المحاولة 2: لو الموديل نفسه لا يتوفر باللون المختار رسمياً (مثل آيفون 14 برو ماكس بلون كحلي -> Deep Purple)، نرخي فلتر اللون فقط مع الحفاظ على الموديل والسنة ومنع المقارنات
        if (empty($allCards) && $colorFamily !== null) {
            $allCards = $collectCards(null, $wantedYear);
        }

        // المحاولة 3: لو ما زالت فارغة بسبب اختلاف سنة الشراء عن سنة الإطلاق، نرخي فلتر السنة فقط مع إبقاء اسم الموديل الصارم
        if (empty($allCards) && $wantedYear !== null) {
            $allCards = $collectCards(null, null);
        }

        if (empty($allCards)) {
            return [];
        }

        // 1. تجميع الصور حسب نفس صفحة المنتج (purl) أو نفس مسار العرض — ضمان 100% أنها نفس القطعة من عدة زوايا!
        $groups = [];
        foreach ($allCards as $card) {
            $groupKey = $card['group_key'];
            if (!isset($groups[$groupKey])) {
                $groups[$groupKey] = [
                    'cards'       => [],
                    'max_score'   => 0,
                    'sum_score'   => 0,
                    'color_match' => false,
                ];
            }
            $groups[$groupKey]['cards'][] = $card;
            $groups[$groupKey]['max_score'] = max($groups[$groupKey]['max_score'], $card['score']);
            $groups[$groupKey]['sum_score'] += $card['score'];
            if (!empty($card['color_match'])) {
                $groups[$groupKey]['color_match'] = true;
            }
        }

        // 2. ترتيب المجموعات: الأولوية القصوى للمجموعة المطابقة للون المختار، ثم تعدد الزوايا، ثم أعلى درجة تطابق
        uasort($groups, function ($a, $b) {
            $aColor = $a['color_match'] ? 1 : 0;
            $bColor = $b['color_match'] ? 1 : 0;
            if ($aColor !== $bColor) {
                return $bColor <=> $aColor;
            }
            $aMulti = count($a['cards']) >= 2 ? 1 : 0;
            $bMulti = count($b['cards']) >= 2 ? 1 : 0;
            if ($aMulti !== $bMulti) {
                return $bMulti <=> $aMulti;
            }
            if ($a['max_score'] !== $b['max_score']) {
                return $b['max_score'] <=> $a['max_score'];
            }
            return count($b['cards']) <=> count($a['cards']);
        });

        $bestGroup = reset($groups);
        $selectedUrls = array_map(fn($c) => $c['url'], $bestGroup['cards']);

        // 3. إذا كان أفضل إعلان متطابق يحتوي على صور إضافية على نفس الصفحة (purl)، نستخرجها أولاً
        if (count($selectedUrls) < max($limit, 6) && !empty($bestGroup['cards'][0]['purl'])) {
            $extraFromSamePage = $this->extractGalleryImagesFromProductPage($bestGroup['cards'][0]['purl'], max($limit, 6) - count($selectedUrls));
            foreach ($extraFromSamePage as $u) {
                if (!in_array($u, $selectedUrls, true)) {
                    $selectedUrls[] = $u;
                    if (count($selectedUrls) >= max($limit, 6)) {
                        break;
                    }
                }
            }
        }

        // 4. تنويع الزوايا (الشاشة، الظهر، الجوانب، الكاميرا/التفاصيل): نضيف أفضل صورة من كل استعلام زاوية مختلف (مع تفضيل تطابق اللون)
        // وفلتر البصمة البصرية (perceptual hash) في fetchAndSaveImageForOrder سيمنع أي صور متشابهة تماماً!
        $byAngle = [];
        foreach ($allCards as $c) {
            $qi = (int) ($c['query_idx'] ?? 0);
            $byAngle[$qi][] = $c;
        }
        ksort($byAngle);
        foreach ($byAngle as $qi => $angleCards) {
            usort($angleCards, function ($a, $b) {
                $ac = !empty($a['color_match']) ? 1 : 0;
                $bc = !empty($b['color_match']) ? 1 : 0;
                if ($ac !== $bc) {
                    return $bc <=> $ac;
                }
                return ($b['score'] ?? 0) <=> ($a['score'] ?? 0);
            });
            foreach (array_slice($angleCards, 0, 2) as $acard) {
                if (!in_array($acard['url'], $selectedUrls, true)) {
                    $selectedUrls[] = $acard['url'];
                    if (count($selectedUrls) >= max($limit * 2, 8)) {
                        break 2;
                    }
                }
            }
        }

        return array_slice($selectedUrls, 0, max($limit * 2, 8));
    }

    /**
     * استخراج صور الزوايا الأخرى من نفس صفحة المنتج الواحدة لضمان تطابق الموديل والشكل 100%
     */
    private function extractGalleryImagesFromProductPage(string $pageUrl, int $needed = 3): array
    {
        if ($needed <= 0 || !filter_var($pageUrl, FILTER_VALIDATE_URL)) {
            return [];
        }

        $html = $this->fetchHtml($pageUrl);
        if (!$html) {
            return [];
        }

        $host = parse_url($pageUrl, PHP_URL_HOST) ?: '';
        $found = [];
        $seenBases = [];

        // البحث عن روابط صور عالية الدقة داخل JSON-LD أو معرض المنتج في نفس الصفحة
        if (preg_match_all('/(https?:\/\/[^\s"\'<>]+\.(?:jpg|jpeg|png|webp)(?:\?[^\s"\'<>]*)?)/i', $html, $matches)) {
            foreach ($matches[1] as $raw) {
                $img = html_entity_decode($raw, ENT_QUOTES, 'UTF-8');
                if (preg_match('/(logo|icon|ico|avatar|sprite|banner|flag|thumb|32x32|48x48|50x50|64x64|100x100|128x128|150x150|192x192|300x300|favicon|watermark|shutterstock|getty|facebook|instagram|twitter)/i', $img)) {
                    continue;
                }
                // نفضل الصور من نفس دومين/CDN صفحة المنتج فقط لتجنب صور الإعلانات الجانبية
                $imgHost = parse_url($img, PHP_URL_HOST) ?: '';
                $baseHost = preg_replace('/^www\./i', '', $host);
                $baseRoot = implode('.', array_slice(explode('.', $baseHost), -2));
                if ($baseRoot !== '' && !str_contains($imgHost, $baseRoot) && !str_contains($imgHost, 'cdn') && !str_contains($imgHost, 'cloudfront') && !str_contains($imgHost, 'shopify')) {
                    continue;
                }
                // منع تكرار نفس الصورة بمقاسات مختلفة (مثل WordPress: image-scaled-300x300.jpeg و image-scaled-750x938.jpeg)
                $normBase = strtolower(preg_replace('/(-scaled)?(-\d+x\d+)?(?=\.[a-z0-9]+$)/i', '', (string) parse_url($img, PHP_URL_PATH)));
                if (isset($seenBases[$normBase])) {
                    continue;
                }
                $seenBases[$normBase] = true;
                if (!in_array($img, $found, true)) {
                    $found[] = $img;
                    if (count($found) >= $needed) {
                        break;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * جلب بطاقات صور موثقة من Bing Async مع حفظ purl ودرجة التطابق (score) ورفض الألوان المتعارضة صراحةً
     */
    private function fetchVerifiedBingAsyncCards(string $query, array $mustKeywords = [], array $scoreTerms = [], int $limit = 16, ?string $colorFamily = null, ?int $wantedYear = null): array
    {
        $url = 'https://www.bing.com/images/async?q=' . urlencode($query) . '&first=1&count=25&adlt=strict&setlang=en&cc=US';
        $html = $this->fetchHtml($url);
        if (!$html) {
            return [];
        }

        // مرادفات كل عائلة لون للكشف الدقيق ورفض أي صورة بلون متعارض (مثلاً رفض البني والكموني عند اختيار رصاصي فاتح)
        $colorSynonyms = [
            'gray'   => ['gray', 'grey', 'silver', 'graphite', 'ash', 'slate', 'gunmetal', 'pewter', 'titanium', 'charcoal', 'metallic'],
            'silver' => ['silver', 'gray', 'grey', 'metallic', 'platinum', 'lunar', 'celestial'],
            'white'  => ['white', 'pearl', 'ivory', 'ice', 'snow', 'chalk', 'starlight'],
            'black'  => ['black', 'midnight', 'obsidian', 'onyx', 'jet', 'ebony'],
            'blue'   => ['blue', 'navy', 'ultramarine', 'sapphire', 'cobalt', 'azure'],
            'red'    => ['red', 'crimson', 'maroon', 'burgundy', 'ruby', 'scarlet'],
            'green'  => ['green', 'emerald', 'olive', 'khaki', 'forest', 'sage', 'teal'],
            'brown'  => ['brown', 'bronze', 'chocolate', 'espresso', 'mocha', 'mahogany', 'copper', 'coffee', 'walnut'],
            'beige'  => ['beige', 'tan', 'sand', 'camel', 'champagne', 'cream', 'taupe'],
            'gold'   => ['gold', 'golden', 'champagne', 'desert'],
            'orange' => ['orange', 'copper', 'tangerine', 'sunset'],
            'yellow' => ['yellow', 'amber', 'mustard'],
            'purple' => ['purple', 'violet', 'lavender', 'plum'],
            'pink'   => ['pink', 'rose', 'magenta'],
        ];

        $wantedWords = ($colorFamily && isset($colorSynonyms[$colorFamily])) ? $colorSynonyms[$colorFamily] : [];
        $conflictWords = [];
        if ($colorFamily && isset($colorSynonyms[$colorFamily])) {
            foreach ($colorSynonyms as $fam => $words) {
                if ($fam === $colorFamily) continue;
                // السماح بالتداخل الطبيعي فقط بين gray و silver
                if (($colorFamily === 'gray' && $fam === 'silver') || ($colorFamily === 'silver' && $fam === 'gray')) {
                    continue;
                }
                foreach ($words as $w) {
                    if (!in_array($w, $wantedWords, true)) {
                        $conflictWords[] = $w;
                    }
                }
            }
            $conflictWords = array_values(array_unique($conflictWords));
        }

        $cards = [];
        if (preg_match_all('/\bm="(\{[^"]+murl[^"]+\})"/i', $html, $matches)) {
            foreach ($matches[1] as $rawJson) {
                $json = json_decode(html_entity_decode($rawJson, ENT_QUOTES, 'UTF-8'), true);
                if (!is_array($json) || empty($json['murl'])) {
                    continue;
                }
                $img  = (string) $json['murl'];
                $purl = (string) ($json['purl'] ?? '');
                $titleBlob = mb_strtolower(($json['t'] ?? '') . ' ' . ($json['desc'] ?? '') . ' ' . $purl . ' ' . $img);

                if (preg_match('/(\.avif(\?|$)|logo|icon|avatar|placeholder|watermark|shutterstock|alamy|getty|123rf|dreamstime|istockphoto|depositphotos|vecteezy|freepik|fbsbx\.com|facebook\.com|instagram\.com|tiktok\.com|\/imgroot\/reviews\/|\/reviewsimg\/|gsmarena_00)/i', $img)) {
                    continue;
                }

                // رفض صور المقارنات (جهازين بلونين مختلفين بجانب بعض) أو صور المراجعات اليدوية الجماعية
                if (preg_match('/(\bvs\b|\bversus\b|comparison|compared|side[-_ ]?by[-_ ]?side|all[-_ ]?colors|color[-_ ]?options|lineup|hands[-_ ]?on)/i', $titleBlob)) {
                    continue;
                }

                // رفض صور الكفرات والأغطية والإكسسوارات والستيكرات عندما لا يكون الطلب نفسه كفر/غطاء
                $queryLower = mb_strtolower($query);
                if (!preg_match('/\b(case|cover|skin|protector|pouch|sleeve|bag)\b/i', $queryLower)) {
                    if (preg_match('/\b(case|cases|cover|covers|skin|skins|bumper|protector|pouch|sleeve|decal|sticker|wrap|shell|magsafe|silicone|spigen|otterbox|casetify|dbrand|elago|retro\s+case)\b/i', $titleBlob)) {
                        continue;
                    }
                }

                // التحقق الصارم بحدود الكلمات (\b): إذا توفر اسم الموديل بجانب الماركة نلزم وجود الموديل نفسه (مثل tahoe) لمنع خلط موديلات أخرى لنفس الشركة
                if (!empty($mustKeywords)) {
                    if (count($mustKeywords) >= 2 && $mustKeywords[1] !== '') {
                        $matched = (bool) preg_match('/\b' . preg_quote(mb_strtolower($mustKeywords[1]), '/') . '\b/u', $titleBlob);
                    } else {
                        $matched = false;
                        foreach ($mustKeywords as $kw) {
                            if ($kw !== '' && preg_match('/\b' . preg_quote(mb_strtolower($kw), '/') . '\b/u', $titleBlob)) {
                                $matched = true;
                                break;
                            }
                        }
                    }
                    if (!$matched) {
                        continue;
                    }
                }

                // فحص تطابق اللون ورفض الصور ذات اللون المتعارض صراحةً
                $colorMatched = false;
                if (!empty($wantedWords)) {
                    foreach ($wantedWords as $cw) {
                        if (preg_match('/\b' . preg_quote($cw, '/') . '\b/i', $titleBlob)) {
                            $colorMatched = true;
                            break;
                        }
                    }
                    if (!$colorMatched && !empty($conflictWords)) {
                        $hasConflict = false;
                        foreach ($conflictWords as $badColor) {
                            if (preg_match('/\b' . preg_quote($badColor, '/') . '\b/i', $titleBlob)) {
                                $hasConflict = true;
                                break;
                            }
                        }
                        if ($hasConflict) {
                            continue;
                        }
                    }
                }

                // فحص سنة الصنع: رفض أي نتيجة عنوانها يذكر سنة موديل مختلفة (مثلاً 2024 بدل 2014)، مع السماح بفارق سنة واحدة لتداخل الموديلات
                $yearMatched = false;
                if ($wantedYear) {
                    $titleOnly = ($json['t'] ?? '') . ' ' . ($json['desc'] ?? '') . ' ' . $purl;
                    if (preg_match_all('/(?<![0-9])(19[89]\d|20[0-3]\d)(?![0-9])/', $titleOnly, $yearMatches)) {
                        $years = array_unique(array_map('intval', $yearMatches[1]));
                        foreach ($years as $y) {
                            if (abs($y - $wantedYear) <= 1) {
                                $yearMatched = true;
                                break;
                            }
                        }
                        if (!$yearMatched) {
                            continue;
                        }
                    }
                }

                // حساب درجة التطابق مع الموديل واللون والخامة
                $score = $colorMatched ? 15 : 1;
                if ($yearMatched) {
                    $score += 20;
                }
                foreach ($scoreTerms as $term) {
                    $t = mb_strtolower(trim((string) $term));
                    if ($t !== '' && str_contains($titleBlob, $t)) {
                        $score += (preg_match('/[0-9]/', $t) ? 5 : 2);
                    }
                }

                // مفتاح التجميع: نفس صفحة المنتج (purl) بدون query string، أو نفس مجلد الصورة على نفس الدومين
                $groupKey = $purl !== ''
                    ? strtolower(preg_replace('/\?.*$/', '', $purl))
                    : strtolower((parse_url($img, PHP_URL_HOST) ?: '') . dirname((string) parse_url($img, PHP_URL_PATH)));

                $cards[] = [
                    'url'         => $img,
                    'purl'        => $purl,
                    'title'       => (string) ($json['t'] ?? ''),
                    'score'       => $score,
                    'color_match' => $colorMatched,
                    'group_key'   => $groupKey,
                ];

                if (count($cards) >= $limit) {
                    break;
                }
            }
        }

        return $cards;
    }

    /**
     * جلب روابط صور موثقة فقط (توافقاً مع الاستدعاءات الأخرى)
     */
    private function fetchVerifiedBingAsyncImages(string $query, array $mustKeywords = [], int $limit = 4): array
    {
        return array_map(
            fn($c) => $c['url'],
            array_slice($this->fetchVerifiedBingAsyncCards($query, $mustKeywords, $mustKeywords, $limit), 0, $limit)
        );
    }

    /**
     * بحث صور شامل عبر الويب (Bing Async) لجميع أنواع السلع (ساعات، سيارات، كماليات، أجهزة، إلخ)
     */
    private function searchWebProductImagesMultiple(
        string $brand,
        string $model,
        string $typeEn,
        ?string $colorEn = null,
        ?string $year = null,
        ?string $extraTerms = null,
        int $limit = 4
    ): array {
        if ($limit <= 0) {
            return [];
        }

        $cleanModel = $model;
        if ($brand !== '' && stripos($cleanModel, $brand) !== false) {
            $cleanModel = trim(str_ireplace($brand, '', $cleanModel));
        }

        $mustKeywords = array_values(array_filter([
            $brand,
            $cleanModel !== '' ? explode(' ', $cleanModel)[0] : '',
        ], fn($k) => mb_strlen($k) >= 3));

        $queries = array_values(array_unique(array_filter([
            trim("{$brand} {$cleanModel} {$year} {$colorEn} {$typeEn}"),
            trim("{$brand} {$cleanModel} {$colorEn} {$typeEn}"),
            trim("{$brand} {$cleanModel} {$typeEn}"),
            trim("{$brand} {$colorEn} {$typeEn}"),
        ], fn($q) => mb_strlen($q) >= 3)));

        $found = [];
        foreach ($queries as $q) {
            if (count($found) >= $limit) {
                break;
            }
            foreach ($this->fetchVerifiedBingAsyncImages($q, $mustKeywords, $limit - count($found)) as $img) {
                if (!in_array($img, $found, true)) {
                    $found[] = $img;
                    if (count($found) >= $limit) {
                        break;
                    }
                }
            }
        }

        return array_slice($found, 0, $limit);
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
                $modelToken = trim(explode(' ', trim($model))[0] ?? '');
                $wantedYearInt = (preg_match('/\b(19[89]\d|20[0-3]\d)\b/', (string) $year, $ym)) ? (int) $ym[1] : null;

                foreach ($json['query']['pages'] ?? [] as $p) {
                    $title  = (string) ($p['title'] ?? '');
                    $imgUrl = $p['imageinfo'][0]['thumburl'] ?? ($p['imageinfo'][0]['url'] ?? null);
                    if (!$imgUrl || preg_match('/(logo|flag|icon|disambig|map|chart|box_art)/i', $imgUrl)) {
                        continue;
                    }
                    $blob = mb_strtolower($title . ' ' . $imgUrl);
                    // إلزام وجود اسم الموديل في عنوان أو رابط الصورة لمنع ظهور موديلات أخرى لنفس الماركة
                    if (mb_strlen($modelToken) >= 3 && !preg_match('/\b' . preg_quote(mb_strtolower($modelToken), '/') . '\b/u', $blob)) {
                        continue;
                    }
                    // رفض أي صورة تحمل سنة موديل مختلفة بفارق أكثر من سنة واحدة
                    if ($wantedYearInt && preg_match_all('/(?<![0-9])(19[89]\d|20[0-3]\d)(?![0-9])/', $blob, $yMatches)) {
                        $okYear = false;
                        foreach (array_unique(array_map('intval', $yMatches[1])) as $foundY) {
                            if (abs($foundY - $wantedYearInt) <= 1) {
                                $okYear = true;
                                break;
                            }
                        }
                        if (!$okYear) {
                            continue;
                        }
                    }
                    if (!in_array($imgUrl, $found, true)) {
                        $found[] = $imgUrl;
                        if (count($found) >= $limit) {
                            break;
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
     * استخراج معلومات السلعة من الطلب باستخدام الذكاء الاصطناعي (Claude) لفهم جميع إجابات الأسئلة ديناميكياً بدون تثبيت أنواع
     */
    public function extractProductInfo(Order $order): array
    {
        $order->loadMissing(['details.question', 'details.option', 'details.subOption', 'category']);

        $categoryAr = $order->category->name_ar ?? '';
        $categoryEn = $order->category->name_en ?? '';

        // ─── 1. تجميع كافة أسئلة وإجابات الطلب (مع الخيار الفرعي sub_option مثل: رصاصي — رصاصي فاتح) ───
        $qaLines = [];
        foreach ($order->details as $d) {
            if ($d->question?->type === 'rateTypeSelection') {
                continue;
            }
            $q = trim($d->question?->question_ar ?: ($d->question?->question_en ?: ''));
            $mainAns = trim($d->option?->option_ar ?: ($d->value ?: ($d->option?->option_en ?: '')));
            $subAns  = trim($d->subOption?->option_ar ?: ($d->subOption?->option_en ?: ''));
            $a = $mainAns;
            if ($subAns !== '' && !str_contains($mainAns, $subAns)) {
                $a = $mainAns !== '' ? "{$mainAns} — {$subAns}" : $subAns;
            }
            if ($q !== '' && $a !== '') {
                $qaLines[] = "- {$q}: {$a}";
            }
        }

        $aiFeatures = is_array($order->ai_features) ? $order->ai_features : json_decode((string) $order->ai_features, true);
        if (is_array($aiFeatures) && !empty($aiFeatures)) {
            $qaLines[] = "\nAI Extracted Summary:";
            foreach ($aiFeatures as $card) {
                $t = trim($card['title'] ?? '');
                $v = trim($card['value'] ?? '');
                if ($t !== '' && $v !== '') {
                    $qaLines[] = "- {$t}: {$v}";
                }
            }
        }

        if (!empty($order->objection_reason)) {
            $qaLines[] = "- ملاحظة/اعتراض العميل: {$order->objection_reason}";
        }

        $qaText = implode("\n", $qaLines);

        // ─── 2. فهم السلعة بالكامل عبر Claude API (ديناميكي 100% لأي منتج في أي قسم) ───
        if ($qaText !== '') {
            try {
                $aiParsed = app(ClaudeService::class)->analyzeOrderForImageSearch(
                    trim("{$categoryAr} / {$categoryEn}", ' /'),
                    $qaText
                );
                if (is_array($aiParsed) && (!empty($aiParsed['brand']) || !empty($aiParsed['model']) || !empty($aiParsed['search_queries']))) {
                    return [
                        'brand'          => trim((string) ($aiParsed['brand'] ?? '')),
                        'model'          => trim((string) ($aiParsed['model'] ?? '')),
                        'item_type'      => trim((string) ($aiParsed['item_type'] ?? '')),
                        'color'          => trim((string) ($aiParsed['color'] ?? '')),
                        'year'           => trim((string) ($aiParsed['year'] ?? '')),
                        'size'           => trim((string) ($aiParsed['size'] ?? '')),
                        'extra_terms'    => '',
                        'search_queries' => is_array($aiParsed['search_queries'] ?? null) ? $aiParsed['search_queries'] : [],
                        'image_prompt'   => trim((string) ($aiParsed['image_prompt'] ?? '')),
                        'category'       => $categoryEn ?: $categoryAr,
                    ];
                }
            } catch (\Throwable $e) {
                Log::warning("AI extractProductInfo fallback for order #{$order->id}: " . $e->getMessage());
            }
        }

        // ─── 3. Fallback خفيف في حال تعذر الاتصال بـ Claude مؤقتاً ───

        $brand      = '';
        $line       = '';
        $edition    = '';
        $color      = '';
        $year       = '';
        $size       = '';
        $itemType   = '';
        $extraTerms = '';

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

            // التقاط نوع السلعة الفعلي (مهم جداً لقسم الكماليات: ساعة / شنطة / نظارة / عطر / قلم)
            if (empty($itemType) && (
                str_contains($qAr, 'نوع المنتج') || str_contains($qAr, 'نوع السلعة') || str_contains($qAr, 'السلعة') ||
                str_contains($qEn, 'product type') || str_contains($qEn, 'item type')
            )) {
                $itemType = $val;
            }

            if (empty($brand) && !in_array(mb_strtolower($val), ['نعم', 'لا', 'yes', 'no'], true) && (
                str_contains($qAr, 'الشركة') || str_contains($qAr, 'المصنعة') || str_contains($qAr, 'ماركة') || str_contains($qAr, 'براند') ||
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
                str_contains($qAr, 'موديل الإصدار') || str_contains($qAr, 'موديل') || str_contains($qAr, 'طراز') || str_contains($qAr, 'الرقم المرجعي') ||
                str_contains($qEn, 'edition') || str_contains($qEn, 'reference') || (str_contains($qEn, 'model') && !str_contains($qAr, 'وش نوعه'))
            )) {
                $edition = $val;
            }

            if (empty($color) && (
                str_contains($qAr, 'لون') || str_contains($qAr, 'اللون') || str_contains($qAr, 'خامة العلبة') || str_contains($qEn, 'color') || str_contains($qEn, 'finish')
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

        // استكمال البيانات من بطاقات ai_features إن وُجدت (مثل: الماركة والموديل: رادو 152.9655.2، خامة العلبة: ذهبي مطلي، السوار: جلد بيج)
        $aiFeatures = is_array($order->ai_features) ? $order->ai_features : json_decode((string) $order->ai_features, true);
        if (is_array($aiFeatures)) {
            foreach ($aiFeatures as $card) {
                $t = mb_strtolower(trim($card['title'] ?? ''));
                $v = trim($card['value'] ?? '');
                if ($v === '') continue;
                if (empty($edition) && (str_contains($t, 'الماركة') || str_contains($t, 'الموديل'))) {
                    $edition = $v;
                    if (empty($brand)) {
                        $detectedB = $this->normalizeBrand($v);
                        if ($detectedB !== $v) {
                            $brand = $detectedB;
                        }
                    }
                }
                if (empty($color) && (str_contains($t, 'اللون') || str_contains($t, 'خامة العلبة'))) {
                    $color = $v;
                }
                if (str_contains($t, 'السوار') && str_contains(mb_strtolower($v), 'جلد')) {
                    $extraTerms = trim($extraTerms . ' leather strap');
                }
                if (str_contains($t, 'الحركة') && str_contains(mb_strtolower($v), 'كوارتز')) {
                    $extraTerms = trim($extraTerms . ' quartz');
                }
            }
        }

        // كشف نوع السلعة من النص العام للـ ai_reasoning إن لم يُحدد بعد (مثلاً: ساعة رادو)
        if (empty($itemType) && !empty($order->ai_reasoning)) {
            $plainReasoning = mb_strtolower(strip_tags((string) $order->ai_reasoning));
            if (str_contains($plainReasoning, 'ساعة')) $itemType = 'ساعة';
            elseif (str_contains($plainReasoning, 'سيارة')) $itemType = 'سيارة';
            elseif (str_contains($plainReasoning, 'حقيبة') || str_contains($plainReasoning, 'شنطة')) $itemType = 'حقيبة';
            elseif (str_contains($plainReasoning, 'نظارة')) $itemType = 'نظارة';
            elseif (str_contains($plainReasoning, 'عطر')) $itemType = 'عطر';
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

        // استخراج اسم الماركة الإنجليزية تلقائياً من الموديل إن لم تلتقط الماركة منفصلة (مثلاً: "رادو 152.9655.2" -> brand = Rado)
        if (empty($brand) && !empty($model)) {
            $normalizedFromModel = $this->normalizeBrand($model);
            if ($normalizedFromModel !== $model) {
                $brand = $normalizedFromModel;
            }
        }

        return [
            'brand'       => $brand,
            'model'       => $model,
            'color'       => $color,
            'year'        => $year,
            'size'        => $size,
            'item_type'   => $itemType,
            'extra_terms' => $extraTerms,
            'category'    => $categoryEn ?: $categoryAr,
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
            // استبعاد الأيقونات والصور الصغيرة جداً (أقل من 200 بكسل)
            if ($w < 200 || $h < 200) {
                imagedestroy($im);
                return null;
            }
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
        $contentType = strtolower((string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE));
        curl_close($ch);

        if ($code === 200 && (empty($contentType) || str_contains($contentType, 'image/'))) {
            return true;
        }

        // بعض السيرفرات ترفض HEAD (403/405) وتقبل GET: نفحص بأول 1KB فقط عبر GET
        if (in_array($code, [403, 405], true)) {
            $ch2 = curl_init($url);
            curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch2, CURLOPT_FOLLOWLOCATION, true);
            curl_setopt($ch2, CURLOPT_RANGE, '0-1024');
            curl_setopt($ch2, CURLOPT_TIMEOUT, 4);
            curl_setopt($ch2, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
            curl_exec($ch2);
            $code2 = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
            $ct2 = strtolower((string) curl_getinfo($ch2, CURLINFO_CONTENT_TYPE));
            curl_close($ch2);
            return in_array($code2, [200, 206], true) && (empty($ct2) || str_contains($ct2, 'image/'));
        }

        return false;
    }

    private function fetchHtml(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept-Language: en-US,en;q=0.9']);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36');
        $html = curl_exec($ch);
        curl_close($ch);
        return $html ?: null;
    }

    /**
     * حساب بصمة بصرية (64-bit aHash) للصورة لمنع حفظ نفس الصورة مرتين بمقاسات أو روابط مختلفة
     */
    private function computePerceptualHash(string $imageBytes): ?string
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }
        $img = @imagecreatefromstring($imageBytes);
        if (!$img) {
            return null;
        }
        $thumb = imagecreatetruecolor(8, 8);
        imagecopyresampled($thumb, $img, 0, 0, 0, 0, 8, 8, imagesx($img), imagesy($img));
        imagedestroy($img);

        $grays = [];
        $sum = 0;
        for ($y = 0; $y < 8; $y++) {
            for ($x = 0; $x < 8; $x++) {
                $rgb = imagecolorat($thumb, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $gray = (int) round(0.299 * $r + 0.587 * $g + 0.114 * $b);
                $grays[] = $gray;
                $sum += $gray;
            }
        }
        imagedestroy($thumb);

        $avg = $sum / 64.0;
        $bits = '';
        foreach ($grays as $g) {
            $bits .= ($g >= $avg) ? '1' : '0';
        }
        return $bits;
    }

    /**
     * حساب مسافة هامينج بين بصمتين بصريتين (0 = تطابق تام، <= 8 = نفس الصورة تقريباً)
     */
    private function hammingDistance(string $a, string $b): int
    {
        $len = min(strlen($a), strlen($b));
        $dist = 0;
        for ($i = 0; $i < $len; $i++) {
            if ($a[$i] !== $b[$i]) {
                $dist++;
            }
        }
        return $dist;
    }
}
