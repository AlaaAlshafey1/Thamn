<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class WelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public User $user;
    public string $title;
    public bool $isLogin;

    public function __construct(User $user, $title = 'مرحباً بك في تطبيق ثمّن', bool $isLogin = false)
    {
        $this->user = $user;
        $this->title = $title;
        $this->isLogin = $isLogin;
    }

    public function build()
    {
        return $this->subject($this->title)
            ->view('emails.welcome');
    }
}
