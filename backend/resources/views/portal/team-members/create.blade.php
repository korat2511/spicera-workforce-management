@extends('portal.layouts.app')

@section('title', 'Add Team Member')

@section('content')
    <a href="{{ route('portal.team-members.index') }}" class="text-sm text-muted hover:text-ink hover:underline">&larr; All team members</a>

    <form method="POST" action="{{ route('portal.team-members.store') }}" class="mt-4">
        @csrf
        @include('portal.team-members._form', ['teamMember' => null])

        <div class="mt-6">
            <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-primary-700">
                Add Team Member
            </button>
        </div>
    </form>
@endsection
