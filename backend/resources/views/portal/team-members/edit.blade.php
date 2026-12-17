@extends('portal.layouts.app')

@section('title', $teamMember->name)

@section('content')
    <a href="{{ route('portal.team-members.index') }}" class="text-sm text-muted hover:text-ink hover:underline">&larr; All team members</a>
    <div class="mb-4 mt-2 flex items-center justify-between">
        <p class="text-sm text-muted">{{ $teamMember->email }}</p>
        <form method="POST" action="{{ route('portal.team-members.status', $teamMember) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="status" value="{{ $teamMember->status === 'active' ? 'inactive' : 'active' }}">
            <button type="submit" class="rounded-lg border border-line px-3 py-1.5 text-sm font-medium text-body hover:bg-canvas">
                {{ $teamMember->status === 'active' ? 'Deactivate' : 'Activate' }}
            </button>
        </form>
    </div>

    <form method="POST" action="{{ route('portal.team-members.update', $teamMember) }}">
        @csrf
        @method('PUT')
        @include('portal.team-members._form', ['teamMember' => $teamMember])

        <div class="mt-6">
            <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-primary-700">
                Save Changes
            </button>
        </div>
    </form>
@endsection
