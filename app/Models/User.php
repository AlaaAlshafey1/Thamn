<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\ArbitratorDeclaration;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasRoles, HasApiTokens, SoftDeletes;

    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone',
        'nationality',
        'password',
        'image',
        'is_active',
        'bank_name',
        'iban',
        'account_number',
        'swift',
        'experience',
        'certificates',
        'experience_certificate',
        'expertise',
        'notes',
        'balance',
        'social_id',
        'social_provider',
        'is_verified',
        'fcm_token_android',
        'fcm_token_ios',
        'fcm_token',
        'device_type',
        'role_id',
        'news_enabled',
        'email_enabled',
        'sms_enabled',
        'category_id',
        'preferred_language', // 'ar' or 'en', set by mobile app on login/register
        'membership_number',  // رقم العضوية - يُولَّد تلقائياً عند التسجيل
        'city',
    ];

    /**
     * الحصول على رابط الصورة الشخصية للمستخدم أو الشعار الافتراضي لثمّن
     */
    public function getAvatarUrlAttribute(): string
    {
        if (!empty($this->image)) {
            if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://')) {
                return $this->image;
            }
            if (is_file(public_path('uploads/users/' . $this->image))) {
                return asset('uploads/users/' . $this->image);
            }
            if (is_file(public_path('uploads/experts/' . $this->image))) {
                return asset('uploads/experts/' . $this->image);
            }
            if (is_file(storage_path('app/public/' . $this->image))) {
                return asset('storage/' . $this->image);
            }
            if (is_file(public_path($this->image))) {
                return asset($this->image);
            }
        }

        return asset('assets/img/Logo-black.png');
    }

    /**
     * هل لدى المستخدم صورة شخصية مرفوعة فعلياً (وليس الشعار الافتراضي)؟
     */
    public function getHasCustomAvatarAttribute(): bool
    {
        if (empty($this->image)) {
            return false;
        }
        if (str_starts_with($this->image, 'http://') || str_starts_with($this->image, 'https://')) {
            return true;
        }
        return is_file(public_path('uploads/users/' . $this->image))
            || is_file(public_path('uploads/experts/' . $this->image))
            || is_file(storage_path('app/public/' . $this->image))
            || is_file(public_path($this->image));
    }

    /**
     * الحصول على المدينة مع التراجع لبيانات وثيقة الإقرار إن وجدت
     */
    public function getCityAttribute($value)
    {
        return !empty($value) ? $value : ($this->declaration?->city ?? null);
    }

    /**
     * توليد رقم عضوية فريد مكوّن من 4-8 أرقام عشوائية.
     * يتم توليده تلقائياً عند إنشاء المستخدم إذا لم يكن موجوداً.
     */
    public static function generateMembershipNumber(): string
    {
        do {
            $number = (string) rand(1000, 999999);
        } while (self::where('membership_number', $number)->exists());

        return $number;
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($user) {
            if (empty($user->membership_number)) {
                $user->membership_number = self::generateMembershipNumber();
            }
        });
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }


    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $dates = ['deleted_at'];

    protected $casts = [
        'news_enabled' => 'boolean',
        'email_enabled' => 'boolean',
        'sms_enabled' => 'boolean',
    ];

    public function getFcmTokens()
    {
        $tokens = array_filter([
            $this->fcm_token,
            $this->fcm_token_android,
            $this->fcm_token_ios
        ]);

        return array_values(array_filter($tokens, function ($t) {
            return !in_array(strtolower($t), [
                'fcm_android_token_123',
                'fcm_ios_token_123',
                'test',
                'null',
                'undefined',
                '123456'
            ]);
        }));
    }

    /**
     * Get the user's preferred language for notifications.
     * Falls back to 'ar' if not set.
     */
    public function preferredLang(): string
    {
        return in_array($this->preferred_language, ['ar', 'en']) ? $this->preferred_language : 'ar';
    }

    public function mainRole()
    {
        return $this->belongsTo(Role::class);
    }
    public function expertOrders()
    {
        return $this->hasMany(Order::class, 'expert_id');
    }

    public function declaration()
    {
        return $this->hasOne(ArbitratorDeclaration::class);
    }

    public function expertAttachments()
    {
        return $this->hasMany(ExpertAttachment::class, 'user_id');
    }

}
