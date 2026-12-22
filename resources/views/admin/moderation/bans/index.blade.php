{{--
    แอดมิน: แบนรายบทบาท (admin.moderation.bans.index)
    ตัวแปร: bans (paginator), showLifted, role
--}}
@extends('layouts.admin-v3')

@section('title', 'แบนผู้ซื้อ/ร้าน/ไรเดอร์')

@section('own-errors', '1')

@section('content')
@php $modCatalog = \App\Services\Moderation\PartyCatalog::class; @endphp
<div class="">
    @include('admin.moderation.partials.nav', ['heading' => '⛔ แบนรายบทบาท'])

    <div class="mb-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- แบนใหม่ --}}
        <section class="rounded-xl p-6 lg:col-span-1 bg-tr-surface" x-data="{ busy: false }">
            <h2 class="mb-3 text-lg font-bold text-tr-ink">แบนผู้ใช้</h2>
            <form method="POST" action="{{ route('admin.moderation.bans.store') }}" class="space-y-3"
                  @submit="if (busy || ! confirm('ยืนยันแบนผู้ใช้นี้?')) { $event.preventDefault(); return; } busy = true">
                @csrf
                <div>
                    <label class="mb-1 block text-sm text-tr-muted" for="ban-user">User ID</label>
                    <input id="ban-user" type="number" name="user_id" min="1" required value="{{ old('user_id') }}" class="w-full rounded-lg border-tr-field">
                </div>
                <div>
                    <label class="mb-1 block text-sm text-tr-muted" for="ban-role">บทบาท</label>
                    <select id="ban-role" name="role" required class="w-full rounded-lg border-tr-field">
                        @foreach($modCatalog::ROLE_LABELS as $modRole => $modLabel)
                            <option value="{{ $modRole }}" @selected(old('role') === $modRole)>{{ $modLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm text-tr-muted" for="ban-reason">เหตุผล</label>
                    <input id="ban-reason" type="text" name="reason" required minlength="3" maxlength="500" value="{{ old('reason') }}" class="w-full rounded-lg border-tr-field">
                </div>
                <div>
                    <label class="mb-1 block text-sm text-tr-muted" for="ban-days">จำนวนวัน (เว้นว่าง = ถาวร)</label>
                    <input id="ban-days" type="number" name="days" min="1" max="3650" value="{{ old('days') }}" class="w-full rounded-lg border-tr-field">
                </div>
                @if($errors->any())
                    <p class="rounded-lg p-2 text-sm text-tr-danger bg-tr-danger-soft">{{ $errors->first() }}</p>
                @endif
                <button type="submit" :disabled="busy" class="min-h-[44px] w-full rounded-lg px-4 py-2 font-semibold text-white disabled:opacity-60 bg-tr-danger-fill">แบน</button>
            </form>
        </section>

        {{-- รายการ --}}
        <section class="rounded-xl lg:col-span-2 bg-tr-surface">
            <div class="flex flex-wrap items-center gap-2 border-b border-tr-border p-4">
                <a href="{{ route('admin.moderation.bans.index', ['role' => $role]) }}" class="rounded-lg px-3 py-1.5 text-sm font-semibold {{ ! $showLifted ? 'text-white bg-tr-info-fill' : 'text-tr-ink bg-tr-sunken' }}">ที่มีผลอยู่</a>
                <a href="{{ route('admin.moderation.bans.index', ['role' => $role, 'history' => 1]) }}" class="rounded-lg px-3 py-1.5 text-sm font-semibold {{ $showLifted ? 'text-white bg-tr-info-fill' : 'text-tr-ink bg-tr-sunken' }}">ทั้งหมด (รวมที่ปลดแล้ว)</a>
                <span class="mx-2 text-tr-muted">|</span>
                @foreach(['' => 'ทุกบทบาท'] + $modCatalog::ROLE_LABELS as $modRole => $modLabel)
                    <a href="{{ route('admin.moderation.bans.index', array_filter(['role' => $modRole, 'history' => $showLifted ? 1 : null])) }}"
                       class="rounded-lg px-3 py-1.5 text-xs {{ (string) $role === (string) $modRole ? 'font-semibold text-tr-gold-ink bg-tr-raised' : 'text-tr-muted hover:bg-tr-sunken' }}">{{ $modLabel }}</a>
                @endforeach
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-tr-line text-sm">
                    <thead class="bg-tr-sunken">
                        <tr class="text-left text-xs font-medium uppercase text-tr-muted">
                            <th class="px-4 py-3">ผู้ใช้</th>
                            <th class="px-4 py-3">บทบาท</th>
                            <th class="px-4 py-3">เหตุผล</th>
                            <th class="px-4 py-3">ถึง</th>
                            <th class="px-4 py-3">สถานะ</th>
                            <th class="px-4 py-3 text-right">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-tr-line">
                        @forelse($bans as $modBan)
                            <tr>
                                <td class="px-4 py-3">
                                    <a class="font-semibold text-tr-ink hover:underline" href="{{ route('admin.moderation.party', [$modBan->role, $modBan->user_id]) }}">{{ $modBan->user?->name ?? '#'.$modBan->user_id }}</a>
                                    <p class="text-xs text-tr-muted">ID {{ $modBan->user_id }} · โดย {{ $modBan->admin?->name ?? '-' }}</p>
                                </td>
                                <td class="px-4 py-3 text-tr-ink">{{ $modCatalog::roleLabel($modBan->role) }}</td>
                                <td class="px-4 py-3 text-tr-ink">{{ $modBan->reason }}</td>
                                <td class="px-4 py-3 text-xs text-tr-muted">{{ $modBan->banned_until?->format('d/m/Y H:i') ?? 'ถาวร' }}</td>
                                <td class="px-4 py-3 text-xs">
                                    @if($modBan->isActive())
                                        <span class="rounded-full px-2 py-0.5 font-semibold text-tr-danger bg-tr-danger-soft">มีผล</span>
                                    @else
                                        <span class="rounded-full px-2 py-0.5 text-tr-muted bg-tr-sunken">ปลดแล้ว {{ $modBan->lifted_at?->format('d/m/Y') }} {{ $modBan->lifter?->name ? 'โดย '.$modBan->lifter->name : '' }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    @if($modBan->isActive())
                                        <form method="POST" action="{{ route('admin.moderation.bans.lift') }}" x-data="{ busy: false }"
                                              @submit="if (busy || ! confirm('ยืนยันปลดแบน?')) { $event.preventDefault(); return; } busy = true">
                                            @csrf
                                            <input type="hidden" name="user_id" value="{{ $modBan->user_id }}">
                                            <input type="hidden" name="role" value="{{ $modBan->role }}">
                                            <button type="submit" :disabled="busy" class="font-semibold text-tr-success hover:underline disabled:opacity-60">ปลดแบน</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-12 text-center text-tr-muted">ไม่มีรายการแบน</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $bans->links('components.royal.pagination') }}</div>
        </section>
    </div>
</div>
@endsection
