{{--
    แอดมิน: รายงานข้ามฝ่ายทั้งหมด (admin.moderation.reports.index)
    ตัวแปร: reports (paginator), filters, counts (status => จำนวน), activeBans, blocksTotal
--}}
@extends('layouts.admin-v3')

@section('title', 'รายงานข้ามฝ่าย')

@section('content')
@php
    $modCatalog = \App\Services\Moderation\PartyCatalog::class;
    $modAllCategories = collect($modCatalog::CATEGORIES)
        ->flatMap(fn ($cats, $role) => collect($cats)->map(fn ($c, $key) => ['key' => $key, 'label' => $c[0]]))
        ->unique('key')->values();
@endphp
<div class="container mx-auto px-4 py-8">
    @include('admin.moderation.partials.nav', ['heading' => '🚩 รายงานข้ามฝ่าย'])

    {{-- สรุป --}}
    <div class="mb-6 grid grid-cols-2 gap-4 md:grid-cols-6">
        @foreach($modCatalog::STATUS_LABELS as $modStatus => $modLabel)
            <a href="{{ route('admin.moderation.reports.index', array_merge(request()->except('page'), ['status' => $modStatus])) }}"
               class="rounded-xl bg-white p-4 shadow-lg ring-1 ring-black/5 transition hover:-translate-y-0.5 dark:bg-gray-800 dark:ring-white/10 {{ $filters['status'] === $modStatus ? 'ring-2 ring-indigo-500' : '' }}">
                <p class="text-xs text-gray-500 dark:text-gray-400">{{ $modLabel }}</p>
                <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ number_format($counts[$modStatus] ?? 0) }}</p>
            </a>
        @endforeach
        <a href="{{ route('admin.moderation.bans.index') }}" class="rounded-xl bg-white p-4 shadow-lg ring-1 ring-black/5 dark:bg-gray-800 dark:ring-white/10">
            <p class="text-xs text-gray-500 dark:text-gray-400">แบนที่มีผล</p>
            <p class="text-2xl font-bold text-rose-600 dark:text-rose-400">{{ number_format($activeBans) }}</p>
        </a>
        <a href="{{ route('admin.moderation.blocks.index') }}" class="rounded-xl bg-white p-4 shadow-lg ring-1 ring-black/5 dark:bg-gray-800 dark:ring-white/10">
            <p class="text-xs text-gray-500 dark:text-gray-400">การบล็อก</p>
            <p class="text-2xl font-bold text-gray-900 dark:text-white">{{ number_format($blocksTotal) }}</p>
        </a>
    </div>

    {{-- ตัวกรอง --}}
    <form method="GET" action="{{ route('admin.moderation.reports.index') }}" class="mb-6 grid grid-cols-1 gap-3 rounded-xl bg-white p-4 shadow-lg dark:bg-gray-800 md:grid-cols-5">
        <select name="status" class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-white">
            <option value="">ทุกสถานะ</option>
            @foreach($modCatalog::STATUS_LABELS as $modStatus => $modLabel)
                <option value="{{ $modStatus }}" @selected($filters['status'] === $modStatus)>{{ $modLabel }}</option>
            @endforeach
        </select>
        <select name="role" class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-white">
            <option value="">ผู้ถูกรายงาน: ทุกบทบาท</option>
            @foreach($modCatalog::ROLE_LABELS as $modRole => $modLabel)
                <option value="{{ $modRole }}" @selected($filters['role'] === $modRole)>{{ $modLabel }}</option>
            @endforeach
        </select>
        <select name="category" class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-white">
            <option value="">ทุกหัวข้อ</option>
            @foreach($modAllCategories as $modCat)
                <option value="{{ $modCat['key'] }}" @selected($filters['category'] === $modCat['key'])>{{ $modCat['label'] }}</option>
            @endforeach
        </select>
        <input type="number" name="user_id" min="1" value="{{ $filters['user_id'] }}" placeholder="User ID (ผู้รายงาน/ผู้ถูกรายงาน)"
               class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-white">
        <div class="flex gap-2">
            <button type="submit" class="flex-1 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">กรอง</button>
            <a href="{{ route('admin.moderation.reports.index') }}" class="rounded-lg bg-gray-100 px-4 py-2 text-sm text-gray-700 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-200">ล้าง</a>
        </div>
    </form>

    {{-- ตาราง --}}
    <div class="overflow-hidden rounded-xl bg-white shadow-lg dark:bg-gray-800">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-700">
                    <tr class="text-left text-xs font-medium uppercase text-gray-500 dark:text-gray-300">
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">ผู้รายงาน</th>
                        <th class="px-4 py-3">ผู้ถูกรายงาน</th>
                        <th class="px-4 py-3">หัวข้อ</th>
                        <th class="px-4 py-3">คะแนน</th>
                        <th class="px-4 py-3">สถานะ</th>
                        <th class="px-4 py-3">เมื่อ</th>
                        <th class="px-4 py-3 text-right">จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($reports as $modReport)
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                            <td class="px-4 py-3 text-gray-500 dark:text-gray-400">{{ $modReport->id }}</td>
                            <td class="px-4 py-3 text-gray-900 dark:text-gray-100">
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $modCatalog::roleLabel($modReport->reporter_role) }}</span><br>
                                <a class="hover:underline" href="{{ route('admin.moderation.party', [$modReport->reporter_role, $modReport->reporter_user_id]) }}">{{ $modReport->reporter?->name ?? '#'.$modReport->reporter_user_id }}</a>
                            </td>
                            <td class="px-4 py-3 text-gray-900 dark:text-gray-100">
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $modCatalog::roleLabel($modReport->target_role) }}</span><br>
                                <a class="font-semibold hover:underline" href="{{ route('admin.moderation.party', [$modReport->target_role, $modReport->target_user_id]) }}">{{ $modReport->target?->name ?? '#'.$modReport->target_user_id }}</a>
                            </td>
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-200">{{ $modReport->category_label }}</td>
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-200">-{{ $modReport->penalty_points }}</td>
                            <td class="px-4 py-3">@include('admin.moderation.partials.status-pill', ['status' => $modReport->status])</td>
                            <td class="px-4 py-3 text-xs text-gray-500 dark:text-gray-400">{{ $modReport->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('admin.moderation.reports.show', $modReport) }}" class="font-semibold text-indigo-600 hover:underline dark:text-indigo-400">ตรวจ</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-12 text-center text-gray-500 dark:text-gray-400">ไม่มีรายงาน</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-6">{{ $reports->links() }}</div>
</div>
@endsection
