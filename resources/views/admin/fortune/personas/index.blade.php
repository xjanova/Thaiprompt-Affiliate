@extends('layouts.admin-royal')

@section('title', 'บุคลิกลูกค้า')

@section('content')
{{-- บุคลิกลูกค้าที่บอทจำได้: ตัวเลขสรุป → การกระจายระดับ → ตัวกรอง + ตาราง (แท็บ = ระดับ rarity) --}}
@php
    // ป้าย rarity / ช่องทาง — ไม่ใช้อีโมจิและ class สีจากโมเดล
    $tpRar = ['legendary' => ['ตำนาน', 'warning', 'fa-crown'], 'epic' => ['มหากาฬ', 'info', 'fa-gem'], 'rare' => ['หายาก', 'success', 'fa-star'], 'common' => ['ทั่วไป', 'neutral', 'fa-leaf']];
    $tpPlat = ['facebook' => ['Facebook', 'fab fa-facebook-f'], 'line' => ['LINE', 'fab fa-line'], 'telegram' => ['Telegram', 'fab fa-telegram']];
    $tpQuery = fn (array $over) => route('admin.fortune.personas.index', array_filter(array_merge([
        'search' => $filters['search'], 'platform' => $filters['platform'], 'sort' => $filters['sort'],
        'rarity' => $filters['rarity'], 'tag' => $filters['tag'],
    ], $over)));
    $tpTabs = [['label' => 'ทั้งหมด', 'href' => $tpQuery(['rarity' => null]), 'active' => ! $filters['rarity'], 'icon' => 'fa-list', 'count' => $stats['total']]];
    foreach ($tpRar as $key => [$label, , $icon]) {
        // จำนวนต่อระดับคำนวณจากตัวอย่าง 500 รายล่าสุด — แสดงเฉพาะเมื่อนับครบทุกคน
        $tpTabs[] = ['label' => $label, 'href' => $tpQuery(['rarity' => $key]), 'active' => $filters['rarity'] === $key, 'icon' => $icon, 'count' => $stats['total'] <= 500 ? $stats['rarity_dist'][$key] : null];
    }
@endphp
<x-royal.page-header title="บุคลิกลูกค้า" icon="fa-id-badge" sub="บุคลิก/นิสัยลูกค้าที่บอทจำไว้ใช้ปรับน้ำเสียงการคุย">
    <a href="{{ route('admin.fortune.users.index') }}" class="tr-btn"><i class="fas fa-users" aria-hidden="true"></i> ผู้ใช้ดูดวง</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'บุคลิกทั้งหมด', 'value' => number_format($stats['total']), 'unit' => 'คน', 'icon' => 'fa-id-badge'],
        ['label' => 'เกิดใหม่วันนี้', 'value' => number_format($stats['today']), 'unit' => 'คน', 'icon' => 'fa-seedling', 'tone' => 'success'],
        ['label' => 'คุยใน 7 วัน', 'value' => number_format($stats['active_week']), 'unit' => 'คน', 'icon' => 'fa-bolt'],
        ['label' => 'สังเกตเฉลี่ยต่อคน', 'value' => number_format($stats['avg_observations']), 'unit' => 'ครั้ง', 'icon' => 'fa-comments'],
    ]" />

    <section class="tr-card">
        <x-royal.tabs label="ระดับ (Rarity)" :items="$tpTabs" />
        <x-royal.toolbar :action="route('admin.fortune.personas.index')" search="search" placeholder="ค้นหาชื่อ, User ID, แท็ก" :keep="['rarity', 'tag']">
            <select name="platform" class="tr-select" aria-label="ช่องทาง">
                <option value="">ทุกช่องทาง</option>
                @foreach($tpPlat as $v => [$label])
                    <option value="{{ $v }}" @selected($filters['platform'] === $v)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="sort" class="tr-select" aria-label="เรียงลำดับ">
                @foreach(['recent' => 'ล่าสุดก่อน', 'most_observed' => 'คุยเยอะสุด', 'oldest' => 'เก่าก่อน'] as $v => $label)
                    <option value="{{ $v }}" @selected($filters['sort'] === $v)>{{ $label }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>

        @if(! empty($topTags))
            <div class="flex flex-wrap items-center gap-2 px-4 pb-3">
                <span class="tr-hint">แท็กยอดฮิต</span>
                @foreach(array_slice($topTags, 0, 14, true) as $tag => $cnt)
                    <a href="{{ $tpQuery(['tag' => $filters['tag'] === (string) $tag ? null : $tag]) }}" class="tr-pill" @if($filters['tag'] === (string) $tag) aria-current="true" @endif>
                        @if($filters['tag'] === (string) $tag)<i class="fas fa-check" aria-hidden="true"></i>@endif #{{ $tag }} <b class="tr-num">{{ $cnt }}</b>
                    </a>
                @endforeach
            </div>
        @endif

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead><tr><th>ลูกค้า</th><th>ระดับ</th><th class="num">เลเวล</th><th>บุคลิกเด่น</th><th class="num">สังเกต</th><th>คุยล่าสุด</th></tr></thead>
                <tbody>
                    @forelse($personas as $p)
                        @php
                            [$rLabel, $rTone, $rIcon] = $tpRar[$p->getRarity()] ?? $tpRar['common'];
                            [$pLabel, $pIcon] = $tpPlat[$p->platform] ?? [ucfirst((string) $p->platform), 'fas fa-globe'];
                        @endphp
                        <tr>
                            <td data-label="ลูกค้า"><span><a class="tr-link" href="{{ route('admin.fortune.personas.show', $p->id) }}">{{ $p->display_name ?: 'ไม่ระบุชื่อ' }}</a><span class="sub"><i class="{{ $pIcon }}" aria-hidden="true"></i> {{ $pLabel }} · {{ \Illuminate\Support\Str::limit($p->platform_user_id, 18) }}</span></span></td>
                            <td data-label="ระดับ"><x-royal.status :tone="$rTone" :icon="$rIcon" :label="$rLabel" /></td>
                            <td data-label="เลเวล" class="num"><span>{{ $p->getLevel() }}<span class="sub">XP {{ $p->getXpProgress() }}%</span></span></td>
                            <td data-label="บุคลิกเด่น">{{ collect(array_slice($p->traits ?? [], -3))->map(fn ($t) => \Illuminate\Support\Str::limit($t, 16))->implode(', ') ?: '—' }}</td>
                            <td data-label="สังเกต" class="num">{{ number_format($p->observation_count ?? 0) }}</td>
                            <td data-label="คุยล่าสุด" class="whitespace-nowrap"><span>{{ $p->last_observed_at?->format('d/m/Y') ?? '—' }}@if($p->last_observed_at)<span class="sub">{{ $p->last_observed_at->format('H:i') }} น.</span>@endif</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty icon="fa-id-badge" title="ยังไม่มีบุคลิกลูกค้า" text="ระบบจะสร้างให้อัตโนมัติเมื่อมีลูกค้าคุยกับบอท (ประมาณ 30 นาทีหลังคุย)" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <div>{{ $personas->links('components.royal.pagination') }}</div>
</div>
@endsection
