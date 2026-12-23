{{-- PBI-35. Inline styles only: mail apps ignore style sheets. --}}
<!DOCTYPE html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $title }}</title></head>
<body style="margin:0;padding:24px 12px;background:#e8f4ec;font-family:Arial,sans-serif;color:#0f2a1d;">
    <div style="max-width:520px;margin:0 auto;padding:28px;background:#ffffff;border-radius:16px;">
        <p style="margin:0 0 20px;font-size:18px;font-weight:bold;color:#05452b;">WarisAlam</p>
        <p style="margin:0 0 12px;font-size:14px;">Halo {{ $name }},</p>
        <h1 style="margin:0 0 12px;font-size:18px;color:#05452b;">{{ $title }}</h1>
        <p style="margin:0 0 24px;font-size:14px;line-height:1.6;">{{ $body }}</p>
        <a href="{{ $link }}" style="display:inline-block;padding:12px 20px;background:#05452b;border-radius:8px;color:#ffffff;font-size:14px;font-weight:bold;text-decoration:none;">Lihat Perkembangan Laporan</a>
        <p style="margin:24px 0 0;font-size:12px;line-height:1.6;">Email ini dikirim otomatis karena Anda membuat laporan di WarisAlam. Tombol tidak bisa dibuka? Salin alamat ini: {{ $link }}</p>
    </div>
</body>
</html>
