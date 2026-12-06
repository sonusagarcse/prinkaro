@extends('layouts.shop')

@section('title', 'Staff Management – ' . $shop->name)

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h3 class="fw-bold mb-0">Staff Management</h3>
            <p class="text-muted small mb-0">{{ $shop->name }}</p>
        </div>
        <a href="{{ route('shop.dashboard') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
        </a>
    </div>

    @if($errors->any())
        <div class="alert alert-danger small">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card card-pk p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold mb-0">Add Staff Member</h5>
                    <span class="badge bg-light text-dark border">{{ $staffMembers->count() }} / {{ $maxStaff ?? 10 }}</span>
                </div>
                @if(($maxStaff ?? 10) === 0)
                    <div class="alert alert-warning small mb-3">
                        Your current plan does not include Staff Accounts. <a href="{{ route('shop.plans.index') }}" class="fw-semibold">Upgrade to Professional</a> to add managers &amp; operators.
                    </div>
                @endif
                <form method="POST" action="{{ route('shop.staff.store') }}">
                    @csrf
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Full Name</label>
                        <input type="text" class="form-control" name="name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Email</label>
                        <input type="email" class="form-control" name="email" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Phone (Optional)</label>
                        <input type="text" class="form-control" name="phone">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Role</label>
                        <select class="form-select" name="role_slug" required>
                            @foreach($assignableRoles as $role)
                                <option value="{{ $role->slug }}">{{ $role->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-4">
                        <label class="form-label fw-semibold">Password</label>
                        <input type="password" class="form-control" name="password" required>
                    </div>
                    <button type="submit" class="btn btn-pk-primary w-100 fw-semibold">
                        <i class="bi bi-person-plus me-1"></i> Add Staff
                    </button>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card card-pk p-4">
                <h5 class="fw-bold mb-3">Shop Team ({{ $staffMembers->count() }})</h5>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($staffMembers as $member)
                                <tr>
                                    <td class="fw-semibold">{{ $member->user?->name }}</td>
                                    <td class="small text-muted">{{ $member->user?->email }}</td>
                                    <td><span class="badge bg-secondary">{{ $member->role?->name }}</span></td>
                                    <td>
                                        <span class="badge {{ $member->is_active ? 'bg-success' : 'bg-danger' }}">
                                            {{ $member->is_active ? 'Active' : 'Disabled' }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        @if((int) $member->user_id !== (int) $shop->owner_id)
                                            <form method="POST" action="{{ route('shop.staff.destroy', $member) }}" class="d-inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-outline-danger btn-sm" onclick="return confirm('Remove this staff member?')">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        @else
                                            <span class="text-muted small">Owner</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
