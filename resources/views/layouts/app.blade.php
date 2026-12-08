<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', ($brandName ?? 'EazyPrynt') . ' – Scan. Upload. Pay. Print.')</title>
    @include('partials.seo-head', [
        'seoTitle' => trim(View::yieldContent('title', ($brandName ?? 'EazyPrynt') . ' – Scan. Upload. Pay. Print.')),
        'seoDescription' => trim(View::yieldContent('meta_description', $site['seo_home_description'] ?? '')),
        'seoRobots' => trim(View::yieldContent('robots', 'index, follow')),
        'seoCanonical' => trim(View::yieldContent('canonical', url()->current())),
    ])
    @if(!empty($brandFaviconUrl))
        <link rel="icon" href="{{ $brandFaviconUrl }}">
    @endif
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --pk-primary: #0B3B8C;
            --pk-blue: #1976FF;
            --pk-accent: #FF6A00;
            --pk-light-blue: #E8F1FF;
            --pk-bg: #F8FAFF;
            --pk-border: #dbe6f7;
            --pk-text: #1F2937;
        }
        body {
            background-color: var(--pk-bg);
            color: var(--pk-text);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        h1, h2, h3, h4, h5, h6, .navbar-brand {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        .navbar-pk {
            background: rgba(255, 255, 255, 0.94);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            border-bottom: 1px solid var(--pk-border);
        }
        .navbar-pk .nav-link {
            color: var(--pk-text);
            font-weight: 500;
            font-size: 0.92rem;
            position: relative;
            padding-bottom: 4px;
            transition: color 0.2s ease;
        }
        .navbar-pk .nav-link:hover {
            color: var(--pk-accent);
        }
        .navbar-pk .nav-link::after {
            content: '';
            position: absolute;
            left: 0.5rem;
            right: 0.5rem;
            bottom: 0;
            height: 2px;
            background: var(--pk-accent);
            border-radius: 999px;
            transform: scaleX(0);
            transition: transform 0.2s ease;
        }
        .navbar-pk .nav-link:hover::after {
            transform: scaleX(1);
        }
        .pk-brand-badge {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: linear-gradient(135deg, var(--pk-primary), var(--pk-blue));
            color: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .btn-pk-primary {
            background-color: var(--pk-primary);
            border-color: var(--pk-primary);
            color: #fff;
        }
        .btn-pk-primary:hover {
            background-color: #082d6b;
            border-color: #082d6b;
            color: #fff;
        }
        .btn-pk-accent {
            background-color: var(--pk-accent);
            border-color: var(--pk-accent);
            color: #fff;
            font-weight: 600;
        }
        .btn-pk-accent:hover {
            background-color: #e55f00;
            border-color: #e55f00;
            color: #fff;
        }
        .card-pk {
            background: #ffffff;
            border: 1px solid var(--pk-border);
            border-radius: 1rem;
            box-shadow: 0 8px 28px -14px rgba(11, 59, 140, 0.12);
        }
        main {
            flex: 1;
        }
    </style>
    @stack('styles')
</head>
<body>
@include('partials.announcement-banner')
<nav class="navbar navbar-expand-lg navbar-light navbar-pk sticky-top py-2">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="{{ route('home') }}" style="color: var(--pk-primary);">
            @if(!empty($brandLogoUrl))
                <img src="{{ $brandLogoUrl }}" alt="{{ $brandName ?? 'EazyPrynt' }}" style="height: 36px; width: auto; max-width: 180px; object-fit: contain;">
            @else
                <span class="pk-brand-badge"><i class="bi bi-qr-code-scan"></i></span>
                <span>{{ $brandName ?? "EazyPrynt" }}</span>
            @endif
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#pkNavbar">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="pkNavbar">
            <ul class="navbar-nav mx-auto gap-lg-3 mb-2 mb-lg-0">
                <li class="nav-item"><a class="nav-link" href="{{ route('home') }}#how-it-works">How It Works</a></li>
                <li class="nav-item"><a class="nav-link" href="{{ route('home') }}#compare">Compare</a></li>
                <li class="nav-item"><a class="nav-link" href="{{ route('home') }}#pricing">Pricing</a></li>
                <li class="nav-item"><a class="nav-link" href="{{ route('about') }}">About</a></li>
            </ul>
            <div class="d-flex align-items-center gap-2">
                @auth
                    <a href="{{ auth()->user()->dashboardRoute() }}" class="btn btn-sm fw-semibold px-3 rounded-pill" style="background: var(--pk-light-blue); color: var(--pk-primary);">
                        <i class="bi bi-grid-1x2 me-1"></i> Dashboard
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary btn-sm px-3 rounded-pill">
                            Logout
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn btn-outline-primary btn-sm px-3 rounded-pill">Login</a>
                    <a href="{{ route('register') }}" class="btn btn-pk-accent btn-sm px-3 rounded-pill">Get Started</a>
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

<footer class="bg-white border-top py-4 mt-5">
    <div class="container d-flex flex-column flex-md-row justify-content-between align-items-center text-muted small">
        <div>&copy; {{ date('Y') }} <strong style="color: var(--pk-primary);">{{ $brandName ?? "EazyPrynt" }}</strong> &middot; Scan. Upload. Pay. Print.</div>
        <div class="mt-2 mt-md-0">Automated Digital Cyber Cafe &amp; Printing SaaS</div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
</body>
</html>
