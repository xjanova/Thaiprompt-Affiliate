{{--
    แอดมิน: การบล็อกข้ามฝ่ายทั้งหมด (admin.moderation.blocks.index)
    ตัวแปร: blocks (paginator), userId, role
--}}
@extends('layouts.admin-v3')

@section('title', 'การบล็อกข้ามฝ่าย')

@section('content')
@php $modCatalog = \App\Services\Moderation\PartyCatalog::class; @endphp
<div class="container mx-auto px-4 py-8">
    @include('admin.moderation.partials.nav', ['heading' => '🚫 การบล็อกข้ามฝ่าย'])

    <form method="GET" action="{{ route('admin.moderation.blocks.index') }}" class="mb-6 grid grid-cols-1 gap-3 rounded-xl bg-white p-4 shadow-lg dark:bg-gray-800 md:grid-cols-4">
        <input type="number" name="user_id" min="1" value="{{ $userId }}" placeholder="User ID (ผู้บล็อก/ผู้ถูกบล็อก)" class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-white">
        <select name="role" class="rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-white">
            <option value="">ผู้ถูกบล็อก: ทุกบทบาท</option>
            @foreach($modCatalog::ROLE_LABELS as $modRole => $modLabel)
                <option value="{{ $modRole }}" @selected($role === $modRole)>{{ $modLabel }}</option>
            @endforeach
        </select>
        <button type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">กรอง</button>
        <a href="{{ route('admin.moderation.blocks.index') }}" class="rounded-lg bg-gray-100 px-4 py-2 text-center text-sm text-gray-700 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-200">ล้าง</a>
    </form>

    <div class="overflow-hidden rounded-xl bg-white shadow-lg dark:bg-gray-800">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-700">
                    <tr class="text-left text-xs font-medium uppercase text-gray-500 dark:text-gray-300">
                        <th class="px-4 py-3">ผู้บล็อก</th>
                        <th class="px-4 py-3"></th>
                        <th class="px-4 py-3">ผู้ถูกบล็อก</th>
                        <th class="px-4 py-3">เหตุผล</th>
                        <th class="px-4 py-3">เมื่อ</th>
                        <th class="px-4 py-3 text-right">จัดการ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse($blocks as $modBlock)
                        <tr>
                            <td class="px-4 py-3">
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $modCatalog::roleLabel($modBlock->blocker_role) }}</span><br>
                                <a class="text-gray-900 hover:underline dark:text-gray-100" href="{{ route('admin.moderation.party', [$modBlock->blocker_role, $modBlock->blocker_user_id]) }}">{{ $modBlock->blocker?->name ?? '#'.$modBlock->blocker_user_id }}</a>
                            </td>
                            <td class="px-2 py-3 text-gray-400">⛔→</td>
                            <td class="px-4 py-3">
                                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $modCatalog::roleLabel($modBlock->blocked_role) }}</span><br>
                                <a class="font-semibold text-gray-900 hover:underline dark:text-gray-100" href="{{ route('admin.moderation.party', [$modBlock->blocked_role, $modBlock->blocked_user_id]) }}">{{ $modBlock->blocked?->name ?? '#'.$modBlock->blocked_user_id }}</a>
                            </td>
                            <td class="px-4 py-3 text-gray-700 dark:text-gray-200">{{ $modBlock->reason ?? '-' }}</td>
                            <td class="px-4 py-3 text-xs text-gray-500 dark:text-gray-400">{{ $modBlock->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3 text-right">
                                <form method="POST" action="{{ route('admin.moderation.blocks.destroy', $modBlock) }}" x-data="{ busy: false }"
                                      @submit="if (busy || ! confirm('ลบการบล็อกนี้? ทั้งสองฝ่ายจะถูกจับคู่กันได้อีก')) { $event.preventDefault(); return; } busy = true">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" :disabled="busy" class="font-semibold text-rose-600 hover:underline disabled:opacity-60 dark:text-rose-400">ลบ</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500 dark:text-gray-400">ไม่มีการบล็อก</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-6">{{ $blocks->links() }}</div>
</div>
@endsection
