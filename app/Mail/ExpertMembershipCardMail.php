<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ExpertMembershipCardMail extends Mailable
{
    use Queueable, SerializesModels;

    public User $user;
    public string $cardUrl;
    public ?string $pdfFullPath;
    public string $pdfFileName;
    public ?string $loginLink;
    public bool $isActivation;
    public ?string $imageFullPath;
    public string $imageFileName;

    public function __construct(
        User $user,
        string $cardUrl,
        ?string $pdfFullPath = null,
        string $pdfFileName = 'membership-card.pdf',
        ?string $loginLink = null,
        bool $isActivation = false,
        ?string $imageFullPath = null,
        string $imageFileName = 'membership-card.png'
    ) {
        $this->user = $user;
        $this->cardUrl = $cardUrl;
        $this->pdfFullPath = $pdfFullPath;
        $this->pdfFileName = $pdfFileName;
        $this->loginLink = $loginLink;
        $this->isActivation = $isActivation;
        $this->imageFullPath = $imageFullPath;
        $this->imageFileName = $imageFileName;
    }

    public function envelope(): Envelope
    {
        $subject = $this->isActivation
            ? 'تم تفعيل حسابك كخبير وإصدار بطاقة العضوية — ثمّن'
            : 'بطاقة عضويتك الرسمية كخبير في تطبيق ثمّن';

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $fullName = trim(($this->user->first_name ?? '') . ' ' . ($this->user->last_name ?? ''));
        $membershipNumber = $this->user->membership_number ?: str_pad((string) $this->user->id, 6, '0', STR_PAD_LEFT);

        if ($this->isActivation) {
            $title = 'تم تفعيل حسابك كخبير وإصدار بطاقة العضوية';
            $body = "مرحباً بك {$fullName}\n\n"
                . "يسعدنا إبلاغك بتفعيل حسابك بنجاح كخبير متعاون في تطبيق ثمّن، ويمكنك الآن الدخول واستلام طلبات التثمين.\n"
                . "رقم العضوية الخاص بك: #{$membershipNumber}\n\n"
                . "مرفق مع هذه الرسالة ملف بطاقة العضوية الرسمية الخاصة بك (PDF)، كما يمكنك استعراضها أو تحميلها كصورة عالية الدقة عبر الزر أدناه.";
            if ($this->loginLink) {
                $body .= "\n\nرابط الدخول المباشر لبوابة الخبراء في تطبيق ثمّن:\n{$this->loginLink}";
            }
        } else {
            $title = 'بطاقة عضويتك الرسمية في ثمّن';
            $body = "مرحباً بك {$fullName}\n\n"
                . "مرفق مع هذه الرسالة بطاقة عضويتك الرقمية الرسمية كخبير متعاون في تطبيق ثمّن (PDF).\n"
                . "رقم العضوية: #{$membershipNumber}\n\n"
                . "يمكنك أيضاً استعراض البطاقة وتصديرها كصورة PNG في أي وقت عبر الزر أدناه.";
        }

        return new Content(
            view: 'emails.system_notification',
            with: [
                'title'       => $title,
                'messageBody' => $body,
                'actionUrl'   => $this->cardUrl,
                'actionLabel' => 'عرض وتحميل بطاقة العضوية',
            ],
        );
    }

    public function attachments(): array
    {
        $files = [];

        if ($this->imageFullPath && is_file($this->imageFullPath)) {
            $files[] = Attachment::fromPath($this->imageFullPath)
                ->as($this->imageFileName)
                ->withMime('image/png');
        }

        if ($this->pdfFullPath && is_file($this->pdfFullPath)) {
            $files[] = Attachment::fromPath($this->pdfFullPath)
                ->as($this->pdfFileName)
                ->withMime('application/pdf');
        }

        return $files;
    }
}
