<!doctype html>
<html lang="{{ $locale }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $heading }}</title></head>
<body style="margin:0;background:#eef2f6;color:#172135;font:15px/1.6 Arial,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:32px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#fff;border-radius:14px;border:1px solid #dae1eb">
<tr><td style="background:#111620;border-radius:14px 14px 0 0;padding:20px 26px;border-bottom:3px solid #5ae1bf;color:white;font:bold 22px Arial,sans-serif"><span style="color:#a390ff;font:bold 28px monospace">L</span><span style="color:#5ae1bf;vertical-align:top;font-size:15px">●</span>&nbsp; Logivelle</td></tr>
<tr><td style="padding:28px 26px;word-break:break-word">
<h1 style="font:700 22px/1.3 Arial,sans-serif;margin:0 0 14px">{{ $heading }}</h1>
@foreach(explode("\n",$body) as $line)
<p style="margin:4px 0;color:#3b4a60;overflow-wrap:anywhere">{{ $line }}</p>
@endforeach
@if($link)
<p style="margin:24px 0 16px"><a href="{{ $link }}" style="display:inline-block;background:#5941cb;border-radius:7px;padding:12px 19px;font-weight:bold;text-decoration:none;color:#fff">{{ $action }}</a></p>
<a style="color:#505f75;font:12px/1.5 monospace;word-break:break-all" href="{{ $link }}">{{ $link }}</a>
@endif
</td></tr>
<tr><td style="padding:16px 26px;border-top:1px solid #e7edf4;color:#566578;font-size:12px">Logivelle &nbsp; / &nbsp; {{ parse_url(config('app.url'), PHP_URL_HOST) }}</td></tr>
</table></td></tr></table>
</body></html>
