@extends('layouts.admin-royal')

@section('title', 'จัดการสมาชิก')

@php
    use Illuminate\Support\Str;

    // สถิติ: จำนวนสมาชิก/ใช้งาน นับจากผลค้นหาทั้งหมด · PV/รายได้ รวมเฉพาะหน้าปัจจุบัน
    $stTotal    = $members->total();
    $stActive   = $activeCount ?? $members->where('status', 'active')->count();
    $stPv       = $members->sum('total_pv');
    $stEarnings = $members->sum('total_earnings');

    $curStatus = request('status', '');

    // ข้อมูลสำหรับแผงรายละเอียด (client-side, ไม่ต้อง AJAX)
    $memberData = $members->getCollection()->map(function ($m) {
        $name = $m->user->name ?? '—';
        return [
            'id'        => $m->id,
            'name'      => $name,
            'code'      => $m->member_code,
            'initial'   => mb_strtoupper(mb_substr($name, 0, 1)),
            // ประเภทสมาชิกแทนชื่อแผน (ระบบใช้แผนเดียว — ป้ายแผนไม่บอกอะไรแล้ว)
            'type'      => $m->isBusiness() ? 'นักธุรกิจ' : 'ผู้บริโภค',
            'business'  => $m->isBusiness(),
            'pv'        => number_format($m->total_pv, 2),
            'earnings'  => number_format($m->total_earnings, 2),
            'refs'      => (int) $m->total_direct_referrals,
            'status'    => $m->status,
            'phone'     => $m->user->phone ?? '—',
            'email'     => $m->user->email ?? '—',
            'province'  => $m->user->city ?? ($m->user->state ?? '—'),
            'joined'    => optional($m->joined_at ?? $m->created_at)->locale('th')->translatedFormat('M Y'),
            'showUrl'   => route('admin.mlm.members.show', $m),
            'treeUrl'   => route('admin.mlm.members.genealogy', $m),
            'statusUrl' => route('admin.mlm.members.status', $m),
        ];
    })->values();

    // สถานะ → [ข้อความ, โทนสีของป้าย]
    $statusMeta = [
        'active'    => ['ใช้งาน', 'success'],
        'inactive'  => ['ไม่ใช้งาน', 'neutral'],
        'suspended' => ['ระงับ', 'danger'],
    ];
@endphp

