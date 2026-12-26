<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Super Admin – ' . ($brandName ?? 'EazyPrynt'))</title>
    @if(!empty($brandFaviconUrl))
        <link rel="icon" href="{{ $brandFaviconUrl }}">
    @endif
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --pk-indigo: #4338ca;
            --pk-blue: #2563eb;
            --pk-emerald: #059669;
            --pk-text: #0f172a;
        }
        * { box-sizing: border-box; }
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            color: var(--pk-text);
            margin: 0;
            min-height: 100vh;
            background:
                radial-gradient(circle at 10% 15%, rgba(99, 102, 241, 0.16), transparent 40%),
                radial-gradient(circle at 88% 12%, rgba(16, 185, 129, 0.14), transparent 36%),
                radial-gradient(circle at 75% 85%, rgba(59, 130, 246, 0.14), transparent 42%),
                #eef2f9;
            background-attachment: fixed;
        }
        .admin-shell { display: flex; min-height: 100vh; }
        .admin-sidebar {
            width: 264px;
            background: rgba(15, 23, 42, 0.92);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border-right: 1px solid rgba(255, 255, 255, 0.08);
            color: #e2e8f0;
            position: fixed;
            top: 0; bottom: 0; left: 0;
            z-index: 1040;
            display: flex;
            flex-direction: column;
            transition: transform 0.25s ease;
            box-shadow: 6px 0 30px rgba(15, 23, 42, 0.18);
        }
        .admin-brand {
            height: 66px;
            padding: 0 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            color: #fff;
            font-weight: 700;
            font-size: 1.15rem;
            text-decoration: none;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }
        .admin-brand-badge {
            width: 38px; height: 38px;
            border-radius: 12px;
            background: linear-gradient(135deg, #4f46e5, #06b6d4);
            display: inline-flex; align-items: center; justify-content: center;
            box-shadow: 0 6px 16px rgba(79, 70, 229, 0.45);
        }
        .admin-nav { flex: 1; overflow-y: auto; padding: 14px 12px 24px; }
        .admin-nav-label {
            font-size: 0.68rem; text-transform: uppercase; letter-spacing: 0.09em;
            color: #94a3b8; font-weight: 600; padding: 12px 12px 6px;
        }
        .admin-nav-link {
            display: flex; align-items: center; gap: 12px;
            padding: 10px 14px; border-radius: 12px;
            color: #cbd5e1; text-decoration: none;
            font-size: 0.9rem; font-weight: 500; margin-bottom: 4px;
            transition: all 0.2s ease;
        }
        .admin-nav-link i { font-size: 1.05rem; width: 20px; text-align: center; }
        .admin-nav-link:hover { background: rgba(255, 255, 255, 0.08); color: #fff; }
        .admin-nav-link.active {
            background: linear-gradient(135deg, rgba(79, 70, 229, 0.92), rgba(37, 99, 235, 0.92));
            color: #fff;
            box-shadow: 0 6px 18px rgba(79, 70, 229, 0.4);
        }
        .admin-main { flex: 1; margin-left: 264px; display: flex; flex-direction: column; min-width: 0; }
        .admin-topbar {
            height: 66px;
            background: rgba(255, 255, 255, 0.72);
            backdrop-filter: blur(14px);
            -webkit-backdrop-filter: blur(14px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.7);
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.05);
            display: flex; align-items: center; justify-content: space-between;
            padding: 0 24px; position: sticky; top: 0; z-index: 1020;
        }
        .admin-content { padding: 24px; flex: 1; }
        .glass-card, .card-pk {
            background: rgba(255, 255, 255, 0.74);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.75);
            border-radius: 18px;
            box-shadow: 0 8px 32px rgba(15, 23, 42, 0.07);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .glass-kpi:hover {
            transform: translateY(-3px);
            box-shadow: 0 14px 36px rgba(30, 58, 138, 0.12);
        }
        .md-glass-icon {
            width: 50px; height: 50px; border-radius: 14px;
            display: inline-flex; align-items: center; justify-content: center;
            font-size: 1.35rem; color: #fff; flex-shrink: 0;
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.14);
        }
        .grad-indigo { background: linear-gradient(135deg, #4f46e5, #6366f1); }
        .grad-emerald { background: linear-gradient(135deg, #059669, #10b981); }
        .grad-blue { background: linear-gradient(135deg, #1d4ed8, #3b82f6); }
        .grad-cyan { background: linear-gradient(135deg, #0891b2, #06b6d4); }
        .grad-amber { background: linear-gradient(135deg, #d97706, #f59e0b); }
        .grad-rose { background: linear-gradient(135deg, #e11d48, #f43f5e); }
        .btn-pk-primary {
            background: linear-gradient(135deg, #4338ca, #2563eb);
            border: 0; color: #fff;
            box-shadow: 0 4px 14px rgba(37, 99, 235, 0.3);
        }
        .btn-pk-primary:hover { color: #fff; opacity: 0.94; }
        @media (max-width: 991.98px) {
            .admin-sidebar { transform: translateX(-100%); }
            .admin-sidebar.open { transform: translateX(0); }
            .admin-main { margin-left: 0; }
        }
    </style>
    @stack('styles')
</head>
<body>
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar">
        @php $adminLogoUrl = $dashboardBrandLogoUrl ?: $brandLogoUrl; @endphp
        <a href="{{ route('admin.dashboard') }}" class="admin-brand {{ !empty($adminLogoUrl) ? 'justify-content-center' : '' }}">
            @if(!empty($adminLogoUrl))
                <img src="{{ $adminLogoUrl }}" alt="{{ $brandName ?? 'EazyPrynt' }}" style="height: 36px; width: auto; max-width: 190px; object-fit: contain; border-radius: 6px;">
            @else
                <span class="admin-brand-badge"><i class="bi bi-shield-check"></i></span>
                <div>{{ $brandName ?? "EazyPrynt" }}</div>
            @endif
        </a>
        <div class="admin-nav">
            <div class="admin-nav-label">Overview</div>
            <a href="{{ route('admin.dashboard') }}" class="admin-nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">
                <i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span>
            </a>
            <a href="{{ route('admin.analytics.index') }}" class="admin-nav-link {{ request()->routeIs('admin.analytics.*') ? 'active' : '' }}">
                <i class="bi bi-bar-chart-line-fill"></i><span>Shop &amp; Order Analytics</span>
            </a>

            <div class="admin-nav-label">Tenants &amp; Licensing</div>
            <a href="{{ route('admin.shops.index') }}" class="admin-nav-link {{ request()->routeIs('admin.shops.*') ? 'active' : '' }}">
                <i class="bi bi-shop"></i><span>Registered Shops</span>
            </a>
            <a href="{{ route('admin.licenses.index') }}" class="admin-nav-link {{ request()->routeIs('admin.licenses.index') ? 'active' : '' }}">
                <i class="bi bi-key-fill"></i><span>Licenses &amp; Devices</span>
            </a>
            <a href="{{ route('admin.licenses.transfers.index') }}" class="admin-nav-link {{ request()->routeIs('admin.licenses.transfers.*') ? 'active' : '' }}">
                <i class="bi bi-arrow-left-right"></i><span>Transfer Requests</span>
            </a>
            <a href="{{ route('admin.plans.index') }}" class="admin-nav-link {{ request()->routeIs('admin.plans.*') ? 'active' : '' }}">
                <i class="bi bi-layers-fill"></i><span>Subscription Plans</span>
            </a>
            <a href="{{ route('admin.customers.index') }}" class="admin-nav-link {{ request()->routeIs('admin.customers.*') ? 'active' : '' }}">
                <i class="bi bi-people-fill"></i><span>Customers</span>
            </a>
            <div class="admin-nav-label">Payments &amp; KYC</div>
            <a href="{{ route('admin.settlements.index') }}" class="admin-nav-link {{ request()->routeIs('admin.settlements.*') ? 'active' : '' }}">
                <i class="bi bi-cash-coin"></i><span>Manual Settlements</span>
            </a>
            <a href="{{ route('admin.finance.index') }}" class="admin-nav-link {{ request()->routeIs('admin.finance.*') ? 'active' : '' }}">
                <i class="bi bi-bank2"></i><span>Finance &amp; Revenue</span>
            </a>
            <a href="{{ route('admin.kyc.index') }}" class="admin-nav-link {{ request()->routeIs('admin.kyc.*') ? 'active' : '' }}">
                <i class="bi bi-person-vcard"></i><span>Merchant KYC Details</span>
            </a>
            <a href="{{ route('admin.razorpay.index') }}" class="admin-nav-link {{ request()->routeIs('admin.razorpay.*') ? 'active' : '' }}">
                <i class="bi bi-credit-card-2-front"></i><span>Payment Gateway</span>
            </a>

            <div class="admin-nav-label">Website &amp; Support</div>
            <a href="{{ route('admin.cms.index') }}" class="admin-nav-link {{ request()->routeIs('admin.cms.*') ? 'active' : '' }}">
                <i class="bi bi-layout-text-window-reverse"></i><span>Frontend CMS</span>
            </a>
            <a href="{{ route('admin.inquiries.index') }}" class="admin-nav-link {{ request()->routeIs('admin.inquiries.*') ? 'active' : '' }}">
                <i class="bi bi-chat-left-text"></i><span>Contact Inquiries</span>
            </a>

            <div class="admin-nav-label">System &amp; Security</div>
            <a href="{{ route('admin.broadcasts.index') }}" class="admin-nav-link {{ request()->routeIs('admin.broadcasts.*') ? 'active' : '' }}">
                <i class="bi bi-megaphone"></i><span>Agent Broadcasts</span>
            </a>
            <a href="{{ route('admin.audit-logs.index') }}" class="admin-nav-link {{ request()->routeIs('admin.audit-logs.*') ? 'active' : '' }}">
                <i class="bi bi-journal-text"></i><span>Audit Logs</span>
            </a>
            <a href="{{ route('admin.settings') }}" class="admin-nav-link {{ request()->routeIs('admin.settings*') ? 'active' : '' }}">
                <i class="bi bi-sliders"></i><span>Platform Settings</span>
            </a>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-light btn-sm d-lg-none" type="button" onclick="document.getElementById('adminSidebar').classList.toggle('open')">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <div class="fw-bold">{{ $brandName ?? "EazyPrynt" }} SaaS Control Center</div>
                    <div class="small text-muted d-none d-sm-block">Multi-Tenant Platform Administration</div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle py-2 px-3 d-none d-sm-inline">
                    <i class="bi bi-person-circle me-1"></i>{{ auth()->user()->displayName() }}
                </span>
                <form method="POST" action="{{ route('logout') }}" class="d-inline">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill px-3">
                        <i class="bi bi-box-arrow-right me-1"></i>Logout
                    </button>
                </form>
            </div>
        </header>

        <main class="admin-content">
            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show glass-card border-0 mb-4" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger alert-dismissible fade show glass-card border-0 mb-4" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show glass-card border-0 mb-4" role="alert">
                    @if($errors->count() === 1)
                        <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ $errors->first() }}
                    @else
                        <ul class="mb-0 small">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@stack('scripts')
@include('partials.form-submit-guard')
</body>
</html>
