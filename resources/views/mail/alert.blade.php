<!DOCTYPE html>
@php($brand = App\Support\Brand::face())
<html lang="{{ $locale }}">
    <body style="margin:0;background:#F4F7F1;color:#0B0D0C;font-family:'Noto Sans Bengali','Hind Siliguri',Arial,sans-serif;font-size:16px;line-height:1.7">
        <div style="max-width:560px;margin:0 auto;padding:24px">
            @if ($brand['pictures']['mail'])
                <p><img src="{{ $brand['pictures']['mail'] }}" alt="{{ App\Support\Brand::name($locale) }}" height="40" style="height:40px;max-width:240px"></p>
            @else
                <p style="font-weight:bold;color:{{ $brand['colours']['main'] }}">{{ App\Support\Brand::name($locale) }}</p>
            @endif
            <h1 style="font-size:20px;line-height:1.4">{{ $delivery->title }}</h1>
            <p style="white-space:pre-line">{{ $delivery->body }}</p>
            @if ($delivery->url)
                <p><a href="{{ $delivery->url }}" style="color:{{ $brand['colours']['main'] }}">{{ $locale === 'bn' ? 'অ্যাপে দেখুন' : 'Open in the app' }}</a></p>
            @endif
            <p style="border-top:1px solid #E1E7DE;padding-top:12px;font-size:14px">
                <a href="{{ route('settings.alerts') }}" style="color:{{ $brand['colours']['main'] }}">{{ $locale === 'bn' ? 'অ্যালার্ট বদলান বা বন্ধ করুন' : 'Change or turn off alerts' }}</a>
            </p>
        </div>
    </body>
</html>
