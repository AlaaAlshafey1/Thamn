<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomeStep extends Model
{
    protected $fillable = [
        'title_ar',
        'title_en',
        'sub_title_ar',
        'sub_title_en',
        'desc_ar',
        'desc_en',
        'type',
        'items',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'items' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * Get localized title
     */
    public function getTitle($lang = 'ar')
    {
        $val = $lang === 'ar' ? $this->title_ar : $this->title_en;
        $result = !empty($val) ? $val : $this->title_ar;
        if ($lang === 'ar' && !empty($result)) {
            return preg_replace('/(?<![^\s\p{P}])([وبفلك]?)(ث[\x{064E}]?م[\x{064E}]?ن)(?![^\s\p{P}])/u', '$1ثمّن', $result);
        }
        return $result;
    }

    /**
     * Get localized subtitle
     */
    public function getSubTitle($lang = 'ar')
    {
        $val = $lang === 'ar' ? $this->sub_title_ar : $this->sub_title_en;
        $result = !empty($val) ? $val : $this->sub_title_ar;
        if ($lang === 'ar' && !empty($result)) {
            return preg_replace('/(?<![^\s\p{P}])([وبفلك]?)(ث[\x{064E}]?م[\x{064E}]?ن)(?![^\s\p{P}])/u', '$1ثمّن', $result);
        }
        return $result;
    }

    /**
     * Get localized description
     */
    public function getDesc($lang = 'ar')
    {
        $val = $lang === 'ar' ? $this->desc_ar : $this->desc_en;
        $result = !empty($val) ? $val : $this->desc_ar;
        if ($lang === 'ar' && !empty($result)) {
            return preg_replace('/(?<![^\s\p{P}])([وبفلك]?)(ث[\x{064E}]?م[\x{064E}]?ن)(?![^\s\p{P}])/u', '$1ثمّن', $result);
        }
        return $result;
    }

    /**
     * Get localized items
     */
    public function getLocalizedItems($lang = 'ar')
    {
        if (!$this->items) {
            return [];
        }

        return array_map(function ($item) use ($lang) {
            // Support both simple and multi-language item formats with Arabic fallback
            $label = $item['label_' . $lang] ?? ($lang === 'ar' ? ($item['label_ar'] ?? $item['label'] ?? '') : ($item['label_en'] ?? $item['label'] ?? ''));
            if (empty($label)) {
                $label = $item['label_ar'] ?? $item['label'] ?? '';
            }

            $value = $item['value_' . $lang] ?? ($lang === 'ar' ? ($item['value_ar'] ?? $item['value'] ?? '') : ($item['value_en'] ?? $item['value'] ?? ''));
            if (empty($value)) {
                $value = $item['value_ar'] ?? $item['value'] ?? '';
            }

            $rawImage = $item['image'] ?? null;
            $imageUrl = null;
            $mediaType = null;

            if (!empty($rawImage)) {
                $rawStr = (string) $rawImage;
                if (preg_match('#storage/(.+)$#', $rawStr, $sm)) {
                    $imageUrl = asset('storage/' . ltrim($sm[1], '/'));
                } elseif (!filter_var($rawStr, FILTER_VALIDATE_URL)) {
                    $imageUrl = asset('storage/' . ltrim($rawStr, '/'));
                } else {
                    $imageUrl = $rawStr;
                }

                $ext = strtolower(pathinfo((string) parse_url($imageUrl, PHP_URL_PATH), PATHINFO_EXTENSION));
                if (in_array($ext, ['mp4', 'webm', 'mov', 'ogg', 'm4v'], true)) {
                    $mediaType = 'video';
                } elseif ($ext === 'gif') {
                    $mediaType = 'gif';
                } elseif ($ext === 'json') {
                    $mediaType = 'lottie';
                } else {
                    $mediaType = 'image';
                }
            }

            return [
                'label'      => $label,
                'value'      => $value,
                'image'      => $imageUrl,
                'media_type' => $mediaType,
            ];
        }, $this->items);
    }
}
