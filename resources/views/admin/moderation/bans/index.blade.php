{{--
    แอดมิน: แบนรายบทบาท (admin.moderation.bans.index)
    ตัวแปร: bans (paginator), showLifted, role
--}}
@extends('layouts.admin-v3')

@section('title', 'แบนผู้ซื้อ/ร้าน/ไรเดอร์')

@section('content')
@php $modCatalog = \App\Services\Moderation\PartyCatalog::class; @endphp
<div class="container mx-auto px-4 py-8">
    @include('admin.moderation.partials.nav', ['heading' => '⛔ แบนรายบทบาท'])

    <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- แบนใหม่ --}}
        <section class="rounded-xl bg-white p-6 shadow-lg dark:bg-gray-800 lg:col-span-1" x-data="{ busy: false }">
            <h2 class="mb-3 text-lg font-bold text-gray-900 dark:text-white">แบนผู้ใช้</h2>
            <form method="POST" action="{{ route('admin.moderation.bans.store') }}" class="space-y-3"
                  @submit="if (busy || ! confirm('ยืนยันแบนผู้ใช้นี้?')) { $event.preventDefault(); return; } busy = true">
                @csrf
                <div>
                    <label class="mb-1 block text-sm text-gray-600 dark:text-gray-300" for="ban-user">User ID</label>
                    <input id="ban-user" type="number" name="user_id" min="1" required value="{{ old('user_id') }}" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-sm text-gray-600 dark:text-gray-300" for="ban-role">บทบาท</label>
                    <select id="ban-role" name="role" required class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                        @foreach($modCatalog::ROLE_LABELS as $modRole => $modLabel)
                            <option value="{{ $modRole }}" @selected(old('role') === $modRole)>{{ $modLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm text-gray-600 dark:text-gray-300" for="ban-reason">เหตุผล</label>
                    <input id="ban-reason" type="text" name="reason" required minlength="3" maxlength="500" value="{{ old('reason') }}" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                </div>
                <div>
                    <label class="mb-1 block text-sm text-gray-600 dark:text-gray-300" for="ban-days">จำนวนวัน (เว้นว่าง = ถาวร)</label>
                    <input id="ban-days" type="number" name="days" min="1" max="3650" value="{{ old('days') }}" class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                </div>
                @if($errors->any())
                    <p class="rounded-lg bg-rose-50 p-2 text-sm text-rose-700 dark:bg-rose-900/30 dark:text-rose-200">{{ $errors->first() }}</p>
                @endif
                <button type="submit" :disabled="busy" class="min-h-[44px] w-full rounded-lg bg-gradient-to-r from-rose-500 to-red-600 px-4 py-2 font-semibold text-white shadow-lg disabled:opacity-60">แบน</button>
            </form>
        </section>

        {{-- รายการ --}}
        <section class="rounded-xl bg-white shadow-lg dark:bg-gray-800 lg:col-span-2">
            <div class="flex flex-wrap items-center gap-2 border-b border-gray-100 p-4 dark:border-gray-700">
                <a href="{{ route('admin.moderation.bans.index', ['role' => $role]) }}" class="rounded-lg px-3 py-1.5 text-sm font-semibold {{ ! $showLifted ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200' }}">ที่มีผลอยู่</a>
                <a href="{{ route('admin.moderation.bans.index', ['role' => $role, 'history' => 1]) }}" class="rounded-lg px-3 py-1.5 text-sm font-semibold {{ $showLifted ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200' }}">ทั้งหมด (รวมที่ปลดแล้ว)</a>
                <span class="mx-2 text-gray-300 dark:text-gray-600">|</span>
                @foreach(['' => 'ทุกบทบาท'] + $modCatalog::ROLE_LABELS as $modRole => $modLabel)
                    <a href="{{ route('admin.moderation.bans.index', array_filter(['role' => $modRole, 'history' => $showLifted ? 1 : null])) }}"
                       class="rounded-lg px-3 py-1.5 text-xs {{ (string) $role === (string) $modRole ? 'bg-purple-100 font-semibold text-purple-700 dark:bg-purple-900/40 dark:text-purple-200' : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700' }}">{{ $modLabel }}</a>
                @endforeach
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                    <thead class="bg-gray-50 dark:bg-gray-700">
                        <tr class="text-left text-xs font-medium uppercase text-gray-500 dark:text-gray-300">
                            <th class="px-4 py-3">ผู้ใช้</th>
                            <th class="px-4 py-3">บทบาท</th>
                            <th class="px-4 py-3">เหตุผล</th>
                            <th class="px-4 py-3">ถึง</th>
                            <th class="px-4 py-3">สถานะ</th>
                            <th class="px-4 py-3 text-right">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                        @forelse($bans as $modBan)
                            <tr>
                                <td class="px-4 py-3">
                                    <a class="font-semibold text-gray-900 hover:underline dark:text-gray-100" href="{{ route('admin.moderation.party', [$modBan->role, $modBan->user_id]) }}">{{ $modBan->user?->name ?? '#'.$modBan->user_id }}</a>
                                    <p class="text-xs text-gray-500">ID {{ $modBan->user_id }} · โดย {{ $modBan->admin?->name ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3 text-gray-700 dark:text-gray-200">{{ $modCatalog::roleLabel($modBan->role) }}</td>
                                <td class="px-4 py-3 text-gray-700 dark:text-gray-200">{{ $modBan->reason }}</td>
                                <td class="px-4 py-3 text-xs text-gray-500 dark:text-gray-400">{{ $modBan->banned_until?->format('d/m/Y H:i') ?? 'ถาวร' }}</td>
                                <td class="px-4 py-3 text-xs">
                                    @if($modBan->isActive())
                                        <span class="rounded-full bg-rose-100 px-2 py-0.5 font-semibold text-rose-700 dark:bg-rose-900/40 dark:text-rose-200">มีผล</span>
                                    @else
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-gray-600 dark:bg-gray-700 dark:text-gray-300">ปลดแล้ว {{ $modBan->lifted_at?->format('d/m/Y') }} {{ $modBan->lifter?->name ? 'โดย '.$modBan->lifter->name : '' }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if($modBan->isActive())
                                        <form method="POST" action="{{ route('admin.moderation.bans.lift') }}" x-data="{ busy: false }"
                                              @submit="if (busy || ! confirm('ยืนยันปลดแบน?')) { $event.preventDefault(); return; } busy = true">
                                            @csrf
                                            <input type="hidden" name="user_id" value="{{ $modBan->user_id }}">
                                            <input type="hidden" name="role" value="{{ $modBan->role }}">
                                            <button type="submit" :disabled="busy" class="font-semibold text-emerald-600 hover:underline disabled:opacity-60 dark:text-emerald-400">ปลดแบน</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-12 text-center text-gray-500 dark:text-gray-400">ไม่มีรายการแบน</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $bans->links() }}</div>
        </section>
    </div>
</div>
@endsection
