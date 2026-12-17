<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>بطاقة عضوية خبير — {{ $fullName }}</title>
    <style>
        @page {
            margin: 0;
        }
        body {
            margin: 0;
            padding: 0;
            background: #eef1f5;
        }
        img {
            display: block;
            width: 100%;
            height: 100%;
        }
    </style>
</head>
<body>
    @if(!empty($cardDataUri))
        <img src="{{ $cardDataUri }}" alt="{{ $fullName }}">
    @endif
</body>
</html>
