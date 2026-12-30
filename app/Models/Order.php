<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;

class Order extends Model
{
    use HasFactory, Notifiable, SoftDeletes;

    protected $fillable = [
        'user_id',
        "category_id",
        'status',
        'total_price',
        'previous_price',
        'payload',
        'ai_min_price',
        'ai_max_price',
        'ai_price',
        'ai_confidence',
        'ai_reasoning',
        'expert_id',
        'expert_evaluated',
        'expert_warning_sent',
        'customer_progress_notified',
        'survey_sent_at',
        'expert_progress_notified',
        'withdrawn_experts',
        'expert_price',
        'expert_min_price',
        'expert_max_price',
        'expert_reasoning',
        'thamn_price',
        'thamn_min_price',
        'thamn_max_price',
        'thamn_reasoning',
        'thamn_by',
        'thamn_at',
        'payment_type',
        'accepted_at',
        'evaluated_at',
        're_evaluation_count',
        'objection_reason',
        'objection_reason_id',
        'objected_at',
        'objection_admin_reply',
        'objection_replied_at',
        'ai_features',
        'evaluation_tracking',
        'is_ai_evaluated',
        'ai_confidence_score',
        'can_send_to_market',
        'create_image_ai',
        'ai_valuation_rating_id',
    ];

    protected $casts = [
        'create_image_ai' => 'boolean',
        'can_send_to_market' => 'boolean',
        'ai_features' => 'array',
        'withdrawn_experts' => 'array',
        'survey_sent_at' => 'datetime',
        'evaluated_at' => 'datetime',
        'accepted_at' => 'datetime',
        'thamn_at' => 'datetime',
        'objected_at' => 'datetime',
        'objection_replied_at' => 'datetime',
    ];

    /**
     * Bootstrap the model and its traits.
     */
    protected static function booted()
    {
        static::updated(function (Order $order) {
            if ($order->wasChanged('status')) {
                try {
                    $order->sendOrderUpdatedFcm();
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::error('Order status FCM data-only failed: ' . $e->getMessage());
                }
            }
        });
    }

    /**
     * Send pure data-only FCM push to mobile device(s) when order status changes.
     */
    public function sendOrderUpdatedFcm(): array
    {
        $tokens = [];

        // 1. Customer tokens
        if ($this->user) {
            $tokens = array_merge($tokens, $this->user->getFcmTokens());
        }

        // 2. Assigned Expert tokens (if any)
        if ($this->expert) {
            $tokens = array_merge($tokens, $this->expert->getFcmTokens());
        }

        $tokens = array_values(array_unique(array_filter($tokens)));

        if (empty($tokens)) {
            return ['success' => false, 'error' => 'No FCM tokens found'];
        }

        return \App\Http\Traits\FCMOperation::sendDataOnly($tokens, [
            'type'     => 'order_updated',
            'order_id' => (string) $this->id,
            'refresh'  => '1',
        ]);
    }

    public function objectionReason()
    {
        return $this->belongsTo(ObjectionReason::class, 'objection_reason_id');
    }

