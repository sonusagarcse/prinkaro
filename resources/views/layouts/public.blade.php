<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', ($brandName ?? 'EazyPrynt') . ' – QR Se Print Software')</title>
    @if(!empty($brandFaviconUrl))
        <link rel="icon" href="{{ $brandFaviconUrl }}">
    @endif
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --stone-50: #fafaf9;
            --stone-100: #f5f5f4;
            --stone-200: #e7e5e4;
            --stone-600: #57534e;
            --stone-800: #292524;
            --stone-900: #1c1917;
            --stone-950: #0c0a09;
            --rose-600: #e11d48;
            --rose-700: #be123c;
        }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--stone-50);
            color: var(--stone-900);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        main { flex: 1; }
        .nav-stone {
            background: rgba(250, 250, 249, 0.92);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--stone-200);
        }
        .brand-mark {
            width: 36px; height: 36px; border-radius: 10px;
            background: var(--stone-900); color: #fff;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .btn-rose {
            background: var(--rose-600); color: #fff; border: 0;
            font-weight: 700; border-radius: 10px;
        }
        .btn-rose:hover { background: var(--rose-700); color: #fff; }
        .btn-stone-outline {
            background: #fff; color: var(--stone-900);
            border: 1px solid var(--stone-200); font-weight: 600; border-radius: 10px;
        }
        .btn-stone-outline:hover { background: var(--stone-100); color: var(--stone-950); }
        .stone-card {
            background: #fff;
            border: 1px solid var(--stone-200);
            border-radius: 18px;
        }
        .dark-panel {
            background: #141211;
            color: #fff;
            border: 1px solid var(--stone-800);
            border-radius: 20px;
        }
    </style>
    @stack('styles')
</head>
<body>
@if(!empty($site['announcement_banner']))
    <div class="text-center py-2 px-3 small fw-semibold text-white" style="background: var(--rose-600);">
        {{ $site['announcement_banner'] }}
    </div>
@endif
<nav class="navbar navbar-expand-lg nav-stone sticky-top py-2">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-dark" href="{{ route('home') }}">
            @if(!empty($brandLogoUrl))
                <img src="{{ $brandLogoUrl }}" alt="{{ $brandName ?? 'EazyPrynt' }}" style="height: 34px; width: auto; object-fit: contain;">
            @else
                <span class="brand-mark"><i class="bi bi-qr-code-scan"></i></span>
            @endif
            <span>{{ $site['site_brand_name'] ?? ($brandName ?? 'EazyPrynt') }}</span>
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#pubNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="pubNav">
            <ul class="navbar-nav mx-auto gap-lg-3 fw-medium small">
                <li class="nav-item"><a class="nav-link text-dark" href="{{ route('home') }}#how-it-works">How It Works</a></li>
                <li class="nav-item"><a class="nav-link text-dark" href="{{ route('home') }}#pricing">Pricing</a></li>
                <li class="nav-item"><a class="nav-link text-dark {{ request()->routeIs('about') ? 'fw-bold text-danger' : '' }}" href="{{ route('about') }}">About</a></li>
                <li class="nav-item"><a class="nav-link text-dark {{ request()->routeIs('contact') ? 'fw-bold text-danger' : '' }}" href="{{ route('contact') }}">Contact</a></li>
            </ul>
            <div class="d-flex align-items-center gap-2 mt-3 mt-lg-0">
                @auth
                    <a href="{{ auth()->user()->dashboardRoute() }}" class="btn btn-rose btn-sm px-3">Open Dashboard</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-stone-outline btn-sm px-3">Login</a>
                    <a href="{{ route('register') }}" class="btn btn-rose btn-sm px-3">Start Free Trial</a>
                @endauth
            </div>
        </div>
    </div>
</nav>

<main>
    @if(session('success'))
        <div class="container mt-3">
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                {{ session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    @endif
    @yield('content')
</main>

<footer class="py-4 border-top bg-white mt-5">
    <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center small text-muted">
        <div>&copy; {{ date('Y') }} <strong>{{ $brandName ?? "EazyPrynt" }}</strong> &middot; Scan. Upload. Pay. Print.</div>
        <div class="d-flex gap-3 mt-2 mt-md-0">
            <a href="{{ route('about') }}" class="text-decoration-none text-muted">About</a>
            <a href="{{ route('contact') }}" class="text-decoration-none text-muted">Contact</a>
            <a href="{{ route('login') }}" class="text-decoration-none text-muted">Login</a>
            <a href="{{ route('register') }}" class="text-decoration-none text-muted">Register</a>
        </div>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
</body>
</html>
