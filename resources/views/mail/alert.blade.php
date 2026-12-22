<!DOCTYPE html>
<html lang="{{ $locale }}">
    <body style="margin:0;background:#F6F8F5;color:#0E2A2B;font-family:'Noto Sans Bengali','Hind Siliguri',Arial,sans-serif;font-size:16px;line-height:1.7">
        <div style="max-width:560px;margin:0 auto;padding:24px">
            <h1 style="font-size:20px;line-height:1.4">{{ $delivery->title }}</h1>
            <p style="white-space:pre-line">{{ $delivery->body }}</p>
            @if ($delivery->url)
                <p><a href="{{ $delivery->url }}" style="color:#0F766E">{{ $locale === 'bn' ? 'অ্যাপে দেখুন' : 'Open in the app' }}</a></p>
            @endif
            <p style="border-top:1px solid #D5DDD8;padding-top:12px;font-size:14px">
                <a href="{{ route('settings.alerts') }}" style="color:#0F766E">{{ $locale === 'bn' ? 'অ্যালার্ট বদলান বা বন্ধ করুন' : 'Change or turn off alerts' }}</a>
            </p>
        </div>
    </body>
</html>
