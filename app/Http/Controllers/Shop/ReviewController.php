<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Shop;
use App\Models\ShopReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $review = ShopReview::where('shop_id', $shop->id)->first();

        return view('shop.reviews.index', compact('shop', 'review'));
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Shop $shop */
        $shop = $request->attributes->get('current_shop');
        Gate::authorize('manageStaff', $shop);

        $validated = $request->validate([
            'reviewer_name' => ['required', 'string', 'max:120'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['nullable', 'string', 'max:120'],
            'comment' => ['required', 'string', 'min:10', 'max:600'],
        ]);

        $review = ShopReview::updateOrCreate(
            ['shop_id' => $shop->id],
            [
                'user_id' => $request->user()->id,
                'reviewer_name' => $validated['reviewer_name'],
                'shop_name_snapshot' => $shop->name,
                'city_snapshot' => $shop->city,
                'rating' => (int) $validated['rating'],
                'title' => $validated['title'] ?? null,
                'comment' => $validated['comment'],
                'is_approved' => true,
            ]
        );

        AuditLog::record('shop.review_submitted', $request->user(), $review, null, [
            'rating' => $review->rating,
            'shop_id' => $shop->id,
        ], $request);

        return back()->with('success', 'Thank you! Your review is now live on the PrintKaro homepage.');
    }
}
