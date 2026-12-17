@php
    $tabGroup = null;
    $tabs = [];
    $navShop = $shop ?? null;
    $canManageStaff = $navShop && auth()->user()->can('manageStaff', $navShop);
    $canUpdateShop = $navShop && auth()->user()->can('update', $navShop);

    if (request()->routeIs('shop.cash-orders.*', 'shop.queue.*', 'shop.orders.*')) {
        $tabGroup = 'Orders & Print Queue';
        $pendingCashBadgeCount = $navShop
            ? \App\Models\Order::where('shop_id', $navShop->id)
                ->where('payment_mode', \App\Models\Order::MODE_CASH)
                ->where('approval_status', \App\Models\Order::APPROVAL_PENDING)
                ->whereNotIn('status', ['cancelled', 'rejected'])
                ->count()
            : 0;
        $tabs = [
            [
                'label' => 'Pending Cash',
                'icon' => 'bi-cash-coin',
                'url' => route('shop.cash-orders.pending'),
                'active' => request()->routeIs('shop.cash-orders.*'),
                'badge' => $pendingCashBadgeCount > 0 ? $pendingCashBadgeCount : null,
            ],
            [
                'label' => 'Live Print Queue',
                'icon' => 'bi-list-check',
                'url' => route('shop.queue.index'),
                'active' => request()->routeIs('shop.queue.*'),
            ],
            [
                'label' => 'All Orders',
                'icon' => 'bi-receipt',
                'url' => route('shop.orders.index'),
                'active' => request()->routeIs('shop.orders.*'),
            ],
        ];
    } elseif ($canManageStaff && request()->routeIs('shop.printers.*', 'shop.print-settings.*', 'shop.routing.*', 'shop.duplex.*')) {
        $tabGroup = 'Printers & Agent Setup';
        $tabs = [
            [
                'label' => 'Printers & Agent',
                'icon' => 'bi-printer',
                'url' => route('shop.printers.index'),
                'active' => request()->routeIs('shop.printers.*'),
            ],
            [
                'label' => 'Print & Duplex',
                'icon' => 'bi-sliders',
                'url' => route('shop.print-settings.edit'),
                'active' => request()->routeIs('shop.print-settings.*'),
            ],
            [
                'label' => 'Auto Routing (Advanced)',
                'icon' => 'bi-diagram-3',
                'url' => route('shop.routing.index'),
                'active' => request()->routeIs('shop.routing.*'),
            ],
            [
                'label' => 'Duplex Calibration (Advanced)',
                'icon' => 'bi-book-half',
                'url' => route('shop.duplex.index'),
                'active' => request()->routeIs('shop.duplex.*'),
            ],
        ];
    } elseif (request()->routeIs('shop.payments.*', 'shop.settlements.*', 'shop.merchant.*')) {
        $tabGroup = 'Payments & Payouts';
        $tabs[] = [
            'label' => 'Payments & Refunds',
            'icon' => 'bi-credit-card',
            'url' => route('shop.payments.index'),
            'active' => request()->routeIs('shop.payments.*'),
        ];
        if ($canManageStaff) {
            $tabs[] = [
                'label' => 'Settlements & Payouts',
                'icon' => 'bi-bank',
                'url' => route('shop.settlements.index'),
                'active' => request()->routeIs('shop.settlements.*'),
            ];
        }
        if ($canManageStaff) {
            $tabs[] = [
                'label' => 'Bank Payout KYC',
                'icon' => 'bi-person-vcard',
                'url' => route('shop.merchant.onboarding'),
                'active' => request()->routeIs('shop.merchant.*'),
            ];
        }
    } elseif (request()->routeIs('shop.license.*', 'shop.plans.*', 'shop.staff.*')) {
        $tabGroup = 'Plan, License & Team';
        $tabs[] = [
            'label' => 'License & Devices',
            'icon' => 'bi-key',
            'url' => route('shop.license.index'),
            'active' => request()->routeIs('shop.license.*'),
        ];
        $tabs[] = [
            'label' => 'Purchase / Upgrade Plan',
            'icon' => 'bi-bag-check',
            'url' => route('shop.plans.index'),
            'active' => request()->routeIs('shop.plans.*'),
        ];
        if ($canManageStaff) {
            $tabs[] = [
                'label' => 'Staff Accounts',
                'icon' => 'bi-person-badge',
                'url' => route('shop.staff.index'),
                'active' => request()->routeIs('shop.staff.*'),
            ];
        }
    } elseif (request()->routeIs('shop.reports.*', 'shop.reviews.*')) {
        $tabGroup = 'Reports & Reviews';
        $tabs[] = [
            'label' => 'Reports & CSV',
            'icon' => 'bi-bar-chart-line',
            'url' => route('shop.reports.index'),
            'active' => request()->routeIs('shop.reports.*'),
        ];
        if ($canManageStaff) {
            $tabs[] = [
                'label' => 'Share Review',
                'icon' => 'bi-star-half',
                'url' => route('shop.reviews.index'),
                'active' => request()->routeIs('shop.reviews.*'),
            ];
        }
    }
@endphp

@if($tabGroup && count($tabs) > 1)
    <div class="bg-white border rounded-3 p-2 mb-3 shadow-sm">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-1">
            <ul class="nav nav-pills nav-fill flex-grow-1 flex-sm-grow-0 gap-1" style="font-size: 0.875rem;">
                @foreach($tabs as $tab)
                    <li class="nav-item">
                        <a href="{{ $tab['url'] }}"
                           class="nav-link py-1 px-3 rounded-2 d-inline-flex align-items-center gap-1 {{ $tab['active'] ? 'active fw-semibold' : 'text-secondary' }}">
                            <i class="bi {{ $tab['icon'] }}"></i>
                            <span>{{ $tab['label'] }}</span>
                            @if(!empty($tab['badge']))
                                <span class="badge rounded-pill bg-danger ms-1">{{ $tab['badge'] }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