@section('content')
<div class="space-y-4 md:space-y-5" x-data="tpMembers(@js($memberData))">

    <x-royal.page-header title="จัดการสมาชิก" icon="fa-users" sub="สมาชิกในสายงาน — เลือกชื่อเพื่อดูข้อมูลย่อ">
        <a href="{{ route('admin.mlm.members.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> เพิ่มสมาชิก</a>
    </x-royal.page-header>

    <x-royal.stats :items="[
        ['label' => 'สมาชิกทั้งหมด', 'value' => number_format($stTotal), 'icon' => 'fa-users', 'unit' => 'คน'],
        ['label' => 'ใช้งาน', 'value' => number_format($stActive), 'icon' => 'fa-circle-check', 'tone' => 'success', 'unit' => 'คน'],
        ['label' => 'PV (หน้านี้)', 'value' => number_format($stPv, 0), 'icon' => 'fa-gem'],
        ['label' => 'รายได้ (หน้านี้)', 'value' => '฿'.number_format($stEarnings, 0), 'icon' => 'fa-coins'],
    ]" />

    <div class="grid xl:grid-cols-3 gap-4 md:gap-5 items-start">
        {{-- ซ้าย: ค้นหา + กรอง + รายชื่อ --}}
        <section class="tr-card min-w-0">
            <div class="p-4 space-y-3 border-b border-tr-border">
                {{-- GET form — ตัดช่องว่างก่อนส่ง --}}
                <form method="GET" action="{{ route('admin.mlm.members.index') }}" class="space-y-2"
                      onsubmit="for (const el of this.elements) { if (el.name && !el.value) el.disabled = true; }">
                    <input type="hidden" name="status" value="{{ $curStatus }}">
                    <input type="search" name="search" value="{{ request('search') }}" placeholder="ค้นหาชื่อ · อีเมล · รหัสสมาชิก" aria-label="ค้นหาสมาชิก" class="tr-input">
                    <div class="flex gap-2">
                        <select name="member_type" class="tr-select flex-1 min-w-0" aria-label="ประเภทสมาชิก">
                            <option value="">ทุกประเภท</option>
                            <option value="consumer" @selected(request('member_type') === 'consumer')>ผู้บริโภค (ผังผู้บริโภคเท่านั้น)</option>
                            <option value="business" @selected(request('member_type') === 'business')>นักธุรกิจ (อยู่ในผังผู้บริหาร)</option>
                        </select>
                        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
                    </div>
                </form>

                {{-- สถานะ (ลิงก์ คงคำค้น/ประเภทเดิมไว้) --}}
                <div class="flex flex-wrap gap-2">
                    @foreach(['' => ['ทั้งหมด', 'fa-users'], 'active' => ['ใช้งาน', 'fa-circle-check'], 'suspended' => ['ระงับ', 'fa-ban'], 'inactive' => ['ไม่ใช้งาน', 'fa-circle-minus']] as $val => [$label, $chipIcon])
                        <a href="{{ request()->fullUrlWithQuery(['status' => $val === '' ? null : $val, 'page' => null]) }}"
                           class="tr-btn tr-btn-sm {{ $curStatus === $val ? 'tr-btn-primary' : '' }}" @if($curStatus === $val) aria-current="true" @endif>
                            <i class="fas {{ $chipIcon }}" aria-hidden="true"></i> {{ $label }}</a>
                    @endforeach
                </div>
            </div>

            <div class="max-h-[560px] overflow-y-auto">
                @forelse($memberData as $i => $m)
                    <button type="button" @click="select({{ $i }})"
                            class="w-full flex items-center gap-3 px-4 py-3 text-left border-b border-tr-line hover:bg-tr-raised"
                            :class="sel.id === {{ $m['id'] }} ? 'bg-tr-sunken' : ''" :aria-pressed="sel.id === {{ $m['id'] }}">
                        <span class="flex-none w-10 h-10 grid place-items-center rounded-full border border-tr-border bg-tr-raised text-tr-gold-ink font-semibold" aria-hidden="true">{{ $m['initial'] }}</span>
                        <span class="flex-1 min-w-0">
                            <span class="block font-semibold truncate">{{ $m['name'] }}</span>
                            <span class="block text-xs text-tr-muted tr-num">{{ $m['code'] }} · <i class="fas {{ $m['business'] ? 'fa-crown' : 'fa-leaf' }}" aria-hidden="true"></i> {{ $m['type'] }}</span>
                        </span>
                        <x-royal.status :value="$m['status']" :tone="$statusMeta[$m['status']][1] ?? 'neutral'" :label="$statusMeta[$m['status']][0] ?? $m['status']" />
                    </button>
                @empty
                    <x-royal.empty title="ไม่พบข้อมูลสมาชิก" icon="fa-users" />
                @endforelse
            </div>

            @if($members->hasPages())
                <div class="p-4 border-t border-tr-border">{{ $members->withQueryString()->links('components.royal.pagination') }}</div>
            @endif
        </section>

        {{-- ขวา: รายละเอียด --}}
        <section class="tr-card tr-card-body xl:col-span-2 xl:sticky xl:top-4 min-w-0" x-ref="detail" x-show="sel" x-cloak>
            <div class="flex items-center gap-4">
                <span class="flex-none w-16 h-16 grid place-items-center rounded-full border border-tr-border bg-tr-raised text-tr-gold-ink text-2xl font-bold" x-text="sel?.initial" aria-hidden="true"></span>
                <div class="flex-1 min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="m-0 text-xl font-semibold break-words" x-text="sel?.name"></h2>
                        <span class="tr-pill"><i class="fas" :class="sel?.business ? 'fa-crown' : 'fa-leaf'" aria-hidden="true"></i><span x-text="sel?.type"></span></span>
                    </div>
                    <div class="text-tr-muted text-sm tr-num"><span x-text="sel?.code"></span> · เข้าร่วม <span x-text="sel?.joined"></span></div>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 mt-4">
                <a :href="sel?.showUrl" class="tr-btn tr-btn-primary"><i class="fas fa-user" aria-hidden="true"></i> จัดการ</a>
                <a :href="sel?.treeUrl" class="tr-btn"><i class="fas fa-sitemap" aria-hidden="true"></i> ผังสายงาน</a>
                <button type="button" @click="toggleStatus()" class="tr-btn" :class="sel?.status === 'active' ? 'tr-btn-danger-outline' : ''">
                    <i class="fas" :class="sel?.status === 'active' ? 'fa-ban' : 'fa-circle-check'" aria-hidden="true"></i>
                    <span x-text="sel?.status === 'active' ? 'ระงับ' : 'เปิดใช้งาน'"></span>
                </button>
            </div>

            <dl class="grid grid-cols-1 sm:grid-cols-3 gap-3 mt-5">
                <div class="rounded-[10px] bg-tr-sunken p-3 text-center">
                    <dt class="text-xs text-tr-muted"><i class="fas fa-gem" aria-hidden="true"></i> PV สะสม</dt>
                    <dd class="m-0 text-lg font-bold tr-num" x-text="sel?.pv"></dd>
                </div>
                <div class="rounded-[10px] bg-tr-sunken p-3 text-center">
                    <dt class="text-xs text-tr-muted"><i class="fas fa-coins" aria-hidden="true"></i> รายได้</dt>
                    <dd class="m-0 text-lg font-bold tr-num">฿<span x-text="sel?.earnings"></span></dd>
                </div>
                <div class="rounded-[10px] bg-tr-sunken p-3 text-center">
                    <dt class="text-xs text-tr-muted"><i class="fas fa-users" aria-hidden="true"></i> ผู้แนะนำตรง</dt>
                    <dd class="m-0 text-lg font-bold tr-num" x-text="sel?.refs"></dd>
                </div>
            </dl>

            <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-4 mt-5 pt-5 border-t border-tr-line">
                <div>
                    <dt class="text-xs text-tr-muted"><i class="fas fa-phone" aria-hidden="true"></i> โทรศัพท์</dt>
                    <dd class="m-0 font-semibold tr-num" x-text="sel?.phone"></dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-xs text-tr-muted"><i class="fas fa-envelope" aria-hidden="true"></i> อีเมล</dt>
                    <dd class="m-0 font-semibold break-all" x-text="sel?.email"></dd>
                </div>
                <div>
                    <dt class="text-xs text-tr-muted"><i class="fas fa-location-dot" aria-hidden="true"></i> จังหวัด</dt>
                    <dd class="m-0 font-semibold" x-text="sel?.province"></dd>
                </div>
                <div>
                    <dt class="text-xs text-tr-muted"><i class="fas fa-circle-info" aria-hidden="true"></i> สถานะ</dt>
                    <dd class="m-0 font-semibold" :class="sel?.status === 'active' ? 'text-tr-success' : sel?.status === 'suspended' ? 'text-tr-danger' : 'text-tr-muted'"
                        x-text="sel?.status === 'active' ? 'ใช้งาน' : sel?.status === 'suspended' ? 'ระงับ' : 'ไม่ใช้งาน'"></dd>
                </div>
            </dl>
        </section>
    </div>
