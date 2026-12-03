<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;
use App\Models\Order;

class OrderAssignedToExpert extends Notification
{
    use Queueable;

    protected Order $order;

    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    public function via($notifiable)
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

        return (new MailMessage)
            ->subject("تطبيق ثمّن - طلب تثمين احترافي جديد رقم {$this->order->id}")
            ->view('emails.system_notification', [
                'title'                => "طلب تثمين احترافي جديد رقم {$this->order->id}",
                'messageBody'          => "هلا بك خبير التثمين\nوصل طلب تثمين احترافي جديد رقم {$this->order->id} وهو متاح الآن في منصة الخبراء في ثمّن.\nنرجو منك الدخول وتقييم الطلب في أسرع وقت.",
                'actionUrl'            => $orderUrl,
                'actionLabel'          => 'عرض الطلب وتقييمه',
                'includeExpertJourney' => true,
            ]);
    }

    public function toDatabase($notifiable)
    {
        return [
            'order_id' => $this->order->id,
            'title' => 'هلا بك خبير ( التثمين ) 👋 طلب تثمين احترافي جديد',
            'message' => "هلا بك خبير ( التثمين ) 👋 وصل طلب تثمين احترافي جديد رقم {$this->order->id} وهو متاح الآن في منصة الخبراء في ثمّن. نرجو منك الدخول وتقييم الطلب في أسرع وقت.",
            'user_id' => $this->order->user_id,
            'type' => 'new_expert_order',
        ];
    }

    public function toWhatsApp($notifiable)
    {
        return "تطبيق ثمّن 🔔\n" . "هلا بك خبير ( التثمين ) 👋 وصل طلب تثمين احترافي جديد رقم {$this->order->id} وهو متاح الآن في منصة الخبراء في ثمّن. نرجو منك الدخول وتقييم الطلب في أسرع وقت.";
    }
}
