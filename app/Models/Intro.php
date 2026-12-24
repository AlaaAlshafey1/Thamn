<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Intro extends Model
{
    protected $fillable = [
        'page',
        'title_ar',
        'title_en',
        'sub_title_ar',
        'sub_title_en',
        'description_ar',
        'description_en',
        'image',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Ensure 'ثمّن' always has shaddah on the meem
     */
    public static function formatThamnWithShaddah(?string $text): ?string
    {
        if (empty($text)) {
            return $text;
        }
        return preg_replace('/(?<![^\s\p{P}])([وبفلك]?)(ث[\x{064E}]?م[\x{064E}]?ن)(?![^\s\p{P}])/u', '$1ثمّن', $text);
    }

    /**
     * Get localized title
     */
    public function getTitle($lang = 'ar')
    {
        $val = $lang === 'ar' ? $this->title_ar : $this->title_en;
        $result = !empty($val) ? $val : $this->title_ar;
        return $lang === 'ar' ? self::formatThamnWithShaddah($result) : $result;
    }

    /**
     * Get localized subtitle
     */
    public function getSubTitle($lang = 'ar')
    {
        $val = $lang === 'ar' ? $this->sub_title_ar : $this->sub_title_en;
        $result = !empty($val) ? $val : $this->sub_title_ar;
        return $lang === 'ar' ? self::formatThamnWithShaddah($result) : $result;
    }

    /**
     * Get localized description
     */
    public function getDescription($lang = 'ar')
    {
        $val = $lang === 'ar' ? $this->description_ar : $this->description_en;
        $result = !empty($val) ? $val : $this->description_ar;

        // Fallback للوصف الافتراضي لشاشة الترحيب (welcome) في حال لم يُدخل في الداشبورد بعد
        if (empty($result) && $this->page === 'welcome') {
            $result = $lang === 'ar'
                ? 'قيّم منتجاتك بدقّة، خذ سعر عادل من خبراء أو ذكاء صناعي، وانشرها في السوق بكل سهولة.'
                : 'Evaluate your products accurately, get a fair price from experts or AI, and list them in the market with ease.';
        }

        return $lang === 'ar' ? self::formatThamnWithShaddah($result) : $result;
    }

    /**
     * Get normalized full URL for intro media
     */
    public function getImageUrl(): ?string
    {
        if (empty($this->image)) {
            return null;
        }
        $raw = (string) $this->image;
        if (preg_match('#storage/(.+)$#', $raw, $m)) {
            return asset('storage/' . ltrim($m[1], '/'));
        }
        if (!filter_var($raw, FILTER_VALIDATE_URL)) {
            return asset('storage/' . ltrim($raw, '/'));
        }
        return $raw;
    }

    /**
     * Detect media_type (video / gif / lottie / image / null) from file extension
     */
    public function getMediaType(): ?string
    {
        $url = $this->getImageUrl();
        if (empty($url)) {
            return null;
        }
        $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        if (in_array($ext, ['mp4', 'webm', 'mov', 'ogg', 'm4v'], true)) {
            return 'video';
        }
        if ($ext === 'gif') {
            return 'gif';
        }
        if ($ext === 'json') {
            return 'lottie';
        }
        return 'image';
    }
}
