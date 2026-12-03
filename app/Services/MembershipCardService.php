<?php

namespace App\Services;

use App\Mail\ExpertMembershipCardMail;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mccarlosen\LaravelMpdf\Facades\LaravelMpdf;

class MembershipCardService
{
    /**
     * توليد ملف PDF لبطاقة عضوية الخبير وحفظه في storage/app/public/membership-cards
     */
    public function generatePdf(User $user): array
    {
        if (empty($user->membership_number)) {
            $user->update(['membership_number' => User::generateMembershipNumber()]);
        }

        $user->loadMissing(['category', 'declaration']);

        $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: 'خبير ثمّن';
        $membershipNumber = $user->membership_number ?: str_pad((string) $user->id, 6, '0', STR_PAD_LEFT);
        $city = $user->city ?: ($user->declaration?->city ?: 'المملكة العربية السعودية');
        $specialty = $user->category?->name_ar ?? $user->category?->name_en ?? ($user->expertise ?: 'عام');
        $joinDate = $user->created_at ? $user->created_at->format('d/m/Y') : now()->format('d/m/Y');
        $cardUrl = route('experts.membership-card', $user->id);

        $logoDataUri = $this->fileToDataUri(public_path('assets/img/Logo-black.png'));
        $avatarDataUri = $this->resolveAvatarDataUri($user) ?: $logoDataUri;
        $qrDataUri = $this->fetchQrDataUri($cardUrl);

        $pdf = LaravelMpdf::loadView('pdf.membership-card', [
            'user'             => $user,
            'fullName'         => $fullName,
            'membershipNumber' => $membershipNumber,
            'city'             => $city,
            'specialty'        => $specialty,
            'joinDate'         => $joinDate,
            'cardUrl'          => $cardUrl,
            'logoDataUri'      => $logoDataUri,
            'avatarDataUri'    => $avatarDataUri,
            'qrDataUri'        => $qrDataUri,
        ], [], [
            'format'        => [125, 195],
            'margin_left'   => 6,
            'margin_right'  => 6,
            'margin_top'    => 6,
            'margin_bottom' => 6,
            'orientation'   => 'P',
        ]);

        $fileName = 'thamn-membership-card-' . $membershipNumber . '.pdf';
        $relativePath = 'membership-cards/' . $fileName;
        $binary = $pdf->output();

        Storage::disk('public')->put($relativePath, $binary);

        return [
            'relative_path' => $relativePath,
            'full_path'     => Storage::disk('public')->path($relativePath),
            'url'           => asset('storage/' . $relativePath),
            'filename'      => $fileName,
            'base64'        => base64_encode($binary),
            'card_url'      => $cardUrl,
        ];
    }

    /**
     * إرسال بطاقة العضوية (كملف PDF مرفق + رابط البطاقة التفاعلية) عبر الواتساب والبريد الإلكتروني
     */
    public function sendToExpert(User $user, ?string $loginLink = null, bool $isActivation = false): array
    {
        $pdfInfo = null;
        try {
            $pdfInfo = $this->generatePdf($user);
        } catch (\Throwable $e) {
            Log::error("MembershipCard PDF generation failed for expert #{$user->id}: " . $e->getMessage());
        }

        $cardUrl = $pdfInfo['card_url'] ?? route('experts.membership-card', $user->id);
        $sentChannels = [];

        // 1. إرسال عبر الواتساب (ملف البطاقة PDF + رسالة الترحيب/الروابط)
        if (!empty($user->phone)) {
            try {
                $whatsapp = app(WhatsAppService::class);

                if ($isActivation) {
                    $welcomeMsg = WhatsAppService::getTemplate('expert_approved');
                    if ($loginLink) {
                        $welcomeMsg .= WhatsAppService::formatActionLink('تسجيل الدخول لمنصة الخبراء', $loginLink, '🔐');
                    }
                    $welcomeMsg .= WhatsAppService::formatActionLink('استعراض وتحميل بطاقة العضوية', $cardUrl, '🪪');
                    $whatsapp->sendMessage($user->phone, $welcomeMsg);
                }

                $caption = "🪪 بطاقة عضويتك الرسمية كخبير متعاون في تطبيق ثمّن\n"
                    . "الاسم: {$user->first_name} {$user->last_name}\n"
                    . "رقم العضوية: #{$user->membership_number}";

                $docSent = false;
                if ($pdfInfo && !empty($pdfInfo['base64'])) {
                    $docSent = $whatsapp->sendDocument(
                        $user->phone,
                        $pdfInfo['base64'],
                        $pdfInfo['filename'],
                        $caption
                    );
                }

                // لو فشل إرسال الملف كـ document ولم نرسل رسالة تفعيل، نرسل رابط البطاقة كـ fallback
                if (!$docSent && !$isActivation) {
                    $fallbackMsg = $caption . WhatsAppService::formatActionLink('استعراض وتحميل بطاقة العضوية', $cardUrl, '🪪');
                    $whatsapp->sendMessage($user->phone, $fallbackMsg);
                }

                $sentChannels[] = 'واتساب';
            } catch (\Throwable $e) {
                Log::error("MembershipCard WhatsApp delivery failed for expert #{$user->id}: " . $e->getMessage());
            }
        }

        // 2. إرسال عبر البريد الإلكتروني (مع إرفاق ملف البطاقة PDF مباشرة)
        if (!empty($user->email)) {
            try {
                Mail::to($user->email)->send(new ExpertMembershipCardMail(
                    $user,
                    $cardUrl,
                    $pdfInfo['full_path'] ?? null,
                    $pdfInfo['filename'] ?? ('thamn-membership-card-' . ($user->membership_number ?: $user->id) . '.pdf'),
                    $loginLink,
                    $isActivation
                ));
                $sentChannels[] = 'البريد الإلكتروني';
            } catch (\Throwable $e) {
                Log::error("MembershipCard Email delivery failed for expert #{$user->id}: " . $e->getMessage());
            }
        }

        return [
            'channels' => $sentChannels,
            'pdf'      => $pdfInfo,
        ];
    }

    private function resolveAvatarDataUri(User $user): ?string
    {
        if (empty($user->image)) {
            return null;
        }

        $candidates = [
            public_path('uploads/users/' . $user->image),
            public_path('uploads/experts/' . $user->image),
            storage_path('app/public/' . $user->image),
            public_path($user->image),
        ];

        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $this->fileToDataUri($path);
            }
        }

        return null;
    }

    private function fileToDataUri(string $path): ?string
    {
        if (!is_file($path)) {
            return null;
        }

        $mime = @mime_content_type($path) ?: 'image/png';
        $data = @file_get_contents($path);
        if ($data === false) {
            return null;
        }

        return 'data:' . $mime . ';base64,' . base64_encode($data);
    }

    private function fetchQrDataUri(string $cardUrl): ?string
    {
        try {
            $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=200x200&margin=2&data=' . urlencode($cardUrl);
            $res = Http::timeout(6)->get($qrUrl);
            if ($res->successful() && strlen($res->body()) > 200) {
                return 'data:image/png;base64,' . base64_encode($res->body());
            }
        } catch (\Throwable $e) {
            Log::warning('MembershipCard QR fetch failed: ' . $e->getMessage());
        }

        return null;
    }
}
