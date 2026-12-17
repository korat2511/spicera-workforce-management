@extends('portal.layouts.app')

@section('title', 'Add Staff')

@section('content')
    <a href="{{ route('portal.staff.index') }}" class="text-sm text-muted hover:text-ink hover:underline">&larr; All staff</a>

    <form method="POST" action="{{ route('portal.staff.store') }}" class="mt-4">
        @csrf
        @include('portal.staff._form', ['staff' => null])

        <div class="mt-6">
            <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2 text-sm font-semibold text-white shadow-xs hover:bg-primary-700">
                Create Staff
            </button>
        </div>
    </form>
@endsection
