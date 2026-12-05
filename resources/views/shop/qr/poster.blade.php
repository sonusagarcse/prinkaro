<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>QR Poster – {{ $shop->name }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        @media print { .no-print { display: none; } }
        .poster { max-width: 520px; margin: 30px auto; border: 4px solid #1e3a8a; border-radius: 24px; padding: 36px; text-align: center; }
    </style>
</head>
<body class="bg-light">
    <div class="text-center mt-3 no-print">
        <button onclick="window.print()" class="btn btn-primary">Print Poster</button>
    </div>
    <div class="poster bg-white shadow">
        <h1 class="fw-bold text-primary mb-1">{{ $brandName ?? "EazyPrynt" }}</h1>
        <p class="text-muted mb-3">Scan. Upload. Pay. Print.</p>
        <h3 class="fw-bold mb-3">{{ $shop->name }}</h3>
        <div class="my-3 d-flex justify-content-center">
            <div style="width: 260px;">{!! $qrSvg !!}</div>
        </div>
        <p class="fw-semibold mb-1">Scan QR with your phone camera</p>
        <p class="small text-muted mb-0">Upload PDF/Image &bull; Pay via UPI &bull; Collect Print</p>
    </div>
</body>
</html>
