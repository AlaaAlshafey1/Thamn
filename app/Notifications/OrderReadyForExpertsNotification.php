<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrderReadyForExpertsNotification extends Notification
{
    use Queueable;

    protected $order;

    public function __construct($order)
    {
        $this->order = $order;
    }

    public function via($notifiable): array
    {
        $channels = ['database', \App\Channels\WhatsAppChannel::class];
        if (!empty($notifiable->email)) {
            $channels[] = 'mail';
        }
        return $channels;
    }

    public function toMail($notifiable)
    {
        $orderUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'expert.auto-login',
            now()->addDays(7),
            ['user' => $notifiable->id, 'redirect' => route('orders.show', $this->order->id)]
        );

        $categoryName = $this->order->category?->name_ar ?? $this->order->category?->name_en ?? '';
        $itemField = method_exists($this->order, 'getItemFieldSummary') ? $this->order->getItemFieldSummary() : null;
        $catText = $categoryName ? " بقسم [{$categoryName}]" : '';
        $fieldLine = $itemField ? "\n🏷️ المجال / نوع السلعة: {$itemField}\n⚠️ يرجى استلام الطلب فقط إذا كان ضمن تخصصك الدقيق." : '';

        return (new MailMessage)
            ->subject("تطبيق ثمّن - طلب تثمين احترافي جديد رقم {$this->order->id}" . ($itemField ? " ({$itemField})" : ''))
            ->view('emails.system_notification', [
                'title'                => "طلب تثمين احترافي جديد رقم {$this->order->id}",
                'messageBody'          => "هلا بك خبير التثمين\nوصل طلب تثمين احترافي جديد{$catText} رقم {$this->order->id}{$fieldLine}\nوهو متاح الآن في منصة الخبراء في ثمّن.\nنرجو منك الدخول وتقييم الطلب في أسرع وقت.",
                'actionUrl'            => $orderUrl,
                'actionLabel'          => 'عرض الطلب واستلامه',
                'includeExpertJourney' => true,
            ]);
    }

    public function toDatabase($notifiable): array
    {
        $itemField = method_exists($this->order, 'getItemFieldSummary') ? $this->order->getItemFieldSummary() : null;
        $fieldText = $itemField ? " — المجال: {$itemField}" : '';

        return [
            'order_id' => $this->order->id,
            'user_id' => $this->order->user_id,
            'title' => 'هلا بك خبير ( التثمين ) 👋 طلب تثمين احترافي جديد',
            'message' => "هلا بك خبير ( التثمين ) 👋 وصل طلب تثمين احترافي جديد رقم {$this->order->id}{$fieldText} وهو متاح الآن في منصة الخبراء في ثمّن. نرجو منك الدخول وتقييم الطلب في أسرع وقت.",
            'type' => 'new_expert_order'
        ];
    }

    public function toWhatsApp($notifiable)
    {
        $categoryName = $this->order->category?->name_ar ?? $this->order->category?->name_en ?? '';
        $itemField = method_exists($this->order, 'getItemFieldSummary') ? $this->order->getItemFieldSummary() : null;
        $catText = $categoryName ? " بقسم [{$categoryName}]" : '';
        $fieldLine = $itemField ? "\n🏷️ المجال / نوع السلعة: {$itemField}\n⚠️ يرجى استلام الطلب فقط إذا كان ضمن تخصصك الدقيق." : '';

        return "تطبيق ثمّن 🔔\nهلا بك خبير ( التثمين ) 👋 وصل طلب تثمين احترافي جديد{$catText} رقم {$this->order->id}{$fieldLine}\nوهو متاح الآن في منصة الخبراء في ثمّن. نرجو منك الدخول وتقييم الطلب في أسرع وقت.";
    }
}
