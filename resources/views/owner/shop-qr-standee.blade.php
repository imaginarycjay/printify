<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>{{ $shop->name }} — Storefront QR Standee</title>
    <style>
        body { font-family: 'Instrument Sans', system-ui, -apple-system, sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; padding: 24px; }
        .toolbar { max-width: 560px; margin: 0 auto 20px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 10px 16px; border-radius: 10px; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer; border: 1px solid #cbd5e1; background: #fff; color: #0f172a; }
        .btn-primary { background: #2563eb; border-color: #2563eb; color: #fff; }
        .poster { max-width: 560px; margin: 0 auto; background: #fff; border: 2px solid #0f172a; border-radius: 24px; padding: 36px 32px; text-align: center; box-shadow: 0 12px 30px rgba(15, 23, 42, 0.08); }
        .eyebrow { display: inline-block; padding: 6px 14px; border-radius: 999px; background: #eff6ff; color: #1d4ed8; font-size: 11px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; }
        h1 { font-size: 30px; font-weight: 900; margin: 14px 0 6px; letter-spacing: -0.02em; }
        .subtitle { font-size: 14px; color: #475569; margin: 0 0 24px; }
        .qr-frame { display: inline-block; padding: 18px; border-radius: 20px; border: 2px dashed #cbd5e1; background: #fff; margin-bottom: 18px; }
        .qr-frame img { width: 240px; height: 240px; display: block; }
        .url { font-family: ui-monospace, SFMono-Regular, monospace; font-size: 12px; color: #334155; background: #f8fafc; padding: 8px 12px; border-radius: 10px; display: inline-block; margin-bottom: 20px; word-break: break-all; }
        .meta { border-top: 1px solid #e2e8f0; padding-top: 18px; font-size: 12px; color: #475569; line-height: 1.7; }
        .badges { display: flex; justify-content: center; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
        .badge { padding: 4px 10px; border-radius: 8px; background: #f1f5f9; border: 1px solid #e2e8f0; font-size: 11px; font-weight: 700; color: #1e293b; }
        @media print {
            body { background: #fff; padding: 0; }
            .toolbar { display: none !important; }
            .poster { box-shadow: none; margin: 0 auto; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <a href="{{ route('owner.platform') }}" class="btn">&larr; Back to Shop Settings</a>
        <div style="display:flex; gap:8px;">
            <a href="{{ route('owner.shop-qr', ['download' => 'svg']) }}" class="btn">Download SVG</a>
            <button type="button" onclick="window.print()" class="btn btn-primary">Print Counter Standee</button>
        </div>
    </div>

    <main class="poster">
        <span class="eyebrow">PressQueue &middot; Scan to Order</span>
        <h1>{{ $shop->name }}</h1>
        <p class="subtitle">Scan with your phone camera to upload PDFs, get instant pricing, and skip the counter line.</p>

        <div class="qr-frame">
            <img src="{{ $qrDataUri }}" alt="QR code for {{ $shop->name }}" />
        </div>

        <div>
            <span class="url">{{ $storefrontUrl }}</span>
        </div>

        <div class="meta">
            @if ($shop->address)
                <div><strong>Location:</strong> {{ $shop->address }}</div>
            @endif
            @if ($shop->operating_hours)
                <div><strong>Hours:</strong> {{ $shop->operating_hours }}</div>
            @endif
            @if ($shop->contact)
                <div><strong>Contact:</strong> {{ $shop->contact }}</div>
            @endif
            @if (! empty($paymentChannels))
                <div class="badges">
                    @foreach ($paymentChannels as $ch)
                        <span class="badge">{{ $ch['label'] }}</span>
                    @endforeach
                </div>
            @endif
        </div>
    </main>
</body>
</html>
