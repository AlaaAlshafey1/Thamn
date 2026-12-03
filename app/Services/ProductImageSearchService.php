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
     * البحث عن صورة كتالوج رسمية للسلعة وحفظها للطلب
     */
    public function fetchAndSaveImageForOrder(Order $order): ?OrderFiles
    {
        $info = $this->extractProductInfo($order);
        $brand = $info['brand'];
        $model = $info['model'];
        $category = $info['category'];

        if (empty($model)) {
            return null;
        }

        Log::info("ProductImageSearchService searching catalog image for order #{$order->id}: Brand={$brand}, Model={$model}");

        $imageUrl = $this->findProductImageUrl($brand, $model, $info['color'] ?? null, $category);

        if (!$imageUrl) {
            Log::info("No catalog image found for order #{$order->id} ({$brand} {$model})");
            return null;
        }

        Log::info("Found catalog image for order #{$order->id}: {$imageUrl}");

        // تحميل الصورة وحفظها
        $imageBytes = $this->downloadAndNormalizeImage($imageUrl);
        if (!$imageBytes) {
            Log::warning("Failed to download or convert image from {$imageUrl}");
            return null;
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

        $order->update(['create_image_ai' => true]);
        $order->load('files');

        return $fileRecord;
    }

    /**
     * البحث عن رابط الصورة الرسمية من مصادر الكتالوجات الموثوقة
     */
    public function findProductImageUrl(string $brand, string $model, ?string $color = null, ?string $category = null): ?string
    {
        $cleanBrand = trim($brand);
        $cleanModel = trim($model);

        $isApple = stripos($cleanBrand, 'apple') !== false 
            || stripos($cleanBrand, 'أبل') !== false 
            || stripos($cleanBrand, 'ابل') !== false 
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
        }

        return null;
    }

    /**
     * استخراج معلومات السلعة من الطلب
     */
    public function extractProductInfo(Order $order): array
    {
        $order->loadMissing(['details.question', 'details.option', 'category']);

        $categoryAr = $order->category->name_ar ?? '';
        $categoryEn = $order->category->name_en ?? '';

        $brand = '';
        $model = '';
        $color = '';

        foreach ($order->details as $d) {
            $qAr = mb_strtolower(trim($d->question?->question_ar ?? ''));
            $qEn = mb_strtolower(trim($d->question?->question_en ?? ''));
            $valAr = trim($d->option?->option_ar ?: ($d->value ?: ''));
            $valEn = trim($d->option?->option_en ?: '');
            $val = $valEn ?: $valAr;

            if (empty($val) || $d->question?->type === 'rateTypeSelection') {
                continue;
            }

            if (empty($brand) && (
                str_contains($qAr, 'الشركة') || str_contains($qAr, 'المصنعة') || str_contains($qAr, 'ماركة') ||
                str_contains($qEn, 'brand') || str_contains($qEn, 'make') || str_contains($qEn, 'manufacturer')
            )) {
                $brand = $val;
            }

            if (empty($model) && (
                str_contains($qAr, 'موديل') || str_contains($qAr, 'طراز') || str_contains($qAr, 'نوعه بالضبط') ||
                str_contains($qEn, 'model') || str_contains($qEn, 'edition')
            )) {
                $model = $val;
            }

            if (empty($color) && (
                str_contains($qAr, 'لون') || str_contains($qEn, 'color')
            )) {
                $color = $val;
            }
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

        // تحويل أي صيغة (WebP, JPEG) إلى PNG قياسي نقي
        $im = @imagecreatefromstring($raw);
        if ($im) {
            ob_start();
            imagepng($im, null, 7);
            $pngData = ob_get_clean();
            imagedestroy($im);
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
