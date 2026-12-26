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
     * توليد بطاقة العضوية كصورة PNG عالية الدقة (900x1400) مطابقة تماماً لتصميم الداشبورد والمرجع
     */
    public function generateImage(User $user): array
    {
        if (empty($user->membership_number)) {
            $user->update(['membership_number' => User::generateMembershipNumber()]);
        }

        $user->loadMissing(['category', 'declaration']);

        $fullName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: 'خبير ثمّن';
        $membershipNumber = (string) ($user->membership_number ?: str_pad((string) $user->id, 6, '0', STR_PAD_LEFT));
        $city = trim((string) ($user->city ?: ($user->declaration?->city ?: 'المملكة العربية السعودية')));
        $specialty = trim((string) ($user->category?->name_ar ?? $user->category?->name_en ?? ($user->expertise ?: 'عام')));
        $joinDate = $user->created_at ? $user->created_at->format('d/m/Y') : now()->format('d/m/Y');
        $cardUrl = route('experts.membership-card', $user->id);

        $fontBold = $this->resolveFont('IBMPlexSansArabic-Bold.ttf', true);
        $fontReg  = $this->resolveFont('IBMPlexSansArabic-Regular.ttf', false);
        $faSolid  = realpath(public_path('assets/plugins/fontawesome-free/webfonts/fa-solid-900.ttf')) ?: '';

        $W = 900;
        $H = 1400;
        $im = imagecreatetruecolor($W, $H);
        imagealphablending($im, true);
        imagesavealpha($im, true);

        // 1. خلفية معدنية ناعمة (Radial Gradient مطابقة للتصميم المرجعي)
        $cx = $W * 0.50;
        $cy = $H * 0.28;
        $maxDist = sqrt(($W * 0.65) ** 2 + ($H * 0.78) ** 2);
        for ($y = 0; $y < $H; $y++) {
            for ($x = 0; $x < $W; $x += 2) {
                $d = min(1.0, sqrt(($x - $cx) ** 2 + ($y - $cy) ** 2) / $maxDist);
                $r = (int) round(255 - $d * 42);
                $g = (int) round(255 - $d * 36);
                $b = (int) round(255 - $d * 25);
                $col = imagecolorallocate($im, $r, $g, $b);
                imagesetpixel($im, $x, $y, $col);
                if ($x + 1 < $W) {
                    imagesetpixel($im, $x + 1, $y, $col);
                }
            }
        }

        // ألوان أساسية
        $white       = imagecolorallocate($im, 255, 255, 255);
        $darkText    = imagecolorallocate($im, 26, 30, 41);
        $mutedText   = imagecolorallocate($im, 85, 95, 112);
        $blueName    = imagecolorallocate($im, 14, 99, 168);
        $orangeMain  = imagecolorallocate($im, 249, 115, 22);
        $orangeDark  = imagecolorallocate($im, 234, 88, 12);
        $orangeLight = imagecolorallocate($im, 255, 148, 38);
        $pillBg      = imagecolorallocate($im, 252, 253, 255);
        $cardBorder  = imagecolorallocate($im, 230, 235, 242);
        $darkPill    = imagecolorallocate($im, 17, 24, 39);
        $shadow1     = imagecolorallocatealpha($im, 15, 23, 42, 112);
        $shadow2     = imagecolorallocatealpha($im, 15, 23, 42, 118);

        // 2. شعار ثمّن أعلى اليسار
        $logoPath = public_path('assets/img/Logo-black.png');
        if (is_file($logoPath)) {
            $logo = @imagecreatefromstring((string) file_get_contents($logoPath));
            if ($logo) {
                $lw = imagesx($logo);
                $lh = imagesy($logo);
                $targetW = 108;
                $targetH = (int) round($lh * ($targetW / max(1, $lw)));
                imagecopyresampled($im, $logo, 52, 46, 0, 0, $targetW, $targetH, $lw, $lh);
                imagedestroy($logo);
            }
        }

        // 3. العنوان العلوي: —— Thmmn.net —— + تطبيق التثمين للسلع المستخدمة
        $this->drawCenteredText($im, 'Thmmn.net', $fontBold, 34, $W / 2, 138, $darkText, false);
        // خطان برتقاليان يمين ويسار Thmmn.net
        $this->drawRoundedRect($im, 255, 122, 325, 128, 3, $orangeMain);
        $this->drawRoundedRect($im, 575, 122, 645, 128, 3, $orangeMain);

        $this->drawCenteredText($im, 'تطبيق التثمين للسلع المستخدمة', $fontBold, 28, $W / 2, 196, $darkText, true);

        // 4. دائرة الصورة الشخصية + حلقة برتقالية متدرجة + ظل ناعم
        $avatarCx = (int) ($W / 2);
        $avatarCy = 392;
        $outerR   = 152;
        $innerR   = 136;

        // ظل ناعم تحت الدائرة
        for ($s = 12; $s >= 1; $s--) {
            $a = (int) (118 + $s * 0.6);
            $sc = imagecolorallocatealpha($im, 15, 23, 42, min(127, $a));
            imagefilledellipse($im, $avatarCx, $avatarCy + 8, ($outerR + $s) * 2, ($outerR + $s) * 2, $sc);
        }
        // الحلقة البرتقالية الخارجية
        imagefilledellipse($im, $avatarCx, $avatarCy, $outerR * 2, $outerR * 2, $orangeMain);
        // إطار أبيض داخلي
        imagefilledellipse($im, $avatarCx, $avatarCy, ($innerR + 7) * 2, ($innerR + 7) * 2, $white);

        // قص الصورة الشخصية بشكل دائري حقيقي (أو الشعار الافتراضي)
        $avatarPath = $this->resolveAvatarPath($user);
        $isCustom   = $avatarPath !== null;
        $srcPath    = $avatarPath ?: $logoPath;
        if ($srcPath && is_file($srcPath)) {
            $srcImg = @imagecreatefromstring((string) file_get_contents($srcPath));
            if ($srcImg) {
                $this->drawCircularImage($im, $srcImg, $avatarCx, $avatarCy, $innerR, $isCustom);
                imagedestroy($srcImg);
            }
        }

        // شارة التوثيق البرتقالية بعلامة صح (أسفل يسار الدائرة)
        $sealCx = $avatarCx - 102;
        $sealCy = $avatarCy + 106;
        // شريطا الوسام السفليان
        imagefilledpolygon($im, [$sealCx - 18, $sealCy + 14, $sealCx - 28, $sealCy + 62, $sealCx - 4, $sealCy + 48, $sealCx + 2, $sealCy + 20], 4, $orangeDark);
        imagefilledpolygon($im, [$sealCx + 18, $sealCy + 14, $sealCx + 28, $sealCy + 62, $sealCx + 4, $sealCy + 48, $sealCx - 2, $sealCy + 20], 4, $orangeMain);
        // الدائرة البرتقالية للوسام
        imagefilledellipse($im, $sealCx, $sealCy, 86, 86, $white);
        imagefilledellipse($im, $sealCx, $sealCy, 76, 76, $orangeMain);
        imagefilledellipse($im, $sealCx, $sealCy - 3, 66, 66, $orangeLight);
        // علامة الصح البيضاء السميكة
        $this->drawThickLine($im, $sealCx - 16, $sealCy + 2, $sealCx - 4, $sealCy + 14, 7, $white);
        $this->drawThickLine($im, $sealCx - 4, $sealCy + 14, $sealCx + 18, $sealCy - 12, 7, $white);

        // 5. كبسولة "خبير متعاون" البرتقالية الدائرية
        $this->drawShadowedRoundedRect($im, 240, 578, 660, 652, 37, $orangeMain, $shadow1);
        $this->drawCenteredText($im, 'خبير متعاون', $fontBold, 34, $W / 2, 628, $white, true);

        // 6. كبسولة اسم الخبير البيضاء
        $this->drawShadowedRoundedRect($im, 125, 676, 775, 764, 44, $pillBg, $shadow1);
        $nameSize = mb_strlen($fullName) > 22 ? 32 : 40;
        $this->drawCenteredText($im, $fullName, $fontBold, $nameSize, $W / 2, 735, $blueName, true);

        // 7. سطر "—— خبير متعاون مع التطبيق ——"
        $this->drawRoundedRect($im, 150, 800, 275, 805, 2, $orangeMain);
        $this->drawRoundedRect($im, 625, 800, 750, 805, 2, $orangeMain);
        $this->drawCenteredText($im, 'خبير متعاون مع التطبيق', $fontBold, 24, $W / 2, 812, $darkText, true);

        // 8. شبكة البطاقات الـ 4 (2×2) مع الأيقونات البرتقالية
        $cards = [
            // صف 1: يمين = رقم العضوية، يسار = المدينة
            ['x1' => 468, 'y1' => 850, 'x2' => 842, 'y2' => 968, 'label' => 'رقم العضوية', 'value' => $membershipNumber, 'arabicValue' => false, 'icon' => "\u{F2C2}"],
            ['x1' => 58,  'y1' => 850, 'x2' => 432, 'y2' => 968, 'label' => 'المدينة',       'value' => $city,             'arabicValue' => true,  'icon' => "\u{F3C5}"],
            // صف 2: يمين = التخصص، يسار = تاريخ الانضمام
            ['x1' => 468, 'y1' => 992, 'x2' => 842, 'y2' => 1110, 'label' => 'التخصص',      'value' => $specialty,        'arabicValue' => true,  'icon' => "\u{F5FD}"],
            ['x1' => 58,  'y1' => 992, 'x2' => 432, 'y2' => 1110, 'label' => 'تاريخ الانضمام', 'value' => $joinDate,      'arabicValue' => false, 'icon' => "\u{F073}"],
        ];

        foreach ($cards as $c) {
            $this->drawShadowedRoundedRect($im, $c['x1'], $c['y1'], $c['x2'], $c['y2'], 22, $white, $shadow2);
            imagerectangle($im, $c['x1'] + 18, $c['y1'], $c['x2'] - 18, $c['y1'], $cardBorder);

            // مربع الأيقونة البرتقالي على اليمين داخل البطاقة
            $ix1 = $c['x2'] - 88;
            $iy1 = $c['y1'] + 22;
            $ix2 = $c['x2'] - 16;
            $iy2 = $c['y1'] + 94;
            $this->drawRoundedRect($im, $ix1, $iy1, $ix2, $iy2, 16, $orangeMain);

            if (is_file($faSolid)) {
                $this->drawCenteredText($im, $c['icon'], $faSolid, 26, ($ix1 + $ix2) / 2, ($iy1 + $iy2) / 2 + 12, $white, false);
            }

            // النصوص محاذاة لليمين بجانب الأيقونة
            $textRightX = $ix1 - 18;
            $this->drawRightAlignedText($im, $c['label'], $fontReg, 20, $textRightX, $c['y1'] + 48, $mutedText, true);

            $valStr = mb_strlen($c['value']) > 18 ? mb_substr($c['value'], 0, 17) . '…' : $c['value'];
            $valSize = mb_strlen($valStr) > 13 ? 21 : 25;
            $this->drawRightAlignedText($im, $valStr, $fontBold, $valSize, $textRightX, $c['y1'] + 88, $darkText, $c['arabicValue']);
        }

        // 9. الجزء السفلي: رمز QR (يسار) + النص التوضيحي (وسط) + شارة ثمّن والمتاجر (يمين)
        // 9a. QR Code يسار مع 4 زوايا برتقالية
        $qrBoxX = 88;
        $qrBoxY = 1148;
        $qrBoxS = 166;
        $this->drawShadowedRoundedRect($im, $qrBoxX, $qrBoxY, $qrBoxX + $qrBoxS, $qrBoxY + $qrBoxS, 16, $white, $shadow2);

        // 4 زوايا برتقالية حول الـ QR
        $bLen = 30;
        $bThk = 6;
        // أعلى يسار
        $this->drawRoundedRect($im, $qrBoxX - 6, $qrBoxY - 6, $qrBoxX + $bLen, $qrBoxY - 6 + $bThk, 3, $orangeMain);
        $this->drawRoundedRect($im, $qrBoxX - 6, $qrBoxY - 6, $qrBoxX - 6 + $bThk, $qrBoxY + $bLen, 3, $orangeMain);
        // أعلى يمين
        $this->drawRoundedRect($im, $qrBoxX + $qrBoxS - $bLen, $qrBoxY - 6, $qrBoxX + $qrBoxS + 6, $qrBoxY - 6 + $bThk, 3, $orangeMain);
        $this->drawRoundedRect($im, $qrBoxX + $qrBoxS + 6 - $bThk, $qrBoxY - 6, $qrBoxX + $qrBoxS + 6, $qrBoxY + $bLen, 3, $orangeMain);
        // أسفل يسار
        $this->drawRoundedRect($im, $qrBoxX - 6, $qrBoxY + $qrBoxS + 6 - $bThk, $qrBoxX + $bLen, $qrBoxY + $qrBoxS + 6, 3, $orangeMain);
        $this->drawRoundedRect($im, $qrBoxX - 6, $qrBoxY + $qrBoxS - $bLen, $qrBoxX - 6 + $bThk, $qrBoxY + $qrBoxS + 6, 3, $orangeMain);
        // أسفل يمين
        $this->drawRoundedRect($im, $qrBoxX + $qrBoxS - $bLen, $qrBoxY + $qrBoxS + 6 - $bThk, $qrBoxX + $qrBoxS + 6, $qrBoxY + $qrBoxS + 6, 3, $orangeMain);
        $this->drawRoundedRect($im, $qrBoxX + $qrBoxS + 6 - $bThk, $qrBoxY + $qrBoxS - $bLen, $qrBoxX + $qrBoxS + 6, $qrBoxY + $qrBoxS + 6, 3, $orangeMain);

        $qrBinary = $this->fetchQrBinary($cardUrl);
        if ($qrBinary) {
            $qrImg = @imagecreatefromstring($qrBinary);
            if ($qrImg) {
                imagecopyresampled($im, $qrImg, $qrBoxX + 12, $qrBoxY + 12, 0, 0, $qrBoxS - 24, $qrBoxS - 24, imagesx($qrImg), imagesy($qrImg));
                imagedestroy($qrImg);
            }
        }

        // نص الصلاحية أسفل الـ QR
        $this->drawCenteredText($im, 'صالحة لمدة عام', $fontBold, 16, $qrBoxX + ($qrBoxS / 2), 1348, $darkText, true);
        $this->drawCenteredText($im, 'تخضع لسياسة الشروط والأحكام', $fontReg, 15, $qrBoxX + ($qrBoxS / 2), 1374, $mutedText, true);

        // 9b. النص الأوسط مع فاصل برتقالي عمودي
        $this->drawRoundedRect($im, 318, 1192, 323, 1280, 2, $orangeMain);
        $this->drawRightAlignedText($im, 'لزيارة صفحتك :', $fontBold, 23, 565, 1226, $darkText, true);
        $this->drawRightAlignedText($im, 'عبر رمز الاستجابة السريعة', $fontReg, 19, 565, 1264, $mutedText, true);

        // 9c. شارة ثمّن البرتقالية + أزرار App Store و Google Play يميناً
        $tagX1 = 684;
        $tagY1 = 1146;
        $tagX2 = 772;
        $tagY2 = 1254;
        $this->drawShadowedRoundedRect($im, $tagX1, $tagY1, $tagX2, $tagY2, 22, $orangeMain, $shadow1);
        imagefilledellipse($im, ($tagX1 + $tagX2) / 2, $tagY1 + 22, 16, 16, $white);
        $this->drawThickLine($im, $tagX1 + 22, $tagY1 + 66, $tagX1 + 38, $tagY1 + 82, 7, $white);
        $this->drawThickLine($im, $tagX1 + 38, $tagY1 + 82, $tagX1 + 66, $tagY1 + 48, 7, $white);

        // أزرار المتاجر
        $this->drawRoundedRect($im, 608, 1282, 722, 1322, 8, $darkPill);
        $this->drawCenteredText($im, 'Google Play', $fontBold, 13, 665, 1307, $white, false);

        $this->drawRoundedRect($im, 732, 1282, 846, 1322, 8, $darkPill);
        $this->drawCenteredText($im, 'App Store', $fontBold, 13, 789, 1307, $white, false);

        // حفظ الصورة
        ob_start();
        imagepng($im, null, 6);
        $binary = ob_get_clean();
        imagedestroy($im);

        $fileName     = 'thamn-membership-card-' . $membershipNumber . '.png';
        $relativePath = 'membership-cards/' . $fileName;
        Storage::disk('public')->put($relativePath, $binary);

        return [
            'relative_path' => $relativePath,
            'full_path'     => Storage::disk('public')->path($relativePath),
            'url'           => asset('storage/' . $relativePath),
            'filename'      => $fileName,
            'base64'        => base64_encode($binary),
            'card_url'      => $cardUrl,
            'data_uri'      => 'data:image/png;base64,' . base64_encode($binary),
        ];
    }

    /**
     * توليد ملف PDF لبطاقة عضوية الخبير متضمناً نفس التصميم الدقيق للصورة
     */
    public function generatePdf(User $user): array
    {
        $imgInfo = $this->generateImage($user);
        $membershipNumber = (string) ($user->membership_number ?: str_pad((string) $user->id, 6, '0', STR_PAD_LEFT));

        $pdf = LaravelMpdf::loadView('pdf.membership-card', [
            'fullName'    => trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: 'خبير ثمّن',
            'cardDataUri' => $imgInfo['data_uri'],
        ], [], [
            'format'        => [125, 195],
            'margin_left'   => 0,
            'margin_right'  => 0,
            'margin_top'    => 0,
            'margin_bottom' => 0,
            'orientation'   => 'P',
        ]);

        $fileName     = 'thamn-membership-card-' . $membershipNumber . '.pdf';
        $relativePath = 'membership-cards/' . $fileName;
        $binary       = $pdf->output();

        Storage::disk('public')->put($relativePath, $binary);

        return [
            'relative_path' => $relativePath,
            'full_path'     => Storage::disk('public')->path($relativePath),
            'url'           => asset('storage/' . $relativePath),
            'filename'      => $fileName,
            'base64'        => base64_encode($binary),
            'card_url'      => $imgInfo['card_url'],
            'image'         => $imgInfo,
        ];
    }

    /**
     * إرسال بطاقة العضوية (كصورة PNG مطابقة للداشبورد على الواتساب + مرفق PNG و PDF في البريد الإلكتروني)
     */
    public function sendToExpert(User $user, ?string $loginLink = null, bool $isActivation = false): array
    {
        $imgInfo = null;
        $pdfInfo = null;

        try {
            $pdfInfo = $this->generatePdf($user);
            $imgInfo = $pdfInfo['image'] ?? null;
        } catch (\Throwable $e) {
            Log::error("MembershipCard PDF generation failed for expert #{$user->id}: " . $e->getMessage());
            try {
                $imgInfo = $this->generateImage($user);
            } catch (\Throwable $eImg) {
                Log::error("MembershipCard PNG generation failed for expert #{$user->id}: " . $eImg->getMessage());
            }
        }

        $cardUrl = $imgInfo['card_url'] ?? $pdfInfo['card_url'] ?? route('experts.membership-card', $user->id);
        $sentChannels = [];

        // 1. إرسال عبر الواتساب: رسالة التفعيل/الروابط + صورة البطاقة PNG مباشرة
        if (!empty($user->phone)) {
            try {
                $whatsapp = app(WhatsAppService::class);

                if ($isActivation) {
                    $welcomeMsg = WhatsAppService::getTemplate('expert_approved');
                    if ($loginLink) {
                        $welcomeMsg .= WhatsAppService::formatActionLink('تسجيل الدخول لبوابة الخبراء في تطبيق ثمّن', $loginLink, '🔐');
                    }
                    $welcomeMsg .= WhatsAppService::formatActionLink('استعراض وتحميل بطاقة العضوية', $cardUrl, '🪪');
                    $whatsapp->sendMessage($user->phone, $welcomeMsg);
                }

                $caption = "🪪 بطاقة عضويتك الرسمية كخبير متعاون في تطبيق ثمّن\n"
                    . "الاسم: {$user->first_name} {$user->last_name}\n"
                    . "رقم العضوية: #{$user->membership_number}";

                $mediaSent = false;
                if ($imgInfo && !empty($imgInfo['base64'])) {
                    $mediaSent = $whatsapp->sendImage($user->phone, $imgInfo['base64'], $caption);
                }

                if (!$mediaSent && $pdfInfo && !empty($pdfInfo['base64'])) {
                    $mediaSent = $whatsapp->sendDocument($user->phone, $pdfInfo['base64'], $pdfInfo['filename'], $caption);
                }

                if (!$mediaSent && !$isActivation) {
                    $fallbackMsg = $caption . WhatsAppService::formatActionLink('استعراض وتحميل بطاقة العضوية', $cardUrl, '🪪');
                    $whatsapp->sendMessage($user->phone, $fallbackMsg);
                }

                $sentChannels[] = 'واتساب';
            } catch (\Throwable $e) {
                Log::error("MembershipCard WhatsApp delivery failed for expert #{$user->id}: " . $e->getMessage());
            }
        }

        // 2. إرسال عبر البريد الإلكتروني (مرفق صورة PNG + ملف PDF)
        if (!empty($user->email)) {
            try {
                Mail::to($user->email)->send(new ExpertMembershipCardMail(
                    $user,
                    $cardUrl,
                    $pdfInfo['full_path'] ?? null,
                    $pdfInfo['filename'] ?? ('thamn-membership-card-' . ($user->membership_number ?: $user->id) . '.pdf'),
                    $loginLink,
                    $isActivation,
                    $imgInfo['full_path'] ?? null,
                    $imgInfo['filename'] ?? ('thamn-membership-card-' . ($user->membership_number ?: $user->id) . '.png')
                ));
                $sentChannels[] = 'البريد الإلكتروني';
            } catch (\Throwable $e) {
                Log::error("MembershipCard Email delivery failed for expert #{$user->id}: " . $e->getMessage());
            }
        }

        return [
            'channels' => $sentChannels,
            'image'    => $imgInfo,
            'pdf'      => $pdfInfo,
        ];
    }

    private function resolveFont(string $preferred, bool $bold = true): string
    {
        $candidates = [
            base_path('resources/fonts/' . $preferred),
            base_path('resources/fonts/' . ($bold ? 'IBMPlexSansArabic-Bold.ttf' : 'IBMPlexSansArabic-Regular.ttf')),
            base_path('resources/fonts/' . ($bold ? 'Tajawal-Bold.ttf' : 'Tajawal-Regular.ttf')),
            base_path('vendor/mpdf/mpdf/ttfonts/' . ($bold ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf')),
            base_path('vendor/mpdf/mpdf/ttfonts/DejaVuSans.ttf'),
        ];

        foreach ($candidates as $path) {
            $real = realpath($path);
            if ($real && is_file($real) && @imagettfbbox(16, 0, $real, 'A') !== false) {
                return $real;
            }
        }

        return realpath(base_path('vendor/mpdf/mpdf/ttfonts/DejaVuSans.ttf')) ?: base_path('vendor/mpdf/mpdf/ttfonts/DejaVuSans.ttf');
    }

    private function resolveAvatarPath(User $user): ?string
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
                return $path;
            }
        }

        return null;
    }

    private function fetchQrBinary(string $cardUrl): ?string
    {
        try {
            $qrUrl = 'https://api.qrserver.com/v1/create-qr-code/?size=240x240&margin=2&data=' . urlencode($cardUrl);
            $res = Http::timeout(6)->get($qrUrl);
            if ($res->successful() && strlen($res->body()) > 200) {
                return $res->body();
            }
        } catch (\Throwable $e) {
            Log::warning('MembershipCard QR fetch failed: ' . $e->getMessage());
        }

        return null;
    }

    private function drawCircularImage($dst, $src, int $cx, int $cy, int $radius, bool $cover): void
    {
        $d = $radius * 2;
        $tmp = imagecreatetruecolor($d, $d);
        imagealphablending($tmp, true);
        imagesavealpha($tmp, true);
        $white = imagecolorallocate($tmp, 255, 255, 255);
        imagefill($tmp, 0, 0, $white);

        $sw = imagesx($src);
        $sh = imagesy($src);

        if ($cover) {
            $side = min($sw, $sh);
            $sx = (int) (($sw - $side) / 2);
            $sy = (int) (($sh - $side) / 2);
            imagecopyresampled($tmp, $src, 0, 0, $sx, $sy, $d, $d, $side, $side);
        } else {
            // Contain-padded logo inside circle
            $pad = (int) round($d * 0.20);
            $box = $d - $pad * 2;
            $scale = min($box / max(1, $sw), $box / max(1, $sh));
            $nw = (int) round($sw * $scale);
            $nh = (int) round($sh * $scale);
            $dx = (int) (($d - $nw) / 2);
            $dy = (int) (($d - $nh) / 2);
            imagecopyresampled($tmp, $src, $dx, $dy, 0, 0, $nw, $nh, $sw, $sh);
        }

        $r2 = $radius * $radius;
        for ($y = 0; $y < $d; $y++) {
            $dy = $y - $radius;
            for ($x = 0; $x < $d; $x++) {
                $dx = $x - $radius;
                if ($dx * $dx + $dy * $dy <= $r2) {
                    $rgb = imagecolorat($tmp, $x, $y);
                    imagesetpixel($dst, $cx - $radius + $x, $cy - $radius + $y, $rgb);
                }
            }
        }

        imagedestroy($tmp);
    }

    private function drawRoundedRect($im, int $x1, int $y1, int $x2, int $y2, int $r, int $color): void
    {
        $r = min($r, (int) (($x2 - $x1) / 2), (int) (($y2 - $y1) / 2));
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        imagefilledellipse($im, $x1 + $r, $y1 + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x2 - $r, $y1 + $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x1 + $r, $y2 - $r, $r * 2, $r * 2, $color);
        imagefilledellipse($im, $x2 - $r, $y2 - $r, $r * 2, $r * 2, $color);
    }

    private function drawShadowedRoundedRect($im, int $x1, int $y1, int $x2, int $y2, int $r, int $color, int $shadowColor): void
    {
        $this->drawRoundedRect($im, $x1, $y1 + 6, $x2, $y2 + 8, $r, $shadowColor);
        $this->drawRoundedRect($im, $x1, $y1, $x2, $y2, $r, $color);
    }

    private function drawThickLine($im, int $x1, int $y1, int $x2, int $y2, int $thickness, int $color): void
    {
        imagesetthickness($im, $thickness);
        imageline($im, $x1, $y1, $x2, $y2, $color);
        imagesetthickness($im, 1);
        imagefilledellipse($im, $x1, $y1, $thickness, $thickness, $color);
        imagefilledellipse($im, $x2, $y2, $thickness, $thickness, $color);
    }

    private function drawCenteredText($im, string $text, string $font, float $size, float $centerX, float $baselineY, int $color, bool $isArabic): void
    {
        $rendered = $isArabic ? ArabicShaper::shape($text) : $text;
        $bbox = imagettfbbox($size, 0, $font, $rendered);
        $textW = abs($bbox[2] - $bbox[0]);
        $x = (int) round($centerX - ($textW / 2));
        imagettftext($im, $size, 0, $x, (int) round($baselineY), $color, $font, $rendered);
    }

    private function drawRightAlignedText($im, string $text, string $font, float $size, float $rightX, float $baselineY, int $color, bool $isArabic): void
    {
        $rendered = $isArabic ? ArabicShaper::shape($text) : $text;
        $bbox = imagettfbbox($size, 0, $font, $rendered);
        $textW = abs($bbox[2] - $bbox[0]);
        $x = (int) round($rightX - $textW);
        imagettftext($im, $size, 0, $x, (int) round($baselineY), $color, $font, $rendered);
    }
}