</div>

@push('scripts')
<script>
    function tpMembers(list) {
        return {
            members: list,
            sel: list.length ? list[0] : null,
            select(i) {
                this.sel = this.members[i];
                // จอแคบ: แผงรายละเอียดอยู่ใต้รายชื่อ → เลื่อนไปให้เห็น
                if (window.innerWidth < 1280) this.$nextTick(() => this.$refs.detail.scrollIntoView({ behavior: 'smooth', block: 'start' }));
            },
            async toggleStatus() {
                if (!this.sel) return;
                const next = this.sel.status === 'active' ? 'suspended' : 'active';
                if (next === 'suspended' && !await trAsk('ระงับสมาชิก ' + this.sel.name + ' (' + this.sel.code + ') ?', { ok: 'ระงับ', tone: 'danger' })) return;
                fetch(this.sel.statusUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ status: next }),
                })
                .then(r => r.json())
                .then(d => {
                    if (d && d.success) {
                        this.$dispatch('notify', { type: 'success', message: next === 'active' ? 'เปิดใช้งานสมาชิกแล้ว' : 'ระงับสมาชิกแล้ว' });
                        setTimeout(() => window.location.reload(), 700);
                    } else {
                        this.$dispatch('notify', { type: 'error', message: 'อัปเดตสถานะไม่สำเร็จ' });
                    }
                })
                .catch(() => this.$dispatch('notify', { type: 'error', message: 'เกิดข้อผิดพลาด' }));
            },
        };
    }
</script>
@endpush
@endsection
