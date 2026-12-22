{{--
    แอดมิน: แบนรายบทบาท (admin.moderation.bans.index)
    ตัวแปร: bans (paginator), showLifted, role
--}}
@extends('layouts.admin-royal')

@section('title', 'แบนผู้ซื้อ/ร้าน/ไรเดอร์')

@section('own-errors', '1')

@section('content')
@php $modCatalog = \App\Services\Moderation\PartyCatalog::class; @endphp
<div class="">
    @include('admin.moderation.partials.nav', ['heading' => 'แบนรายบทบาท', 'icon' => 'fa-ban'])

    <div class="grid grid-cols-1 gap-4 md:gap-5 lg:grid-cols-3 items-start">
        {{-- แบนใหม่ --}}
        <section class="tr-card p-4 md:p-6">
            <h2 class="mb-3 text-lg font-bold text-tr-ink"><i class="fas fa-ban mr-2 text-tr-danger" aria-hidden="true"></i>แบนผู้ใช้</h2>
            <form method="POST" action="{{ route('admin.moderation.bans.store') }}" class="space-y-3"
                  data-confirm="ยืนยันแบนผู้ใช้นี้?" data-confirm-ok="แบน" data-confirm-tone="danger" data-once>
                @csrf
                <div>
                    <label class="mb-1 block text-sm text-tr-muted" for="ban-user">User ID</label>
                    <input id="ban-user" type="number" name="user_id" min="1" required value="{{ old('user_id') }}" class="tr-input">
                </div>
                <div>
                    <label class="mb-1 block text-sm text-tr-muted" for="ban-role">บทบาท</label>
                    <select id="ban-role" name="role" required class="tr-select">
                        @foreach($modCatalog::ROLE_LABELS as $modRole => $modLabel)
                            <option value="{{ $modRole }}" @selected(old('role') === $modRole)>{{ $modLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm text-tr-muted" for="ban-reason">เหตุผล</label>
                    <input id="ban-reason" type="text" name="reason" required minlength="3" maxlength="500" value="{{ old('reason') }}" class="tr-input">
                </div>
                <div>
                    <label class="mb-1 block text-sm text-tr-muted" for="ban-days">จำนวนวัน (เว้นว่าง = ถาวร)</label>
                    <input id="ban-days" type="number" name="days" min="1" max="3650" value="{{ old('days') }}" class="tr-input">
                </div>
                @if($errors->any())
                    <p class="rounded-lg p-2 text-sm text-tr-danger bg-tr-danger-soft">{{ $errors->first() }}</p>
                @endif
                <button type="submit" class="tr-btn tr-btn-danger tr-btn-block"><i class="fas fa-ban" aria-hidden="true"></i> แบน</button>
            </form>
        </section>

        {{-- รายการ --}}
        <section class="tr-card min-w-0 lg:col-span-2">
            @php
                $banTabs = [
                    ['label' => 'ที่มีผลอยู่', 'icon' => 'fa-ban', 'href' => route('admin.moderation.bans.index', array_filter(['role' => $role])), 'active' => ! $showLifted],
                    ['label' => 'ทั้งหมด (รวมที่ปลดแล้ว)', 'icon' => 'fa-clock-rotate-left', 'href' => route('admin.moderation.bans.index', array_filter(['role' => $role, 'history' => 1])), 'active' => (bool) $showLifted],
                ];
            @endphp
            <x-royal.tabs label="สถานะการแบน" :items="$banTabs" />
            <x-royal.toolbar :action="route('admin.moderation.bans.index')" :keep="['history']">
                <select name="role" class="tr-select" aria-label="บทบาท">
                    @foreach(['' => 'ทุกบทบาท'] + $modCatalog::ROLE_LABELS as $modRole => $modLabel)
                        <option value="{{ $modRole }}" @selected((string) $role === (string) $modRole)>{{ $modLabel }}</option>
                    @endforeach
                </select>
            </x-royal.toolbar>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                    <tr>
                            <th>ผู้ใช้</th>
                            <th>บทบาท</th>
                            <th>เหตุผล</th>
                            <th>ถึง</th>
                            <th>สถานะ</th>
                            <th class="act">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($bans as $modBan)
                            <tr>
                                <td data-label="ผู้ใช้">
                                    <a class="font-semibold text-tr-ink hover:underline" href="{{ route('admin.moderation.party', [$modBan->role, $modBan->user_id]) }}">{{ $modBan->user?->name ?? '#'.$modBan->user_id }}</a>
                                    <p class="text-xs text-tr-muted">ID {{ $modBan->user_id }} · โดย {{ $modBan->admin?->name ?? '-' }}</p>
                                </td>
                                <td data-label="บทบาท">{{ $modCatalog::roleLabel($modBan->role) }}</td>
                                <td data-label="เหตุผล">{{ $modBan->reason }}</td>
                                <td data-label="ถึง">{{ $modBan->banned_until?->format('d/m/Y H:i') ?? 'ถาวร' }}</td>
                                <td data-label="สถานะ">
                                    @if($modBan->isActive())
                                        <x-royal.status tone="danger" icon="fa-ban" label="มีผล" />
                                    @else
                                        <span class="rounded-full px-2 py-0.5 text-tr-muted bg-tr-sunken">ปลดแล้ว {{ $modBan->lifted_at?->format('d/m/Y') }} {{ $modBan->lifter?->name ? 'โดย '.$modBan->lifter->name : '' }}</span>
                                    @endif
                                </td>
                                <td class="act">
                                    @if($modBan->isActive())
                                        <form method="POST" action="{{ route('admin.moderation.bans.lift') }}"
                                              data-confirm="ยืนยันปลดแบน?" data-confirm-ok="ปลดแบน" data-once>
                                            @csrf
                                            <input type="hidden" name="user_id" value="{{ $modBan->user_id }}">
                                            <input type="hidden" name="role" value="{{ $modBan->role }}">
                                            <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-unlock" aria-hidden="true"></i> ปลดแบน</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6"><x-royal.empty icon="fa-ban" title="ไม่มีรายการแบน" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $bans->links('components.royal.pagination') }}</div>
        </section>
    </div>
</div>
@endsection
