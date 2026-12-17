@extends('portal.layouts.app')

@section('title', $staff->full_name)

@section('content')
    <a href="{{ route('portal.staff.index') }}" class="text-sm text-muted hover:text-ink hover:underline">&larr; All staff</a>
    <div class="mb-4 mt-2 flex items-center justify-between">
        <p class="text-sm text-muted">{{ $staff->staff_code }}</p>
        <div class="flex items-center gap-3">
            <a href="{{ route('portal.reports.show', $staff) }}" class="text-sm font-medium text-primary-600 hover:underline">View payroll</a>
            <form method="POST" action="{{ route('portal.staff.status', $staff) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="status" value="{{ $staff->status === 'active' ? 'inactive' : 'active' }}">
                <button type="submit" class="rounded-lg border border-line px-3 py-1.5 text-sm font-medium text-body hover:bg-canvas">
                    {{ $staff->status === 'active' ? 'Deactivate' : 'Activate' }}
                </button>
            </form>
        </div>
    </div>

    <form method="POST" action="{{ route('portal.staff.update', $staff) }}">
        @csrf
        @method('PUT')
        @include('portal.staff._form', ['staff' => $staff])

        <div class="mt-6">
            <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-primary-700">
                Save Changes
            </button>
        </div>
    </form>
@endsection
