@extends('portal.layouts.app')

@section('title', 'Log in')

@section('content')
    <div class="flex min-h-screen items-center justify-center bg-canvas px-4">
        <div class="w-full max-w-sm rounded-2xl border border-line bg-white p-8 shadow-md">
            <div class="mb-6 flex items-center gap-3">
                <div class="flex h-10 w-10 flex-none items-center justify-center rounded-[10px] bg-primary-500 text-[15px] font-bold text-white">SW</div>
                <div>
                    <h1 class="text-lg font-bold leading-tight text-ink">{{ config('app.name') }}</h1>
                    <p class="text-xs font-semibold uppercase tracking-[0.1em] text-accent-600">Team Portal</p>
                </div>
            </div>

            @if ($errors->any())
                <div class="mb-4 rounded-lg bg-red-50 px-4 py-2 text-sm text-danger">
                    {{ $errors->first() }}
                </div>
            @endif

            <form method="POST" action="{{ route('portal.login') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="email" class="block text-sm font-medium text-body">Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                           class="mt-1 w-full rounded-lg border border-line px-3 py-2 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                </div>
                <div>
                    <label for="password" class="block text-sm font-medium text-body">Password</label>
                    <input id="password" name="password" type="password" required
                           class="mt-1 w-full rounded-lg border border-line px-3 py-2 text-sm text-ink focus:border-primary-300 focus:outline-none focus:ring-2 focus:ring-primary-100">
                </div>
                <button type="submit"
                        class="w-full rounded-lg bg-primary-600 py-2 text-sm font-semibold text-white shadow-xs hover:bg-primary-700">
                    Log in
                </button>
            </form>
        </div>
    </div>
@endsection
