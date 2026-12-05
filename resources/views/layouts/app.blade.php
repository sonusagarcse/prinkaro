<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', '{{ $brandName ?? "EazyPrynt" }} – Scan. Upload. Pay. Print.')</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --pk-primary: #1e3a8a;
            --pk-secondary: #4f46e5;
            --pk-accent: #10b981;
            --pk-bg: #f8fafc;
            --pk-text: #0f172a;
        }
        body {
            background-color: var(--pk-bg);
            color: var(--pk-text);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .navbar-pk {
            background: linear-gradient(135deg, var(--pk-primary), var(--pk-secondary));
        }
        .btn-pk-primary {
            background-color: var(--pk-primary);
            border-color: var(--pk-primary);
            color: #fff;
        }
        .btn-pk-primary:hover {
            background-color: #172554;
            border-color: #172554;
            color: #fff;
        }
        .btn-pk-accent {
            background-color: var(--pk-accent);
            border-color: var(--pk-accent);
            color: #fff;
        }
        .card-pk {
            border: 0;
            border-radius: 1rem;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.06);
        }
        main {
            flex: 1;
        }
    </style>
    @stack('styles')
</head>
<body>
<nav class="navbar navbar-expand-lg navbar-dark navbar-pk shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2" href="{{ route('home') }}">
            <i class="bi bi-printer-fill"></i>
            <span>{{ $brandName ?? "EazyPrynt" }}</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#pkNavbar">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="pkNavbar">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item"><a class="nav-link" href="{{ route('home') }}#features">Features</a></li>
                <li class="nav-item"><a class="nav-link" href="{{ route('home') }}#how-it-works">How It Works</a></li>
                <li class="nav-item"><a class="nav-link" href="{{ route('home') }}#pricing">Pricing</a></li>
            </ul>
            <div class="d-flex align-items-center gap-2">
                @auth
                    <a href="{{ auth()->user()->dashboardRoute() }}" class="btn btn-light btn-sm fw-semibold">
                        <i class="bi bi-speedometer2 me-1"></i> Dashboard
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="btn btn-outline-light btn-sm">
                            <i class="bi bi-box-arrow-right me-1"></i> Logout
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn btn-outline-light btn-sm">Login</a>
                    <a href="{{ route('register') }}" class="btn btn-pk-accent btn-sm fw-semibold">Get Started</a>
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
        <div>&copy; {{ date('Y') }} <strong>{{ $brandName ?? "EazyPrynt" }}</strong>. Scan. Upload. Pay. Print.</div>
        <div class="mt-2 mt-md-0">Automated Digital Cyber Cafe &amp; Printing SaaS</div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
</body>
</html>
