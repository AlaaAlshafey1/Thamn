<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use App\Models\Order;

class OrderAcceptedByExpertNotification extends Notification
{
    use Queueable;

    protected Order $order;

    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    public function via($notifiable)
    {
        return ['database', \App\Channels\WhatsAppChannel::class];
    }

    public function toDatabase($notifiable)
    {
        return [
            'order_id' => $this->order->id,
            'title' => 'جاري العمل على طلبك',
            'message' => "جاري العمل على طلبك رقم {$this->order->id}، وراح يوصلك الرد خلال ٢٤ ساعة كحد أقصى.",
        ];
    }

    public function toWhatsApp($notifiable)
    {
        return "تطبيق ثمّن 🔔\n" . "جاري العمل على طلبك رقم {$this->order->id}، وراح يوصلك الرد خلال ٢٤ ساعة كحد أقصى.";
    }
}