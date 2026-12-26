@php
  $locale = app()->getLocale();
  $isRtl  = $locale === 'ar';
  $isLogin = !empty($isLogin);
  $emailTitle = $isLogin
      ? ($isRtl ? 'تسعدنا عودتك إلى تطبيق ثمّن' : 'Welcome back to Thamn App')
      : ($isRtl ? 'مرحباً بك في تطبيق ثمّن' : 'Welcome to Thamn App');
@endphp
@php $banner = 'welcome_banner.jpg'; @endphp
@php ob_start(); @endphp

  <h1 class="h1" style="margin:0 0 14px;font-size:22px;font-weight:800;color:#1A1A1A;line-height:1.4;">
    {{ $emailTitle }}
  </h1>

  <p style="margin:0 0 28px;font-size:14px;color:#666;line-height:1.85;">
    @if($isRtl)
      أهلاً <strong style="color:#1A1A1A;">{{ $user->first_name ?? '' }}</strong><br>
      @if($isLogin)
        تسعدنا عودتك إلى تطبيق <strong>ثمّن</strong> — التطبيق الأول للتثمين الاسترشادي للسلع المستعملة<br>
        حسابك جاهز الآن .. واصل رحلتك معنا
      @else
        يسعدنا انضمامك لتطبيق <strong>ثمّن</strong> — التطبيق الأول للتثمين الاسترشادي للسلع المستعملة<br>
        حسابك جاهز الآن .. ابدأ رحلتك معنا
      @endif
    @else
      Hi <strong style="color:#1A1A1A;">{{ $user->first_name ?? '' }}</strong>,<br>
      @if($isLogin)
        We are glad to have you back on <strong>Thamn App</strong> — the leading app for used goods valuation.<br>
        Your account is ready. Continue your journey with us
      @else
        Welcome to <strong>Thamn App</strong> — the leading app for used goods valuation.<br>
        Your account is ready. Start your journey with us
      @endif
    @endif
  </p>

  <a href="https://thmmn.net"
     style="display:inline-block;padding:14px 36px;background:#C1953E;color:#fff;
            font-size:15px;font-weight:700;border-radius:100px;text-decoration:none;">
    {{ $isRtl ? 'استكشف ثمّن' : 'Explore Thamn' }}
  </a>

@php $slot = ob_get_clean(); @endphp
@include('emails._layout', compact('banner','emailTitle','slot'))