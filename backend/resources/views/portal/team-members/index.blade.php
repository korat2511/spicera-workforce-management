@extends('portal.layouts.app')

@section('title', 'Team Members')

@php
    $roleStyles = [
        'owner' => ['Owner', 'bg-accent-50 text-accent-700'],
        'shop_admin' => ['Shop Admin', 'bg-primary-50 text-primary-600'],
        'location_manager' => ['Location Manager', 'bg-blue-50 text-info'],
    ];
@endphp

@section('content')
    <div class="mb-4 flex items-center justify-end">
        <a href="{{ route('portal.team-members.create') }}" class="flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-xs hover:bg-primary-700">
            <i data-lucide="user-plus" class="h-4 w-4"></i> Add Team Member
        </a>
    </div>

    <div class="overflow-hidden rounded-xl border border-line bg-white shadow-xs">
        <table class="w-full text-sm">
            <thead class="bg-canvas text-xs uppercase text-muted">
                <tr>
                    <th class="px-4 py-2 text-left">#</th>
                    <th class="px-4 py-2 text-left">Name</th>
                    <th class="px-4 py-2 text-left">Role</th>
                    <th class="px-4 py-2 text-left">Locations</th>
                    <th class="px-4 py-2 text-left">Status</th>
                    <th class="px-4 py-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-divider">
                @forelse ($teamMembers as $teamMember)
                    @php
                        $initials = collect(explode(' ', $teamMember->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
                        [$roleLabel, $roleClasses] = $roleStyles[$teamMember->role] ?? [ucfirst($teamMember->role), 'bg-canvas text-muted'];
                    @endphp
                    <tr>
                        <td class="px-4 py-3 text-muted">{{ $loop->iteration }}</td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <div class="flex h-8 w-8 flex-none items-center justify-center rounded-full bg-primary-50 text-xs font-semibold text-primary-600">
                                    {{ $initials ?: '?' }}
                                </div>
                                <div>
                                    <div class="font-medium text-ink">{{ $teamMember->name }}{{ $teamMember->isOwner() ? ' (You)' : '' }}</div>
                                    <div class="text-xs text-muted">{{ $teamMember->email }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium {{ $roleClasses }}">
                                {{ $roleLabel }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap gap-1">
                                @forelse ($teamMember->locations as $location)
                                    <span class="inline-flex rounded-full bg-canvas px-2 py-0.5 text-xs text-body">{{ $location->name }}</span>
                                @empty
                                    <span class="text-muted">—</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-medium {{ $teamMember->status === 'active' ? 'bg-green-50 text-success' : 'bg-canvas text-muted' }}">
                                {{ ucfirst($teamMember->status) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            @unless ($teamMember->isOwner())
                                <a href="{{ route('portal.team-members.edit', $teamMember) }}" class="text-sm font-medium text-primary-600 hover:underline">Edit</a>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-muted">No team members yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