    public function details()
    {
        return $this->hasMany(OrderDetails::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }


    public function user()
    {
        return $this->belongsTo(User::class);
    }
    public function files()
    {
        return $this->hasMany(OrderFiles::class);
    }
    public function payments()
    {
        return $this->hasMany(TapPayment::class);
    }

    public function expert()
    {
        return $this->belongsTo(User::class, 'expert_id');
    }

    public function aiValuationRating()
    {
        return $this->belongsTo(AiValuationRating::class, 'ai_valuation_rating_id');
    }

    // App\Models\Order.php

    public function calculateThamnPrice()
    {
        if (!$this->ai_price && !$this->expert_price) {
            return null;
        }

        $aiPrice = $this->ai_price ?? $this->expert_price;
        $expPrice = $this->expert_price ?? $this->ai_price;

        return round(($aiPrice + $expPrice) / 2, 2);
    }

    public function getEvaluationTypeAttribute()
    {
        $rateTypeAnswer = $this->details()->whereHas('question', function ($q) { 
            $q->where('type', 'rateTypeSelection'); 
        })->first();
        return $rateTypeAnswer?->option?->badge ?? $rateTypeAnswer?->value ?? 'expert';
    }

    public function getAverageMarketPriceAttribute()
    {
        // Get the chosen evaluation type
        $rateTypeAnswer = $this->details()->whereHas('question', function ($q) { 
            $q->where('type', 'rateTypeSelection'); 
        })->first();
        $evaluationType = $rateTypeAnswer?->option?->badge ?? $rateTypeAnswer?->value;

        $min = 0;
        $max = 0;
        $fallback = 0;

        if ($evaluationType === 'ai') {
            return $this->ai_price ?? 0;
        } elseif ($evaluationType === 'expert') {
            return $this->expert_price ?? 0;
        } else {
            // thamn or default
            return $this->thamn_price ?? $this->expert_price ?? $this->ai_price ?? 0;
        }
    }

    public function thamnUser()
    {
        return $this->belongsTo(User::class, 'thamn_by');
    }

    public function refundRequest()
    {
        return $this->hasOne(RefundRequest::class);
    }

    public function rating()
    {
        return $this->hasOne(OrderRating::class);
    }

    /**
     * Check if a specific expert ID was previously withdrawn from this order.
     */
    public function isExpertWithdrawn($expertId): bool
    {
        if (empty($this->withdrawn_experts) || !is_array($this->withdrawn_experts)) {
            return false;
        }

        $expertId = (int) $expertId;
        foreach ($this->withdrawn_experts as $record) {
            if (isset($record['expert_id']) && (int) $record['expert_id'] === $expertId) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get array of all expert IDs who were withdrawn from this order.
     */
    public function getWithdrawnExpertIds(): array
    {
        if (empty($this->withdrawn_experts) || !is_array($this->withdrawn_experts)) {
            return [];
        }

        return collect($this->withdrawn_experts)
            ->pluck('expert_id')
            ->filter()
            ->map(fn($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * استخراج وصف مختصر لمجال/نوع السلعة (مثلاً: ساعات - رولكس، شنط، عطور، جوال - آيفون)
     * لتوضيح التخصص الدقيق في رسائل الواتساب والبريد للخبراء قبل استلام الطلب.
     */
    public function getItemFieldSummary(): ?string
    {
        $this->loadMissing(['details.question', 'details.option']);

        $typeVal = null;
        $brandVal = null;
        $modelVal = null;
        $fallbackParts = [];

        foreach ($this->details as $d) {
            if ($d->question?->type === 'rateTypeSelection') {
                continue;
            }

            $qAr = mb_strtolower(trim((string) ($d->question?->question_ar ?? '')));
            $qEn = mb_strtolower(trim((string) ($d->question?->question_en ?? '')));
            $val = trim((string) ($d->option?->option_ar ?: ($d->option?->option_en ?: ($d->value ?: ''))));

            if ($val === '' || mb_strlen($val) > 60) {
                continue;
            }

            // تجاهل الإجابات العامة أو غير المحددة (مثل: لا أعلم / غير محدد / نعم / لا / حالة)
            $valLower = mb_strtolower($val);
            $ignoredExact = [
                'نعم', 'لا', 'yes', 'no', 'جديد', 'مستعمل', 'ممتاز', 'جيد',
                'لا أعلم', 'لا اعلم', 'لا أدري', 'لا ادري', 'لا أعرف', 'لا اعرف',
                'غير محدد', 'غير معروف', 'غير متوفر', 'لا يوجد', 'بدون',
                'أخرى', 'اخرى', 'أخرى / غير ذلك', 'other', 'unknown', 'n/a', 'na', 'none', 'null', '-',
            ];
            if (
                in_array($valLower, $ignoredExact, true) ||
                str_contains($valLower, 'لا أعلم') ||
                str_contains($valLower, 'لا اعلم') ||
                str_contains($valLower, 'لا أدري') ||
                str_contains($valLower, 'لا ادري') ||
                str_contains($valLower, 'غير محدد') ||
                str_contains($valLower, 'غير معروف') ||
                str_contains($valLower, 'unknown')
            ) {
                continue;
            }

            // 1. نوع السلعة / المجال الفرعي (ساعات، عطور، شنط، نظارات، جوال...)
            if ($typeVal === null && (
                str_contains($qAr, 'نوع المنتج') ||
                str_contains($qAr, 'نوع السلعة') ||
                str_contains($qAr, 'وش نوعه') ||
                str_contains($qAr, 'نوعه') ||
                str_contains($qAr, 'النوع') ||
                str_contains($qAr, 'الفئة الفرعية') ||
                str_contains($qAr, 'القسم الفرعي') ||
                str_contains($qAr, 'المجال') ||
                str_contains($qAr, 'التصنيف') ||
                str_contains($qEn, 'product type') ||
                str_contains($qEn, 'item type') ||
                str_contains($qEn, 'sub category') ||
                str_contains($qEn, 'type')
            )) {
                $typeVal = $val;
                continue;
            }

            // 2. الماركة / الشركة المصنعة
            if ($brandVal === null && (
                str_contains($qAr, 'ماركة') ||
                str_contains($qAr, 'الماركة') ||
                str_contains($qAr, 'الشركة') ||
                str_contains($qAr, 'المصنعة') ||
                str_contains($qAr, 'البراند') ||
                str_contains($qEn, 'brand') ||
                str_contains($qEn, 'make') ||
                str_contains($qEn, 'manufacturer')
            )) {
                $brandVal = $val;
                continue;
            }

            // 3. الموديل / الطراز
            if ($modelVal === null && (
                str_contains($qAr, 'موديل') ||
                str_contains($qAr, 'طراز') ||
                str_contains($qAr, 'الإصدار') ||
                str_contains($qEn, 'model') ||
                str_contains($qEn, 'edition')
            )) {
                $modelVal = $val;
                continue;
            }

            // احتياطي: أول إجابتين نصيتين قصيرتين غير رقميتين
            if (count($fallbackParts) < 2 && !is_numeric($val)) {
                $fallbackParts[] = $val;
            }
        }

        $parts = array_values(array_unique(array_filter([$typeVal, $brandVal, $modelVal])));
        if (empty($parts)) {
            $parts = array_values(array_unique($fallbackParts));
        }

        return !empty($parts) ? implode(' - ', array_slice($parts, 0, 3)) : null;
    }
}
