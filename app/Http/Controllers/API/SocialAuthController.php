<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Http\Resources\UserResource;
use App\Http\Traits\FCMOperation;

class SocialAuthController extends Controller
{
    use FCMOperation;

    /**
     * استخراج المعرف الفريد القصير (sub) إذا أرسل التطبيق رمز JWT كامل (مثل Apple identityToken)
     * لمنع خطأ SQLSTATE[22001] Data too long for column 'social_id' ولضمان ثبات المعرف عند كل تسجيل دخول.
     */
    private function normalizeSocialId(string $rawSocialId): string
    {
        $raw = trim($rawSocialId);
        if (str_starts_with($raw, 'eyJ') && substr_count($raw, '.') === 2) {
            $parts = explode('.', $raw);
            $payloadB64 = strtr($parts[1], '-_', '+/');
            $pad = strlen($payloadB64) % 4;
            if ($pad > 0) {
                $payloadB64 .= str_repeat('=', 4 - $pad);
            }
            $decoded = json_decode((string) base64_decode($payloadB64), true);
            if (is_array($decoded) && !empty($decoded['sub']) && is_string($decoded['sub'])) {
                $raw = trim($decoded['sub']);
            }
        }

        if (strlen($raw) > 191) {
            return hash('sha256', $raw);
        }

        return $raw;
    }

    public function checkSocialAccount(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'provider' => 'required|in:google,apple',
            'social_id' => 'required|string',
            'email' => 'nullable|email'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $socialId = $this->normalizeSocialId((string) $request->social_id);

        $user = User::where('social_id', $socialId)
            ->where('social_provider', $request->provider)
            ->first();

        if (!$user) {
            return response()->json([
                'status' => true,
                'is_registered' => false,
                'message' => lang(
                    'الحساب غير مسجل',
                    'Account not registered',
                    $request
                )
            ]);
        }

        // ✅ الحساب موجود → اعمل Login
        $token = $user->createToken('API Token')->plainTextToken;

        // Read FCM Tokens from header or body and save them
        $fcmUpdate = [];
        $incomingFcm      = $request->header('FCM-Token')      ?? $request->fcm_token;
        $incomingFcmIos   = $request->header('FCM-Token-iOS')  ?? $request->fcm_token_ios;
        $incomingFcmDroid = $request->header('FCM-Token-Android') ?? $request->fcm_token_android;

        if ($incomingFcm)      $fcmUpdate['fcm_token']         = $incomingFcm;
        if ($incomingFcmIos)   $fcmUpdate['fcm_token_ios']     = $incomingFcmIos;
        if ($incomingFcmDroid) $fcmUpdate['fcm_token_android'] = $incomingFcmDroid;
        if (!empty($fcmUpdate)) $user->update($fcmUpdate);

        // Send FCM: Social Login Successful
        $fcmToken = $incomingFcm ?? $user->fcm_token ?? $user->fcm_token_android ?? $user->fcm_token_ios;
        if ($fcmToken) {
            $this->notifyByFirebase(
                lang('مرحباً بك في ثمن', 'Welcome back to Thamn', $request),
                lang('تم تسجيل الدخول بنجاح عبر ' . ucfirst($request->provider), 'Successfully logged in via ' . ucfirst($request->provider), $request),
                [$fcmToken],
                ['data' => ['user_id' => $user->id, 'type' => 'social_login_success']]
            );
        }

        return response()->json([
            'status' => true,
            'message' => lang(
                'تم تسجيل الدخول بنجاح',
                'Login successful',
                $request
            ),
            'data' => [
                'user' => new UserResource($user),
                'token' => $token
            ]
        ]);
    }



    public function registerSocialAccount(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'provider' => 'required|in:google,apple',
            'social_id' => 'required|string',
            'email' => 'required_unless:provider,apple|nullable|email',
            'name' => 'required_unless:provider,apple|nullable|string|max:255',
            'image' => 'nullable|image|max:2048',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        $socialId = $this->normalizeSocialId((string) $request->social_id);

        // Apple only sends email/name on first login, so also match by social id
        $user = User::where('social_id', $socialId)
            ->where('social_provider', $request->provider)
            ->first();

        if (!$user && $request->email) {
            $user = User::where('email', $request->email)->first();
        }

        $email = $request->email ?: ($request->provider . '_' . md5($socialId) . '@privaterelay.thamn.local');
        $name = $request->name ?: 'Apple User';

        if ($user) {
            $user->update([
                'social_id' => $socialId,
                'social_provider' => $request->provider,
            ]);
        } else {
            $fullName = explode(" ", $name);
            $first = $fullName[0] ?? '';
            $last = $fullName[1] ?? '';

            $data = [
                'first_name' => $first,
                'last_name' => $last,
                'email' => $email,
                'password' => Hash::make(uniqid()),
                'phone' => $request->phone ?? null,
                'social_id' => $socialId,
                'social_provider' => $request->provider,
                'is_verified' => "1",
            ];

            if ($request->hasFile('image')) {
                $data['image'] = $request->file('image')->store('users', 'public');
            }

            $user = User::create($data);
        }

        $token = $user->createToken('API Token')->plainTextToken;

        // Read FCM Tokens from header or body and save them
        $fcmUpdate = [];
        $incomingFcm      = $request->header('FCM-Token')         ?? $request->fcm_token;
        $incomingFcmIos   = $request->header('FCM-Token-iOS')     ?? $request->fcm_token_ios;
        $incomingFcmDroid = $request->header('FCM-Token-Android') ?? $request->fcm_token_android;

        if ($incomingFcm)      $fcmUpdate['fcm_token']         = $incomingFcm;
        if ($incomingFcmIos)   $fcmUpdate['fcm_token_ios']     = $incomingFcmIos;
        if ($incomingFcmDroid) $fcmUpdate['fcm_token_android'] = $incomingFcmDroid;
        if (!empty($fcmUpdate)) $user->update($fcmUpdate);

        // Send FCM: Social Register/Login Successful
        $fcmToken = $incomingFcm ?? $user->fcm_token ?? $user->fcm_token_android ?? $user->fcm_token_ios;
        if ($fcmToken) {
            $this->notifyByFirebase(
                lang('مرحباً بك في ثمن', 'Welcome to Thamn', $request),
                lang('تم تسجيل دخولك بنجاح عبر ' . ucfirst($request->provider), 'Successfully logged in via ' . ucfirst($request->provider), $request),
                [$fcmToken],
                ['data' => ['user_id' => $user->id, 'type' => 'social_register_success']]
            );
        }

        // Send WhatsApp Welcome Message if phone is provided
        if ($user->phone) {
            try {
                $whatsapp = app(\App\Services\WhatsAppService::class);
                $message = \App\Services\WhatsAppService::getTemplate('welcome_social', ['name' => $user->first_name]);
                $whatsapp->sendMessage($user->phone, $message);
            } catch (\Exception $e) {
                \Log::error('WhatsApp Welcome Social Failed: ' . $e->getMessage());
            }
        }

        return response()->json([

            'status' => true,
            'message' => 'Social Login successful',
            'data' => [
                'user' => new UserResource($user),
                'token' => $token
            ]
        ]);
    }
}
