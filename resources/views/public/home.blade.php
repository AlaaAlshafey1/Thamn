<!DOCTYPE html>
<html lang="ar" dir="rtl">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ثمّن ( التثمين الاسترشادي للممتلكات والسلع المستعملة )</title>
    <meta name="description" content="ثمّن ( التثمين الاسترشادي للممتلكات والسلع المستعملة )">
    <link rel="icon" type="image/png" href="{{ asset('assets/img/Logo-black.png') }}">
    <meta property="og:title" content="ثمّن ( التثمين الاسترشادي للممتلكات والسلع المستعملة )">
    <meta property="og:description" content="ثمّن ( التثمين الاسترشادي للممتلكات والسلع المستعملة )">
    <meta property="og:image" content="{{ asset('assets/img/Logo-black.png') }}">
    <meta name="twitter:card" content="summary_large_image">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@300;400;500;600;700&family=Outfit:wght@400;600;800&display=swap"
        rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Reliable animations - Content is ALWAYS visible by default so page is NEVER blank */
        [data-aos] {
            opacity: 1;
            transform: none;
            transition: opacity 0.6s cubic-bezier(0.16, 1, 0.3, 1), transform 0.6s cubic-bezier(0.16, 1, 0.3, 1);
        }

        /* Hero Entrance Keyframes - Appears instantly and smoothly on first render */
        .hero-text {
            animation: heroFadeIn 0.8s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        .hero-visual {
            animation: heroZoomIn 0.9s cubic-bezier(0.16, 1, 0.3, 1) 0.1s both;
        }

        @keyframes heroFadeIn {
            from {
                opacity: 0;
                transform: translateY(25px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes heroZoomIn {
            from {
                opacity: 0;
                transform: scale(0.92);
            }
            to {
                opacity: 1;
                transform: scale(1);
            }
        }

        /* Smooth scroll reveal for sections below the fold when JS is active */
        .js-scroll-ready [data-aos]:not(#hero [data-aos]) {
            opacity: 0;
            transform: translateY(25px);
        }

        .js-scroll-ready [data-aos="zoom-in"]:not(#hero [data-aos]),
        .js-scroll-ready [data-aos="zoom-out"] {
            transform: scale(0.94);
        }

        .js-scroll-ready [data-aos="fade-right"] {
            transform: translateX(25px);
        }

        .js-scroll-ready [data-aos].aos-animate {
            opacity: 1 !important;
            transform: translate(0) scale(1) !important;
        }

        *,
        *::before,
        *::after {
            margin: 0;
            padding: 0;
            box-sizing: border-box
        }

        :root {
            --bg: #FFFFFF;
            --bg-alt: #F9F9FB;
            --primary: #1A1A1A;
            --secondary: #555555;
            --gold: #C1953E;
            --gold-light: #D4AF37;
            --gold-soft: rgba(193, 149, 62, 0.1);
            --text-main: #1A1A1A;
            --text-muted: #666666;
            --border: rgba(0, 0, 0, 0.06);
            --shadow-sm: 0 2px 4px rgba(0, 0, 0, 0.05);
            --shadow-md: 0 10px 30px rgba(0, 0, 0, 0.08);
            --shadow-lg: 0 20px 50px rgba(0, 0, 0, 0.12);
        }

        html {
            scroll-behavior: smooth;
            overflow-x: hidden;
        }

        body {
            background: var(--bg);
            color: var(--text-main);
            font-family: 'IBM Plex Sans Arabic', sans-serif;
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Custom Selection */
        ::selection {
            background: var(--gold);
            color: white;
        }

        /* NAV */
        nav {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 1000;
            padding: 1rem 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border);
            transition: all 0.4s ease;
        }

        nav.scrolled {
            padding: 0.7rem 5%;
            box-shadow: var(--shadow-md);
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            text-decoration: none;
            color: inherit;
        }

        .logo img {
            height: 45px;
            transition: transform 0.3s;
        }

        .logo:hover img {
            transform: scale(1.05);
        }

        .logo span {
            color: var(--primary);
            font-family: 'IBM Plex Sans Arabic', sans-serif;
            font-size: 1.8rem;
            font-weight: 800;
        }

        nav ul {
            list-style: none;
            display: flex;
            gap: 2.5rem
        }

        nav ul a {
            font-size: 0.95rem;
            font-weight: 600;
            color: var(--secondary);
            text-decoration: none;
            transition: all 0.3s;
            position: relative;
        }

        nav ul a:hover {
            color: var(--gold)
        }

        .nav-btns {
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .nav-expert-login {
            padding: 0.65rem 1.35rem;
            background: transparent;
            color: var(--primary);
            border: 1.5px solid var(--gold);
            font-size: 0.88rem;
            font-weight: 700;
            border-radius: 100px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
        }

        .nav-expert-login:hover {
            background: var(--gold);
            color: #FFF;
            transform: translateY(-2px);
            box-shadow: 0 8px 18px rgba(193, 149, 62, 0.25);
        }

        .nav-cta {
            padding: 0.75rem 1.8rem;
            background: var(--primary);
            color: #FFF;
            font-size: 0.9rem;
            font-weight: 700;
            border-radius: 100px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            text-decoration: none;
            display: inline-block;
        }

        .nav-cta:hover {
            background: var(--gold);
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(193, 149, 62, 0.3);
        }

        /* HERO */
        #hero {
            min-height: 100vh;
            display: flex;
            align-items: center;
            padding: 120px 5% 60px;
            position: relative;
            background: radial-gradient(circle at 80% 20%, rgba(193, 149, 62, 0.03) 0%, transparent 40%);
        }

        .hero-content {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4rem;
            align-items: center;
            max-width: 1400px;
            margin: 0 auto;
            width: 100%;
        }

        .hero-tag {
            display: inline-flex;
            align-items: center;
            gap: 0.6rem;
            padding: 0.5rem 1.2rem;
            background: var(--gold-soft);
            color: var(--gold);
            border-radius: 100px;
            font-size: 0.9rem;
            font-weight: 700;
            margin-bottom: 1.5rem;
        }

        h1 {
            font-family: 'IBM Plex Sans Arabic', sans-serif;
            font-size: clamp(2.5rem, 5vw, 4.8rem);
            line-height: 1.1;
            font-weight: 700;
            margin-bottom: 2rem;
            color: var(--primary);
        }

        h1 em {
            font-style: normal;
            color: var(--gold);
            position: relative;
            display: inline-block;
        }

        h1 em::after {
            content: '';
            position: absolute;
            bottom: 10px;
            left: 0;
            width: 100%;
            height: 8px;
            background: var(--gold-soft);
            z-index: -1;
        }

        .hero-sub {
            font-size: 1.2rem;
            color: var(--text-muted);
            max-width: 550px;
            margin-bottom: 3rem;
        }

        .btn-group {
            display: flex;
            gap: 1.5rem;
            align-items: center;
        }

        .btn-primary {
            padding: 1rem 2.5rem;
            background: var(--primary);
            color: white;
            border-radius: 100px;
            font-weight: 700;
            text-decoration: none;
            transition: 0.3s;
        }

        .btn-primary:hover {
            background: var(--gold);
            transform: translateY(-3px);
            box-shadow: var(--shadow-lg);
        }

        .btn-secondary {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            color: var(--primary);
            font-weight: 700;
            text-decoration: none;
            transition: 0.3s;
        }

        .btn-secondary:hover {
            color: var(--gold);
            transform: translateX(-5px);
        }

        /* STATS */
        .hero-stats {
            display: flex;
            gap: 3rem;
            margin-top: 4rem;
            padding-top: 3rem;
            border-top: 1px solid var(--border);
        }

        .stat-item h3 {
            font-size: 2.2rem;
            font-weight: 800;
            color: var(--primary);
            font-family: 'Outfit';
        }

        .stat-item p {
            font-size: 0.85rem;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        /* SCAN ANIMATION */
        .hero-visual {
            position: relative;
            display: flex;
            justify-content: center;
        }

        .scanner-box {
            width: 400px;
            height: 400px;
            background: white;
            border-radius: 40px;
            box-shadow: var(--shadow-lg);
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
            border: 1px solid var(--border);
        }

        .scanner-line {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 3px;
            background: linear-gradient(90deg, transparent, var(--gold), transparent);
            box-shadow: 0 0 15px var(--gold);
            animation: scan 4s ease-in-out infinite;
        }

        @keyframes scan {

            0%,
            100% {
                top: 0%;
                opacity: 0;
            }

            10%,
            90% {
                opacity: 1;
            }

            50% {
                top: 100%;
            }
        }

        .scanner-box img {
            width: 60%;
            filter: grayscale(1);
            opacity: 0.2;
            transition: 0.5s;
        }

        .scanner-box:hover img {
            filter: grayscale(0);
            opacity: 1;
        }

        /* SECTIONS */
        section {
            padding: 120px 5%;
        }

        .section-header {
            text-align: center;
            max-width: 800px;
            margin: 0 auto 80px;
        }

        .section-label {
            color: var(--gold);
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 2px;
            font-size: 0.9rem;
            margin-bottom: 1rem;
            display: block;
        }

        .section-title {
            font-family: 'IBM Plex Sans Arabic', sans-serif;
            font-size: 3.2rem;
            color: var(--primary);
            line-height: 1.2;
            font-weight: 800;
        }

        /* FEATURES */
        .features-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 2.5rem;
            max-width: 1300px;
            margin: 0 auto;
        }

        .feature-card {
            background: white;
            border: 1px solid var(--border);
            padding: 3.5rem 2.5rem;
            border-radius: 24px;
            transition: all 0.4s ease;
        }

        .feature-card:hover {
            transform: translateY(-10px);
            box-shadow: var(--shadow-lg);
            border-color: var(--gold);
        }

        .feat-icon {
            width: 70px;
            height: 70px;
            background: var(--bg-alt);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: var(--gold);
            margin-bottom: 2rem;
            transition: 0.4s;
        }

        .feature-card:hover .feat-icon {
            background: var(--gold);
            color: white;
            transform: rotateY(180deg);
        }

        .feature-card h3 {
            font-size: 1.5rem;
            margin-bottom: 1.2rem;
            color: var(--primary);
        }

        .feature-card p {
            color: var(--text-muted);
            font-size: 1.05rem;
        }

        /* STEPS */
        #how-it-works {
            background: var(--bg-alt);
        }

        .steps-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 2rem;
            position: relative;
        }

        .step-card {
            text-align: center;
            position: relative;
        }

        .step-num {
            width: 60px;
            height: 60px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 2rem;
            font-family: 'Outfit';
            font-weight: 800;
            font-size: 1.4rem;
            color: var(--gold);
            box-shadow: var(--shadow-md);
            position: relative;
            z-index: 2;
        }

        .step-card h4 {
            font-size: 1.3rem;
            margin-bottom: 1rem;
            color: var(--primary);
        }

        .step-card p {
            font-size: 0.95rem;
            color: var(--text-muted);
        }

        /* FAQ */
        .faq-container {
            max-width: 900px;
            margin: 0 auto;
        }

        .faq-item {
            border-bottom: 1px solid var(--border);
            margin-bottom: 1rem;
        }

        .faq-header {
            width: 100%;
            padding: 1.5rem 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            background: none;
            border: none;
            cursor: pointer;
            font-size: 1.2rem;
            font-weight: 700;
            font-family: 'IBM Plex Sans Arabic', sans-serif;
            color: var(--primary);
            text-align: right;
        }

        .faq-body {
            padding: 0 0 1.5rem;
            color: var(--text-muted);
            display: none;
            line-height: 1.8;
        }

        .faq-item.active .faq-body {
            display: block;
        }

        .faq-item.active .faq-header {
            color: var(--gold);
        }

        /* APP CTA */
        .app-section {
            background: var(--primary);
            border-radius: 40px;
            padding: 100px 5%;
            margin: 60px 5%;
            text-align: center;
            color: white;
            position: relative;
            overflow: hidden;
            scroll-margin-top: 100px;
        }

        .app-section h2 {
            font-family: 'IBM Plex Sans Arabic', sans-serif;
            font-size: 3.5rem;
            margin-bottom: 1.5rem;
            font-weight: 800;
        }

        .app-section p {
            font-size: 1.2rem;
            opacity: 0.8;
            margin-bottom: 3rem;
            max-width: 600px;
            margin-inline: auto;
        }

        .app-btns {
            display: flex;
            gap: 1.5rem;
            justify-content: center;
            flex-wrap: wrap;
        }

        .app-btns img {
            height: 55px;
            transition: 0.3s;
        }

        .app-btns img:hover {
            transform: scale(1.08);
        }

        /* FOOTER */
        footer {
            padding: 100px 5% 50px;
            border-top: 1px solid var(--border);
            background: #FFF;
        }

        .footer-content {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr;
            gap: 5rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        .footer-brand h2 {
            font-family: 'IBM Plex Sans Arabic', sans-serif;
            font-size: 2.2rem;
            color: var(--gold);
            margin-bottom: 1.5rem;
            font-weight: 800;
        }

        .footer-brand p {
            color: var(--text-muted);
            max-width: 350px;
        }

        .footer-links h4 {
            font-size: 1.1rem;
            margin-bottom: 2rem;
            color: var(--primary);
        }

        .footer-links ul {
            list-style: none;
        }

        .footer-links li {
            margin-bottom: 1rem;
        }

        .footer-links a {
            text-decoration: none;
            color: var(--text-muted);
            transition: 0.3s;
            font-weight: 500;
        }

        .footer-links a:hover {
            color: var(--gold);
            padding-right: 5px;
        }

        .footer-bottom {
            margin-top: 80px;
            padding-top: 40px;
            border-top: 1px solid var(--border);
            text-align: center;
            color: var(--text-muted);
            font-size: 0.9rem;
        }

        /* RESPONSIVE */
        @media (max-width: 1024px) {
            .hero-content {
                grid-template-columns: 1fr;
                text-align: center;
            }

            h1 {
                text-align: center;
            }

            .hero-tag {
                justify-content: center;
                margin-inline: auto;
            }

            .hero-sub {
                margin-inline: auto;
                text-align: center;
            }

            .btn-group {
                justify-content: center;
            }

            .hero-stats {
                justify-content: center;
            }

            .hero-visual {
                justify-content: center;
            }

            .scanner-box {
                margin: 0 auto;
            }

            .features-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .feature-card {
                text-align: center;
            }

            .feat-icon {
                margin-inline: auto;
            }

            .steps-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .step-card {
                text-align: center;
            }

            .section-header {
                text-align: center;
            }

            .section-label {
                text-align: center;
                display: block;
            }

            .section-title {
                text-align: center;
            }

            .faq-container {
                text-align: center;
            }

            .faq-header {
                text-align: center;
                justify-content: center;
                gap: 0.5rem;
            }

            .faq-body {
                text-align: center;
            }

            .footer-content {
                grid-template-columns: 1fr;
                text-align: center;
            }

            .footer-brand p {
                margin-inline: auto;
            }

            .footer-links ul {
                text-align: center;
            }

            .app-section {
                text-align: center;
            }

            .app-section h2,
            .app-section p {
                text-align: center;
            }
        }

        @media (max-width: 768px) {
            nav ul {
                display: none;
            }

            .nav-btns {
                gap: 0.35rem;
            }

            .nav-expert-login {
                padding: 0.45rem 0.85rem;
                font-size: 0.78rem;
            }

            .nav-cta {
                padding: 0.45rem 0.85rem;
                font-size: 0.78rem;
            }

            #hero {
                padding: 100px 5% 40px;
                min-height: auto;
            }

            .features-grid {
                grid-template-columns: 1fr;
            }

            .steps-grid {
                grid-template-columns: 1fr;
            }

            h1 {
                font-size: 2.2rem;
                text-align: center;
            }

            .section-title {
                font-size: 2rem;
                text-align: center;
            }

            .scanner-box {
                width: 100%;
                max-width: 300px;
                height: 300px;
                margin: 0 auto;
            }

            .hero-stats {
                flex-wrap: wrap;
                gap: 1.5rem;
                justify-content: center;
            }

            .stat-item {
                text-align: center;
            }

            .btn-group {
                flex-direction: column;
                align-items: center;
                gap: 1rem;
            }

            .app-section {
                border-radius: 20px;
                padding: 60px 5%;
                margin: 30px 3%;
            }

            .app-section h2 {
                font-size: 2rem;
            }

            section {
                padding: 60px 5%;
            }
        }

        /* PROMOTIONAL BANNER POPUP MODAL CSS */
        .banner-popup-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.75);
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            z-index: 99999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            opacity: 0;
            transition: opacity 0.4s ease;
        }

        .banner-popup-overlay.show {
            opacity: 1;
        }

        .banner-popup-content {
            position: relative;
            background: #ffffff;
            border-radius: 28px;
            box-shadow: 0 25px 60px rgba(0, 0, 0, 0.5), 0 0 40px rgba(193, 149, 62, 0.2);
            max-width: 750px;
            width: 100%;
            overflow: hidden;
            border: 2px solid rgba(193, 149, 62, 0.3);
            transform: scale(0.95);
            transition: transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        .banner-popup-overlay.show .banner-popup-content {
            transform: scale(1);
        }

        .banner-popup-close {
            position: absolute;
            top: 15px;
            left: 15px;
            width: 44px;
            height: 44px;
            background: rgba(0, 0, 0, 0.6);
            color: #ffffff;
            border: none;
            border-radius: 50%;
            font-size: 1.2rem;
            cursor: pointer;
            z-index: 10;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s ease;
            backdrop-filter: blur(4px);
        }

        .banner-popup-close:hover {
            background: var(--gold);
            color: #ffffff;
            transform: rotate(90deg) scale(1.1);
            box-shadow: 0 5px 15px rgba(193, 149, 62, 0.4);
        }

        .banner-slide {
            display: none;
            animation: fadeIn 0.4s ease;
        }

        .banner-slide.active {
            display: block;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        .banner-media {
            width: 100%;
            max-height: 75vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #0d0d0d;
            overflow: hidden;
        }

        .banner-img {
            width: 100%;
            max-height: 70vh;
            object-fit: contain;
            display: block;
        }

        .banner-video {
            width: 100%;
            max-height: 70vh;
            display: block;
        }

        .banner-caption {
            padding: 1.2rem 2rem;
            background: linear-gradient(135deg, #1A1A1A 0%, #2a2a2a 100%);
            color: #ffffff;
            text-align: center;
            border-top: 2px solid var(--gold);
        }

        .banner-caption h3 {
            font-family: 'IBM Plex Sans Arabic', sans-serif;
            font-size: 1.4rem;
            font-weight: 700;
            color: var(--gold-light);
            margin: 0;
        }

        .banner-navigation {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.8rem 1.5rem;
            background: #111;
        }

        .banner-prev,
        .banner-next {
            background: rgba(255, 255, 255, 0.1);
            color: #fff;
            border: 1px solid rgba(255, 255, 255, 0.2);
            width: 38px;
            height: 38px;
            border-radius: 50%;
            cursor: pointer;
            transition: 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .banner-prev:hover,
        .banner-next:hover {
            background: var(--gold);
            border-color: var(--gold);
            color: #fff;
            transform: scale(1.08);
        }

        .banner-dots {
            display: flex;
            gap: 8px;
        }

        .banner-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.3);
            cursor: pointer;
            transition: 0.3s;
        }

        .banner-dot.active {
            background: var(--gold);
            transform: scale(1.3);
        }
    </style>
</head>

<body>
    @if($banners && $banners->isNotEmpty())
        <!-- PROMOTIONAL BANNER POPUP MODAL -->
        <div id="banner-popup-overlay" class="banner-popup-overlay" style="display: none;">
            <div class="banner-popup-content" data-aos="zoom-in" data-aos-duration="600">
                <button class="banner-popup-close" id="banner-popup-close-btn" aria-label="Close modal">
                    <i class="fas fa-times"></i>
                </button>

                <div class="banner-slider">
                    @foreach($banners as $index => $banner)
                        <div class="banner-slide {{ $index === 0 ? 'active' : '' }}" data-index="{{ $index }}">
                            @if($banner->file_type === 'video')
                                <div class="banner-media">
                                    <video controls autoplay muted loop playsinline class="banner-video">
                                        <source src="{{ $banner->file }}" type="video/mp4">
                                        متصفحك لا يدعم تشغيل الفيديو.
                                    </video>
                                </div>
                            @else
                                <div class="banner-media">
                                    <img src="{{ $banner->file }}" alt="{{ $banner->getTitle($lang) ?? 'ثمّن سلعتك المستعملة' }}"
                                        class="banner-img">
                                </div>
                            @endif

                            @if($banner->getTitle($lang))
                                <div class="banner-caption">
                                    <h3>{{ $banner->getTitle($lang) }}</h3>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if($banners->count() > 1)
                    <div class="banner-navigation">
                        <button class="banner-prev" id="banner-prev-btn"><i class="fas fa-chevron-right"></i></button>
                        <div class="banner-dots">
                            @foreach($banners as $index => $banner)
                                <span class="banner-dot {{ $index === 0 ? 'active' : '' }}" data-index="{{ $index }}"></span>
                            @endforeach
                        </div>
                        <button class="banner-next" id="banner-next-btn"><i class="fas fa-chevron-left"></i></button>
                    </div>
                @endif
            </div>
        </div>
    @endif

    <nav id="navbar">
        <a href="{{ route('home') }}" class="logo">
            <img src="{{ asset('assets/img/Logo-black.png') }}" alt="Thamn Logo">
            <span>ثمّن</span>
        </a>
        <ul>
            <li><a href="#hero">الرئيسية</a></li>
            <li><a href="#features">المميزات</a></li>
            <li><a href="#how-it-works">كيف نعمل</a></li>
            <li><a href="#faq">الأسئلة الشائعة</a></li>
        </ul>
        <div class="nav-btns">
            <a href="{{ route('expert.login') }}" class="nav-expert-login">
                <i class="fas fa-sign-in-alt"></i> دخول الخبراء
            </a>
            <a href="{{ route('experts.register') }}" class="nav-cta">انضم كخبير</a>
        </div>
    </nav>

    <!-- HERO -->
    <section id="hero">
        <div class="hero-content">
            <div class="hero-text" data-aos="fade-up">
                <div class="hero-tag">
                    <i class="fas fa-certificate"></i>
                    نظام تقييم رقمي معتمد عالمياً
                </div>
                <h1>
                    @if($welcomeIntro && $welcomeIntro->getTitle($lang))
                        {{ preg_replace('/(?<![^\s\p{P}])([وبفلك]?)(ث[\x{064E}]?م[\x{064E}]?ن)(?![^\s\p{P}])/u', '$1ثمّن', $welcomeIntro->getTitle($lang)) }}
                    @else
                        قيمة مقتنياتك <em style="font-style: normal; color: var(--gold);">تستحق</em> المعرفة الحقيقية
                    @endif
                </h1>
                <p class="hero-sub">
                    @if($welcomeIntro && $welcomeIntro->getDescription($lang))
                        {{ preg_replace('/(?<![^\s\p{P}])([وبفلك]?)(ث[\x{064E}]?م[\x{064E}]?ن)(?![^\s\p{P}])/u', '$1ثمّن', $welcomeIntro->getDescription($lang)) }}
                    @elseif($welcomeIntro && $welcomeIntro->getSubTitle($lang))
                        {{ preg_replace('/(?<![^\s\p{P}])([وبفلك]?)(ث[\x{064E}]?م[\x{064E}]?ن)(?![^\s\p{P}])/u', '$1ثمّن', $welcomeIntro->getSubTitle($lang)) }}
                    @else
                        تطبيق ثمّن يمنحك الثقة في معرفة قيمة أصولك الفاخرة عبر دمج عبقرية الذكاء الاصطناعي مع خبرة نخبة
                        المثمنين المعتمدين.
                    @endif
                </p>
                <div class="btn-group">
                    <a href="{{ route('experts.register') }}" class="btn-primary">انضم كخبير</a>
                    <a href="#how-it-works" class="btn-secondary">
                        <i class="fas fa-play-circle"></i>
                        شاهد كيف يعمل
                    </a>
                </div>
                <div class="hero-stats">
                    <div class="stat-item">
                        <h3 data-count="99">0</h3>
                        <p>دقة التقييم %</p>
                    </div>
                    <div class="stat-item">
                        <h3 data-count="{{ $expertsCount ?? 45 }}">0</h3>
                        <p>خبير عالمي</p>
                    </div>
                    <div class="stat-item">
                        <h3 data-count="{{ $ordersCount ?? 15 }}">0</h3>
                        <p>ألف عملية تثمين</p>
                    </div>
                </div>
            </div>
            <div class="hero-visual" data-aos="zoom-in" data-aos-delay="200">
                <div class="scanner-box">
                    <div class="scanner-line"></div>
                    @if($welcomeIntro && $welcomeIntro->image)
                        <img src="{{ $welcomeIntro->image }}" alt="Scanning Asset"
                            style="width: 80%; height: 80%; object-fit: contain; filter: none; opacity: 0.9;">
                    @else
                        <img src="{{ asset('assets/img/Logo-black.png') }}" alt="Scanning Asset">
                    @endif
                </div>
            </div>
        </div>
    </section>

    <!-- FEATURES -->
    <section id="features">
        <div class="section-header" data-aos="fade-up">
            <span
                class="section-label">{{ $featureSteps && $featureSteps->getSubTitle($lang) ? $featureSteps->getSubTitle($lang) : 'لماذا ثمّن؟' }}</span>
            <h2 class="section-title">
                @if($featureSteps && $featureSteps->getTitle($lang))
                    {{ $featureSteps->getTitle($lang) }}
                @else
                    لماذا منصة <em>ثمّن؟</em>
                @endif
            </h2>
        </div>
        <div class="features-grid">
            @if($featureSteps && !empty($featureSteps->getLocalizedItems($lang)))
                @php
                    $defaultIcons = [
                        'fas fa-microchip',
                        'fas fa-user-tie',
                        'fas fa-file-invoice-dollar',
                        'fas fa-gem',
                        'fas fa-shield-alt',
                        'fas fa-chart-line',
                        'fas fa-star',
                        'fas fa-check-circle',
                        'fas fa-award'
                    ];
                @endphp
                @foreach($featureSteps->getLocalizedItems($lang) as $index => $item)
                    <div class="feature-card" data-aos="fade-up" data-aos-delay="{{ ($index % 3) * 100 }}">
                        <div class="feat-icon">
                            @if(!empty($item['image']))
                                <img src="{{ $item['image'] }}" alt="{{ $item['label'] }}"
                                    style="width: 38px; height: 38px; object-fit: contain;">
                            @else
                                <i class="{{ $defaultIcons[$index % count($defaultIcons)] }}"></i>
                            @endif
                        </div>
                        <h3>{{ $item['label'] ?? '' }}</h3>
                        <p>{{ $item['value'] ?? '' }}</p>
                    </div>
                @endforeach
            @else
                <div class="feature-card" data-aos="fade-up">
                    <div class="feat-icon"><i class="fas fa-microchip"></i></div>
                    <h3>ذكاء اصطناعي فوري</h3>
                    <p>محركنا الذكي يحلل ملايين البيانات السوقية والمزادات العالمية في أجزاء من الثانية.</p>
                </div>
                <div class="feature-card" data-aos="fade-up" data-aos-delay="100">
                    <div class="feat-icon"><i class="fas fa-user-tie"></i></div>
                    <h3>خبراء معتمدون</h3>
                    <p>مراجعة دقيقة من متخصصين دوليين لضمان تغطية كافة التفاصيل التي قد تغيب عن الآلة.</p>
                </div>
                <div class="feature-card" data-aos="fade-up" data-aos-delay="200">
                    <div class="feat-icon"><i class="fas fa-file-invoice-dollar"></i></div>
                    <h3>تقارير رسمية</h3>
                    <p>احصل على مستندات تقييم معترف بها لدى شركات التأمين والبنوك والجهات القانونية.</p>
                </div>
                <div class="feature-card" data-aos="fade-up">
                    <div class="feat-icon"><i class="fas fa-gem"></i></div>
                    <h3>تعدد التخصصات</h3>
                    <p>من الساعات والمجوهرات إلى السيارات الكلاسيكية والتحف الفنية النادرة.</p>
                </div>
                <div class="feature-card" data-aos="fade-up" data-aos-delay="100">
                    <div class="feat-icon"><i class="fas fa-shield-alt"></i></div>
                    <h3>أمان وخصوصية</h3>
                    <p>تشفير عالي المستوى لبياناتك وصور مقتنياتك مع ضمان سرية تامة لكل معاملة.</p>
                </div>
                <div class="feature-card" data-aos="fade-up" data-aos-delay="200">
                    <div class="feat-icon"><i class="fas fa-chart-line"></i></div>
                    <h3>مراقبة السوق</h3>
                    <p>لوحة تحكم ذكية تتيح لك مراقبة تغير قيمة مقتنياتك مع تقلبات الأسواق العالمية.</p>
                </div>
            @endif
        </div>
    </section>

    <!-- HOW IT WORKS -->
    <section id="how-it-works">
        <div class="section-header" data-aos="fade-up">
            <span
                class="section-label">{{ $workSteps && $workSteps->getSubTitle($lang) ? $workSteps->getSubTitle($lang) : 'آلية العمل' }}</span>
            <h2 class="section-title">
                @if($workSteps && $workSteps->getTitle($lang))
                    {{ $workSteps->getTitle($lang) }}
                @else
                    خطوات بسيطة نحو <em>الحقيقة</em>
                @endif
            </h2>
        </div>
        <div class="steps-grid">
            @if($workSteps && !empty($workSteps->getLocalizedItems($lang)))
                @foreach($workSteps->getLocalizedItems($lang) as $index => $item)
                    <div class="step-card" data-aos="fade-right" data-aos-delay="{{ ($index % 4) * 100 }}">
                        <div class="step-num">{{ sprintf('%02d', $index + 1) }}</div>
                        @if(!empty($item['image']))
                            <div style="margin-bottom: 1rem;">
                                <img src="{{ $item['image'] }}" alt="{{ $item['label'] }}"
                                    style="height: 60px; object-fit: contain;">
                            </div>
                        @endif
                        <h4>{{ $item['label'] ?? '' }}</h4>
                        <p>{{ $item['value'] ?? '' }}</p>
                    </div>
                @endforeach
            @else
                <div class="step-card" data-aos="fade-right">
                    <div class="step-num">01</div>
                    <h4>رفع البيانات</h4>
                    <p>التقط صوراً لمقتنياتك وارفعها مع أي وثائق متوفرة.</p>
                </div>
                <div class="step-card" data-aos="fade-right" data-aos-delay="100">
                    <div class="step-num">02</div>
                    <h4>الفحص الرقمي</h4>
                    <p>يقوم النظام بمطابقة القطعة مع قواعد بياناتنا العالمية.</p>
                </div>
                <div class="step-card" data-aos="fade-right" data-aos-delay="200">
                    <div class="step-num">03</div>
                    <h4>تدقيق الخبير</h4>
                    <p>يتم تحويل الطلب للمتخصص المناسب لإعطاء رأيه الفني.</p>
                </div>
                <div class="step-card" data-aos="fade-right" data-aos-delay="300">
                    <div class="step-num">04</div>
                    <h4>النتيجة النهائية</h4>
                    <p>استلم تقريرك الشامل والموقع إلكترونياً خلال ساعات.</p>
                </div>
            @endif
        </div>
    </section>

    <!-- FAQ -->
    <section id="faq">
        <div class="section-header" data-aos="fade-up">
            <h2 class="section-title">أسئلة <em>شائعة</em></h2>
        </div>
        <div class="faq-container">
            @if($faqs && $faqs->isNotEmpty())
                @foreach($faqs as $faq)
                    <div class="faq-item" data-aos="fade-up">
                        <button class="faq-header">{{ $faq->getQuestionByLang($lang) }} <i class="fas fa-plus"></i></button>
                        <div class="faq-body">{{ $faq->getAnswerByLang($lang) }}</div>
                    </div>
                @endforeach
            @else
                <div class="faq-item" data-aos="fade-up">
                    <button class="faq-header">هل التقييم مقبول لدى الجهات الرسمية؟ <i class="fas fa-plus"></i></button>
                    <div class="faq-body">نعم، التقارير الصادرة عن فئة "الهجين" والخبراء تعتمد على معايير التقييم الدولية
                        وتعتبر مرجعاً قوياً لشركات التأمين والمحاكم.</div>
                </div>
                <div class="faq-item" data-aos="fade-up">
                    <button class="faq-header">ما هي تكلفة عملية التثمين؟ <i class="fas fa-plus"></i></button>
                    <div class="faq-body">تختلف التكلفة حسب نوع الخدمة (AI فقط، هجين، أو خبير متخصص) وحسب نوع المقتنيات،
                        ويمكنك رؤية الأسعار بوضوح داخل التطبيق.</div>
                </div>
                <div class="faq-item" data-aos="fade-up">
                    <button class="faq-header">كيف يتم حماية صوري وبياناتي؟ <i class="fas fa-plus"></i></button>
                    <div class="faq-body">نستخدم بروتوكولات تشفير بنكية لحماية كافة الصور والبيانات المرفوعة، ولا يتم
                        مشاركتها مع أي طرف ثالث خارج عملية التقييم.</div>
                </div>
            @endif
        </div>
    </section>

    <!-- APP SECTION -->
    <div class="app-section" id="download-app" data-aos="zoom-out">
        <h2>ابدأ رحلتك مع ثمّن</h2>
        <p>انضم إلى آلاف المستخدمين الذين يثقون بنا لمعرفة قيمة أصولهم. حمل التطبيق الآن واستمتع بالدقة.</p>
        <div class="app-btns">
            <a href="https://apps.apple.com/eg/app/thmmn-%D8%AB%D9%85%D9%86/id6758052199" target="_blank" rel="noopener noreferrer">
                <img src="https://developer.apple.com/assets/elements/badges/download-on-the-app-store.svg" alt="Download on App Store">
            </a>
            <a href="https://play.google.com/store/apps/details?id=com.thamin.thamin" target="_blank" rel="noopener noreferrer">
                <img src="https://upload.wikimedia.org/wikipedia/commons/7/78/Google_Play_Store_badge_EN.svg" alt="Get it on Google Play">
            </a>
        </div>
    </div>

    <!-- FOOTER -->
    <footer>
        <div class="footer-content">
            <div class="footer-brand">
                <h2 style="font-family: 'IBM Plex Sans Arabic', sans-serif; font-weight: 800;">ثمّن</h2>
                <p>منصة تطبيق سعودي في مجال التثمين الاسترشادي للسلع المستعملة باستخدام معايير فنية وتقنية.</p>
            </div>
            <div class="footer-links">
                <h4>روابط هامة</h4>
                <ul>
                    <li><a href="{{ route('public.about') }}">عن المنصة</a></li>
                    <li><a href="{{ route('public.privacy') }}">سياسة الخصوصية</a></li>
                    <li><a href="{{ route('public.terms') }}">الشروط والأحكام</a></li>
                    <li><a href="{{ route('expert.login') }}"><i class="fas fa-sign-in-alt" style="color: var(--gold); margin-left: 0.35rem;"></i> دخول الخبراء</a></li>
                    <li><a href="{{ route('experts.register') }}">انضم كخبير</a></li>
                    <li><a href="{{ route('public.contact') }}">تواصل معنا</a></li>
                </ul>
            </div>
            <div class="footer-links">
                <h4>تواصل معنا</h4>
                @if($contactInfo && $contactInfo->email)
                    <p style="color: var(--text-muted); font-size: 0.95rem; margin-bottom: 0.5rem;"><i
                            class="fas fa-envelope" style="color: var(--gold); margin-left: 0.5rem;"></i>
                        {{ $contactInfo->email }}</p>
                @endif
                @if($contactInfo && $contactInfo->phone)
                    <p style="color: var(--text-muted); font-size: 0.95rem; margin-bottom: 1rem;"><i
                            class="fas fa-phone-alt" style="color: var(--gold); margin-left: 0.5rem;"></i> <span
                            style="direction: ltr; display: inline-block;">{{ $contactInfo->phone }}</span></p>
                @endif
                <ul>
                    @if(!empty($socialMedia) && count($socialMedia) > 0)
                        @foreach($socialMedia as $social)
                            @if(!empty($social['url']) && trim($social['url']) !== '#' && trim($social['url']) !== '')
                                <li>
                                    <a href="{{ $social['url'] }}" target="_blank" rel="noopener noreferrer">
                                        <i class="{{ $social['icon'] ?? 'fas fa-link' }}"></i> {{ $social['name'] ?? '' }}
                                    </a>
                                </li>
                            @endif
                        @endforeach
                    @endif
                </ul>
            </div>
        </div>
        <div class="footer-bottom">
            &copy; {{ date('Y') }} تطبيق ثمّن. جميع الحقوق محفوظة.
        </div>
    </footer>

    <script>
        /* Smooth Scroll & Animations */
        document.addEventListener('DOMContentLoaded', () => {
            // Enable scroll animations
            document.body.classList.add('js-scroll-ready');

            // Native IntersectionObserver for scroll animations
            if ('IntersectionObserver' in window) {
                const aosObserver = new IntersectionObserver((entries) => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting) {
                            entry.target.classList.add('aos-animate');
                            aosObserver.unobserve(entry.target);
                        }
                    });
                }, {
                    threshold: 0.1,
                    rootMargin: '0px 0px -40px 0px'
                });

                document.querySelectorAll('[data-aos]').forEach(el => {
                    if (!el.closest('#hero')) {
                        aosObserver.observe(el);
                    }
                });

                /* Counter Animation */
                const statsEl = document.querySelector('.hero-stats');
                if (statsEl) {
                    const statsObserver = new IntersectionObserver((entries) => {
                        entries.forEach(entry => {
                            if (entry.isIntersecting) {
                                const counters = entry.target.querySelectorAll('h3');
                                counters.forEach(c => {
                                    const target = +c.getAttribute('data-count');
                                    let count = 0;
                                    const speed = Math.max(1, target / 50);
                                    const update = () => {
                                        count += speed;
                                        if (count < target) {
                                            c.innerText = Math.floor(count);
                                            requestAnimationFrame(update);
                                        } else { c.innerText = target; }
                                    };
                                    update();
                                });
                                statsObserver.unobserve(entry.target);
                            }
                        });
                    }, { threshold: 0.3 });
                    statsObserver.observe(statsEl);
                }
            } else {
                // Fallback for older browsers: show all immediately
                document.querySelectorAll('[data-aos]').forEach(el => el.classList.add('aos-animate'));
            }

            /* Navbar Scroll */
            const nav = document.getElementById('navbar');
            if (nav) {
                window.addEventListener('scroll', () => {
                    if (window.scrollY > 50) nav.classList.add('scrolled');
                    else nav.classList.remove('scrolled');
                });
            }

            /* FAQ Toggle */
            document.querySelectorAll('.faq-header').forEach(header => {
                header.addEventListener('click', () => {
                    const item = header.parentElement;
                    if (item) {
                        item.classList.toggle('active');
                        const icon = header.querySelector('i');
                        if (icon) {
                            icon.classList.toggle('fa-plus');
                            icon.classList.toggle('fa-minus');
                        }
                    }
                });
            });
        });

        /* Promotional Banner Popup Script */
        window.addEventListener('DOMContentLoaded', () => {
            const popupOverlay = document.getElementById('banner-popup-overlay');
            if (popupOverlay) {
                setTimeout(() => {
                    popupOverlay.style.display = 'flex';
                    void popupOverlay.offsetWidth;
                    popupOverlay.classList.add('show');
                }, 600);

                const closeBtn = document.getElementById('banner-popup-close-btn');
                const closePopup = () => {
                    popupOverlay.classList.remove('show');
                    setTimeout(() => {
                        popupOverlay.style.display = 'none';
                        const videos = popupOverlay.querySelectorAll('video');
                        videos.forEach(v => v.pause());
                    }, 400);
                };

                if (closeBtn) closeBtn.addEventListener('click', closePopup);

                popupOverlay.addEventListener('click', (e) => {
                    if (e.target === popupOverlay) {
                        closePopup();
                    }
                });

                document.addEventListener('keydown', (e) => {
                    if (e.key === 'Escape' && popupOverlay.style.display !== 'none') {
                        closePopup();
                    }
                });

                const slides = popupOverlay.querySelectorAll('.banner-slide');
                const dots = popupOverlay.querySelectorAll('.banner-dot');
                const prevBtn = document.getElementById('banner-prev-btn');
                const nextBtn = document.getElementById('banner-next-btn');

                if (slides.length > 1) {
                    let currentIndex = 0;
                    const showSlide = (index) => {
                        if (index < 0) index = slides.length - 1;
                        if (index >= slides.length) index = 0;
                        slides.forEach((slide, i) => {
                            slide.classList.toggle('active', i === index);
                        });
                        dots.forEach((dot, i) => {
                            dot.classList.toggle('active', i === index);
                        });
                        currentIndex = index;
                    };

                    if (prevBtn) prevBtn.addEventListener('click', () => showSlide(currentIndex + 1));
                    if (nextBtn) nextBtn.addEventListener('click', () => showSlide(currentIndex - 1));

                    dots.forEach((dot, idx) => {
                        dot.addEventListener('click', () => showSlide(idx));
                    });

                    let slideInterval = setInterval(() => {
                        const activeVideo = slides[currentIndex].querySelector('video');
                        if (!activeVideo || activeVideo.paused) {
                            showSlide(currentIndex + 1);
                        }
                    }, 6000);

                    popupOverlay.addEventListener('mouseenter', () => clearInterval(slideInterval));
                }
            }
        });
    </script>
</body>

</html>