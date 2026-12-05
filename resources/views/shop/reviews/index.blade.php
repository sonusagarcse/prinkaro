@extends('layouts.shop')

@section('title', 'Share Your Review – ' . $shop->name)
@section('page_title', 'Rate & Review {{ $brandName ?? "EazyPrynt" }}')

@section('content')
<div class="container py-3" style="max-width: 720px;">
    <div class="card card-pk p-4">
        <h5 class="fw-bold mb-1"><i class="bi bi-star-fill text-warning me-2"></i>Share Your Shop Experience</h5>
        <p class="text-muted small mb-4">Your verified shop review helps other cyber cafes and Xerox shops discover {{ $brandName ?? "EazyPrynt" }} and appears on our homepage.</p>

        <form method="POST" action="{{ route('shop.reviews.store') }}">
            @csrf
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Your Name</label>
                    <input type="text" name="reviewer_name" class="form-control" value="{{ old('reviewer_name', $review?->reviewer_name ?? auth()->user()->name) }}" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Star Rating</label>
                    <select name="rating" class="form-select" required>
                        @for($r = 5; $r >= 1; $r--)
                            <option value="{{ $r }}" @selected((int) old('rating', $review?->rating ?? 5) === $r)>
                                {{ $r }} Star{{ $r > 1 ? 's' : '' }} {{ str_repeat('★', $r) }}
                            </option>
                        @endfor
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Short Headline (Optional)</label>
                    <input type="text" name="title" class="form-control" value="{{ old('title', $review?->title) }}" placeholder="e.g. Zero WhatsApp chaos at my counter now!">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Your Review</label>
                    <textarea name="comment" rows="4" class="form-control" placeholder="Share how {{ $brandName ?? "EazyPrynt" }} helped your shop..." required>{{ old('comment', $review?->comment) }}</textarea>
                </div>
            </div>
            <div class="mt-4 d-flex justify-content-between align-items-center">
                <span class="small text-muted">Displayed as: <strong>{{ $shop->name }}</strong> ({{ $shop->city }})</span>
                <button type="submit" class="btn btn-pk-primary px-4">
                    {{ $review ? 'Update Review' : 'Publish Review' }}
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
