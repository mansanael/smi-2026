<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $titre ?? config('tontine.nom_service') }}</title>
<style>
 body{margin:0;background:#F7F3E8;color:#211D18;font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}
 .carte{max-width:460px;margin:32px auto;background:#FFFDF7;border:1px solid rgba(33,29,24,.14);border-radius:14px;padding:24px}
 h1{font-size:22px;color:#14283F;margin:0 0 8px} .ok{color:#3F7A4E} .ko{color:#B34A31} .gris{color:#5B5548;font-size:14px}
 table{width:100%;border-collapse:collapse;margin:14px 0} td{padding:8px 4px;border-bottom:1px solid #E8E2D5;font-size:15px} td:first-child{color:#5B5548}
 .mono{font-family:ui-monospace,monospace;font-size:12px;word-break:break-all}
 .grand{font-size:28px;font-weight:700;margin:10px 0}
</style></head>
<body><div class="carte">@yield('contenu')</div></body></html>
