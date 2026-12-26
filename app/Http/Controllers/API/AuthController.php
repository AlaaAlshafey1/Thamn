<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Notifications\AccountDeletedNotification;
use App\Mail\WelcomeMail;
use App\Mail\OTPMail;
use App\Mail\ResetPasswordOTPMail;

use Illuminate\Support\Facades\Mail;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use App\Http\Resources\UserResource;
use App\Http\Traits\FCMOperation;

class AuthController extends Controller
{
    use FCMOperation;

    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'first_name' => 'required|string|max:255',
            'last_name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'required|string|max:255|unique:users,phone',
            'password' => 'required|string|min:6|confirmed',
            'image' => 'nullable|image',
            'fcm_token' => 'nullable|string',
            'fcm_token_ios' => 'nullable|string',
            'fcm_token_android' => 'nullable|string',
            'device_type' => 'nullable|string|in:ios,android',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first()
            ], 422);
        }

        $data = $request->only(['first_name', 'last_name', 'email', 'phone', 'fcm_token', 'fcm_token_ios', 'fcm_token_android', 'device_type']);
        $data['password'] = Hash::make($request->password);

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('users', 'public');
        }

        $user = User::create($data);

        // generate OTP
        $otp = rand(1000, 9999);

        \DB::table('otps')->insert([
            'user_id' => $user->id,
            'otp' => $otp,
            'expires_at' => now()->addMinutes(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Send OTP via Email & WhatsApp (isolated so failure in one channel doesn't block the other)
        if (!empty($user->email)) {
            try {
                \Log::debug("Sending OTP Email to: " . $user->email . " with OTP: " . $otp);
                Mail::to($user->email)->send(new OTPMail($otp, trim($user->first_name . ' ' . $user->last_name)));
                \Log::debug("Register OTP Email sent successfully.");
            } catch (\Exception $e) {
                \Log::error('OTP Delivery Failed (Register Email): ' . $e->getMessage());
            }
        }

        if (!empty($user->phone)) {
            try {
                \Log::debug("Sending OTP WhatsApp to: " . $user->phone . " with OTP: " . $otp);
                $whatsapp = app(\App\Services\WhatsAppService::class);
                $whatsapp->sendMessage($user->phone, "كود تفعيل حسابك في ثمّن هو: $otp . لا تشاركه مع أحد يا غالي.");
                \Log::debug("Register OTP WhatsApp sent successfully.");
            } catch (\Exception $e) {
                \Log::error('OTP Delivery Failed (Register WhatsApp): ' . $e->getMessage());
            }
        }

        // هنا تبعته SMS لو عندك خدمة

        return response()->json([
            'status' => true,
            'message' => transMsg('account_created_please_verify', $request),
            'data' => [
                'user_id' => $user->id,
                'otp' => $otp,
            ]
        ]);
    }

    public function checkPhone(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string'
        ], [
            'phone.required' => lang('رقم الهاتف مطلوب', 'Phone is required', $request),
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first()
            ], 422);
        }

        $user = User::where('phone', $request->phone)
            ->where('is_verified', 1)
            ->whereNull('deleted_at')
            ->first();

        if (!$user) {
            return response()->json([
                'status' => true,
                'exists' => false,
                'message' => lang('الرقم غير مسجل', 'Phone not registered', $request),
            ]);
        }

        return response()->json([
            'status' => true,
            'exists' => true,
            'is_verified' => (bool) $user->is_verified,
            'message' => $user->is_verified
                ? lang('الرقم مسجل ومفعل', 'Phone exists and verified', $request)
                : lang('الرقم مسجل لكنه غير مفعل', 'Phone exists but not verified', $request),
        ]);
    }


    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required',
            'password' => 'required',
            'fcm_token' => 'nullable|string',
            'fcm_token_ios' => 'nullable|string',
            'fcm_token_android' => 'nullable|string',
            'device_type' => 'nullable|string|in:ios,android',
        ], [
            'phone.required' => lang(' رقم الهاتف مطلوب', ' phone is required', $request),
            'password.required' => lang('كلمة المرور مطلوبة', 'Password is required', $request),
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first()
            ], 422);
        }

        $user = User::where('phone', $request->phone)
            ->where('is_verified', 1)
            ->whereNull('deleted_at')
            ->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'status' => false,
                'message' => lang('بيانات الدخول غير صحيحة', 'Invalid login credentials', $request)
            ], 401);
        }

        if (!$user->is_verified) {
            return response()->json([
                'status' => false,
                'message' => transMsg('account_not_verified', $request)
            ], 403);
        }


        $token = $user->createToken('API Token')->plainTextToken;

        // Update FCM Token if provided
        $fcmUpdate = [];
        if ($request->fcm_token) $fcmUpdate['fcm_token'] = $request->fcm_token;
        if ($request->fcm_token_ios) $fcmUpdate['fcm_token_ios'] = $request->fcm_token_ios;
        if ($request->fcm_token_android) $fcmUpdate['fcm_token_android'] = $request->fcm_token_android;
        if ($request->device_type) $fcmUpdate['device_type'] = $request->device_type;

        // Save user's language preference for background notifications
        $lang = strtolower($request->header('Accept-Language', 'ar'));
        $fcmUpdate['preferred_language'] = in_array($lang, ['ar', 'en']) ? $lang : 'ar';

        if (!empty($fcmUpdate)) {
            $user->update($fcmUpdate);
            $user->refresh();
        }

        // Send FCM: Login Successful
        $tokens = $user->getFcmTokens();
        if (!empty($tokens)) {
            $this->notifyByFirebase(
                lang('مرحباً بعودتك', 'Welcome back', $request),
                lang('تم تسجيل الدخول بنجاح إلى تثمين', 'Successfully logged into Thamn', $request),
                $tokens,
                ['data' => ['user_id' => $user->id, 'type' => 'login_success']]
            );
        }

        // Send Login Welcome-Back Mail
        try {
            Mail::to($user->email)->send(new WelcomeMail($user, lang('تسعدنا عودتك إلى تطبيق ثمّن', 'Welcome back to Thamn App', $request), true));
        } catch (\Exception $e) {
            \Log::error('Welcome Mail Failed: ' . $e->getMessage());
        }

        return response()->json([
            'status' => true,
            'message' => lang('تم تسجيل الدخول بنجاح', 'Login successful', $request),
            'data' => [
                'user' => new UserResource($user),
                'token' => $token
            ]
        ]);
    }


    public function logout(Request $request)
    {
        $user = $request->user();

        // Send FCM: Logout Successful
        $tokens = $user->getFcmTokens();
        if (!empty($tokens)) {
            $this->notifyByFirebase(
                lang('تسجيل الخروج بأمان', 'Logged out safely', $request),
                lang('تم تسجيل الخروج بنجاح من حسابك في ثمّن. نراك قريباً!', 'Successfully logged out from your Thamn account. See you soon!', $request),
                $tokens,
                ['data' => ['user_id' => $user->id, 'type' => 'logout_success']]
            );
        }

        $user->currentAccessToken()->delete();

        return response()->json([
            'status' => true,
            'message' => lang('تم تسجيل الخروج بنجاح', 'Logout successful', $request)
        ]);
    }

    public function verifyOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'otp' => 'required|digits:4',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $otp = \DB::table('otps')
            ->where('user_id', $request->user_id)
            ->where('otp', $request->otp)
            ->where('is_used', false)
            ->where('expires_at', '>=', now())
            ->first();

        if (!$otp) {
            return response()->json([
                'status' => false,
                'message' => transMsg('otp_invalid_or_expired', $request)
            ], 400);
        }

        // mark otp used
        \DB::table('otps')->where('id', $otp->id)->update(['is_used' => true]);

        User::where('id', $request->user_id)->update(['is_verified' => true]);

        $user = User::find($request->user_id);

        // Send FCM Notification for Register/Verify
        $tokens = $user->getFcmTokens();
        if (!empty($tokens)) {
            $this->notifyByFirebase(
                lang('مرحباً بك في ثمّن', 'Welcome to Thamn', $request),
                lang('تم تفعيل حسابك بنجاح، استكشف عالم التثمين الآن', 'Account verified successfully, explore the world of evaluation now', $request),
                $tokens,
                ['data' => ['user_id' => $user->id, 'type' => 'register_success']]
            );
        }

        // Send New Registration Welcome Mail
        try {
            Mail::to($user->email)->send(new WelcomeMail($user, lang('مرحباً بك في تطبيق ثمّن', 'Welcome to Thamn App', $request), false));
        } catch (\Exception $e) {
            \Log::error('Welcome Mail Failed (Register): ' . $e->getMessage());
        }

        $token = $user->createToken('API Token')->plainTextToken;

        return response()->json([
            'status' => true,
            'message' => transMsg('account_verified_successfully', $request),
            'data' => [
                'user' => new UserResource($user),
                'token' => $token
            ]
        ]);
    }

    public function resendOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        $otp = rand(1000, 9999);

        \DB::table('otps')->insert([
            'user_id' => $request->user_id,
            'otp' => $otp,
            'expires_at' => now()->addMinutes(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::find($request->user_id);

        // Send OTP via Email & WhatsApp (isolated so failure in one channel doesn't block the other)
        if (!empty($user->email)) {
            try {
                Mail::to($user->email)->send(new OTPMail($otp, trim($user->first_name . ' ' . $user->last_name)));
                \Log::debug("Resend OTP Email sent successfully.");
            } catch (\Exception $e) {
                \Log::error('OTP Delivery Failed (Resend Email): ' . $e->getMessage());
            }
        }

        if (!empty($user->phone)) {
            try {
                $whatsapp = app(\App\Services\WhatsAppService::class);
                $whatsapp->sendMessage($user->phone, "كود تفعيل حسابك الجديد في ثمّن هو: $otp");
                \Log::debug("Resend OTP WhatsApp sent successfully.");
            } catch (\Exception $e) {
                \Log::error('OTP Delivery Failed (Resend WhatsApp): ' . $e->getMessage());
            }
        }

        return response()->json([
            'status' => true,
            'message' => transMsg('otp_sent_successfully', $request),
            'otp' => $otp
        ]);
    }

    public function profile(Request $request)
    {
        return response()->json([
            'status' => true,
            'message' => transMsg('profile_fetched_successfully', $request),
            'data' => new UserResource($request->user())
        ]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'first_name' => 'nullable|string|max:255',
            'last_name' => 'nullable|string|max:255',
            'email' => 'nullable|email|unique:users,email,' . $user->id,
            'phone' => 'nullable|string|max:255|unique:users,phone,' . $user->id,
            'password' => 'nullable|string|min:6|confirmed',
            'image' => 'nullable|image',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first()
            ], 422);
        }

        if ($request->filled('first_name'))
            $user->first_name = $request->first_name;
        if ($request->filled('last_name'))
            $user->last_name = $request->last_name;
        if ($request->filled('email'))
            $user->email = $request->email;
        if ($request->filled('phone'))
            $user->phone = $request->phone;

        if ($request->filled('password')) {
            $user->password = Hash::make($request->password);
        }

        if ($request->hasFile('image')) {
            if ($user->image && \Storage::disk('public')->exists($user->image)) {
                \Storage::disk('public')->delete($user->image);
            }

            $user->image = $request->file('image')->store('users', 'public');
        }

        $user->save();

        return response()->json([
            'status' => true,
            'message' => transMsg('profile_updated_successfully', $request),
            'data' => new UserResource($user)
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'phone' => 'required|string|exists:users,phone',
        ], [
            'phone.required' => lang('رقم الهاتف مطلوب', 'Phone is required', $request),
            'phone.exists' => lang('رقم الهاتف غير مسجل', 'Phone not registered', $request),
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first()
            ], 422);
        }

        $user = User::where('phone', $request->phone)->first();

        // generate OTP
        $otp = rand(1000, 9999);

        \DB::table('otps')->insert([
            'user_id' => $user->id,
            'otp' => $otp,
            'type' => 'reset_password', // مهم
            'expires_at' => now()->addMinutes(5),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Send OTP via Email & WhatsApp (isolated so WhatsApp outage never blocks email OTP)
        if (!empty($user->email)) {
            try {
                Mail::to($user->email)->send(new ResetPasswordOTPMail($otp, trim($user->first_name . ' ' . $user->last_name)));
                \Log::debug("Forgot Password OTP Email sent successfully to: {$user->email}");
            } catch (\Exception $e) {
                \Log::error('Forgot Password Delivery Failed (Email): ' . $e->getMessage());
            }
        }

        if (!empty($user->phone)) {
            try {
                $whatsapp = app(\App\Services\WhatsAppService::class);
                $whatsapp->sendMessage($user->phone, "رمز إعادة تعيين كلمة المرور الخاصة بك في ثمّن هو: $otp . لا تشاركه مع أحد.");
                \Log::debug("Forgot Password OTP WhatsApp sent successfully to: {$user->phone}");
            } catch (\Exception $e) {
                \Log::error('Forgot Password Delivery Failed (WhatsApp): ' . $e->getMessage());
            }
        }



        return response()->json([
            'status' => true,
            'message' => lang(
                'تم إرسال رمز إعادة تعيين كلمة المرور',
                'Reset password code sent',
                $request
            ),
            'data' => [
                'otp' => $otp,
                'user_id' => $user->id
            ]
        ]);
    }

    public function changePassword(Request $request)
    {
        // 1. Reset Password Flow (using OTP)
        if ($request->has('otp')) {
            $validator = Validator::make($request->all(), [
                'phone' => 'required|string|exists:users,phone',
                'otp' => 'required|digits:4',
                'new_password' => 'required|min:6|confirmed',
            ], [
                'phone.required' => lang('رقم الهاتف مطلوب', 'Phone is required', $request),
                'otp.required' => lang('الرمز مطلوب', 'OTP is required', $request),
                'new_password.required' => lang('كلمة المرور الجديدة مطلوبة', 'New password is required', $request),
            ]);

            if ($validator->fails()) {
                return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
            }

            $otp = \DB::table('otps')
                ->join('users', 'otps.user_id', '=', 'users.id')
                ->where('users.phone', $request->phone)
                ->where('otps.otp', $request->otp)
                ->where('otps.type', 'reset_password')
                ->where('otps.is_used', false)
                ->where('otps.expires_at', '>=', now())
                ->select('otps.*')
                ->first();

            if (!$otp) {
                return response()->json([
                    'status' => false,
                    'message' => lang('الرمز غير صحيح أو منتهي الصلاحية', 'OTP invalid or expired', $request)
                ], 400);
            }

            // mark otp used
            \DB::table('otps')->where('id', $otp->id)->update(['is_used' => true]);

            $user = User::where('phone', $request->phone)->first();
            $user->password = Hash::make($request->new_password);
            $user->save();

            // Revoke tokens
            $user->tokens()->delete();

            return response()->json([
                'status' => true,
                'message' => lang('تم إعادة تعيين كلمة المرور بنجاح', 'Password reset successfully', $request)
            ]);
        }

        // 2. Normal Change Password Flow (Authenticated)
        $user = auth('sanctum')->user();
        if (!$user) {
            return response()->json(['status' => false, 'message' => lang('غير مصرح', 'Unauthorized', $request)], 401);
        }

        $validator = Validator::make($request->all(), [
            'current_password' => 'required',
            'new_password' => 'required|min:6|confirmed',
        ], [
            'current_password.required' => lang('كلمة المرور الحالية مطلوبة', 'Current password is required', $request),
            'new_password.required' => lang('كلمة المرور الجديدة مطلوبة', 'New password is required', $request),
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 422);
        }

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'status' => false,
                'message' => lang('كلمة المرور الحالية غير صحيحة', 'Current password is incorrect', $request)
            ], 400);
        }

        $user->password = Hash::make($request->new_password);
        $user->save();

        $user->tokens()->delete();

        return response()->json([
            'status' => true,
            'message' => lang('تم تغيير كلمة المرور بنجاح', 'Password changed successfully', $request)
        ]);
    }

    public function deleteAccount(Request $request)
    {
        $user = $request->user();

        // حذف التوكنات
        $user->tokens()->delete();

        // Hard Delete (Permanent)
        $user->forceDelete();

        // Notification (database) - Removed as user record is permanently deleted

        return response()->json([
            'status' => true,
            'message' => lang(
                'تم حذف الحساب نهائياً بنجاح',
                'Account permanently deleted successfully',
                $request
            )
        ]);
    }
    public function updateFcmToken(Request $request)
    {
        $request->validate([
            'fcm_token' => 'nullable|string',
            'fcm_token_ios' => 'nullable|string',
            'fcm_token_android' => 'nullable|string',
        ]);

        $user = $request->user();
        $fcmUpdate = [];

        // نقرأ من الـ Headers أو من الـ Body
        $incomingFcm      = $request->header('FCM-Token')         ?? $request->fcm_token;
        $incomingFcmIos   = $request->header('FCM-Token-iOS')     ?? $request->fcm_token_ios;
        $incomingFcmDroid = $request->header('FCM-Token-Android') ?? $request->fcm_token_android;

        if ($incomingFcm)      $fcmUpdate['fcm_token']         = $incomingFcm;
        if ($incomingFcmIos)   $fcmUpdate['fcm_token_ios']     = $incomingFcmIos;
        if ($incomingFcmDroid) $fcmUpdate['fcm_token_android'] = $incomingFcmDroid;

        if (!empty($fcmUpdate)) {
            $user->update($fcmUpdate);
        }

        return response()->json([
            'status' => true,
            'message' => lang('تم تحديث رمز الإشعارات بنجاح', 'FCM Token updated successfully', $request)
        ]);
    }




}

