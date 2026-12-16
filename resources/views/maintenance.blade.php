<!DOCTYPE html>
{{-- Halaman maintenance sederhana (503) untuk non-admin saat maintenance_mode on. --}}
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $siteName ?? 'StreamVid' }} — Maintenance</title>
<style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#14171c;color:#eef1f4;font-family:system-ui,sans-serif;text-align:center;padding:24px}h1{font-size:28px;margin:0 0 12px}p{color:#9aa5b1;margin:0 0 20px}a{color:#e5484d}</style>
</head><body><main>
<h1>Under maintenance</h1>
<p>{{ $siteName ?? 'StreamVid' }} is temporarily unavailable while we do some maintenance. Please check back soon.</p>
<p><a href="/login">Admin sign in</a></p>
</main></body></html>
