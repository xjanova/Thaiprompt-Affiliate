{{--
    แบนเนอร์แคมเปญแอป — รายการ + พรีวิวในกรอบมือถือ (ธีม V4 นวลทองคำ)

    ตัวแปรจาก Admin\AppCampaignBannerController::index():
      $banners           Collection<MobileBanner> ตามแท็บที่เลือก
      $placement         แท็บที่เลือก ('all' หรือ key ของตำแหน่ง)
      $placements        MobileBanner::PLACEMENTS [key => ชื่อไทย]
      $audiences         MobileBanner::AUDIENCES [key => ชื่อไทย]
      $counts            [placement => จำนวน]
      $preview           [placement => array ของ toAppApi() ที่กำลังแสดงจริง]
      $previewPlacement  ตำแหน่งที่พรีวิวตอนเปิดหน้า
      $stats             {total, showing, scheduled, views, clicks, ctr}
      $apiUrl            GET /api/v1/banners
    ปุ่ม: POST admin.app-banners.toggle / admin.app-banners.move {direction: up|down} / DELETE admin.app-banners.destroy (ยืนยันก่อนลบ)
--}}
@extends('layouts.admin-royal')

@section('title', $pageTitle ?? 'แบนเนอร์แคมเปญแอป')

@push('styles')
<style>
    /* ภาพย่อแบนเนอร์ = ตัวอย่างหน้าตาจริงในแอป (ตัวหนังสือขาวทับภาพ ไม่ตามธีม) */
    .ab-thumb { position:relative; flex:1 0 260px; max-width:100%; aspect-ratio:2 / 1; overflow:hidden; background:#24324A; }
    @media (min-width: 768px) { .ab-thumb { flex-grow:0; } }
    .ab-thumb img { position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
    .ab-thumb .scrim { position:absolute; inset:0; background:linear-gradient(90deg, rgba(0,0,0,.62), rgba(0,0,0,.18) 60%, rgba(0,0,0,0)); }
    .ab-thumb .copy { position:absolute; left:12px; right:30%; top:10px; bottom:10px; display:flex; flex-direction:column; justify-content:center; gap:3px; color:#fff; text-shadow:0 1px 3px rgba(0,0,0,.45); }
</style>
@endpush

@section('content')
@php
    $createUrl = route('admin.app-banners.create', $placement !== 'all' ? ['placement' => $placement] : []);
    $stateTone = ['showing' => 'success', 'scheduled' => 'info', 'expired' => 'warning', 'inactive' => 'neutral'];
    $tabs = collect(['all' => 'ทั้งหมด'] + $placements)->map(fn ($label, $key) => [
        'label' => $label,
        'href' => route('admin.app-banners.index', $key === 'all' ? [] : ['placement' => $key]),
        'count' => $key === 'all' ? $stats['total'] : ($counts[$key] ?? 0),
        'active' => $placement === $key,
    ])->values()->all();
@endphp
<div x-data="bannerIndex()">

    <x-royal.page-header title="แบนเนอร์แคมเปญแอป" icon="fa-bullhorn"
        sub="แบนเนอร์บนหน้าแรก ตลาดไทยพร้อม ไรเดอร์ และร้านค้าในแอป — รูปไม่มีตัวหนังสือ แอปวางหัวข้อ ข้อความ และปุ่มทับให้เอง">
        <a href="{{ $createUrl }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างแบนเนอร์</a>
    </x-royal.page-header>

    <div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'แบนเนอร์ทั้งหมด', 'value' => number_format($stats['total']), 'icon' => 'fa-images'],
        ['label' => 'กำลังแสดงในแอป', 'value' => number_format($stats['showing']), 'icon' => 'fa-eye', 'tone' => 'success'],
        ['label' => 'ตั้งเวลาไว้ล่วงหน้า', 'value' => number_format($stats['scheduled']), 'icon' => 'fa-calendar-days', 'tone' => 'info'],
        ['label' => 'คลิกรวม', 'value' => number_format($stats['clicks']), 'icon' => 'fa-hand-pointer', 'note' => 'CTR '.rtrim(rtrim(number_format($stats['ctr'], 2), '0'), '.').'%'],
    ]" />

    <section class="tr-card tp-card">
        <x-royal.tabs label="ตำแหน่งแบนเนอร์" :items="$tabs" />
    </section>

    <div class="grid xl:grid-cols-3 gap-4 items-start">

        {{-- ===== รายการแบนเนอร์ ===== --}}
        <div class="xl:col-span-2 min-w-0 flex flex-col gap-4">
            @forelse($banners as $banner)
                @php
                    $state = $banner->scheduleState();
                    $ctr = $banner->view_count > 0 ? round($banner->click_count / $banner->view_count * 100, 2) : 0;
                    $siblings = $banners->where('position', $banner->position)->values();
                    $posIndex = $siblings->search(fn ($b) => $b->id === $banner->id);
                @endphp
                <article class="tr-card overflow-hidden flex flex-wrap">
                    {{-- ภาพย่อ + ข้อความทับ --}}
                    <div class="ab-thumb">
                        @if($banner->imageUrl())
                            <img src="{{ $banner->imageUrl() }}" alt="{{ $banner->title }}" loading="lazy">
                        @endif
                        <div class="scrim"></div>
                        <div class="copy">
                            <div class="font-bold text-sm leading-tight">{{ $banner->title }}</div>
                            @if($banner->subtitle)
                                <div class="text-xs leading-snug">{{ $banner->subtitle }}</div>
                            @endif
                            @if($banner->cta_label)
                                <span class="tr-pill is-warning self-start mt-0.5">{{ $banner->cta_label }}</span>
                            @endif
                        </div>
                    </div>

                    {{-- รายละเอียด --}}
                    <div class="min-w-0 py-3.5 px-4 flex flex-col gap-2.5 flex-[1_1_260px]">
                        <div class="flex flex-wrap gap-1.5 items-center">
                            <x-royal.status :value="$state" :tone="$stateTone[$state] ?? 'neutral'" icon="fa-circle" :label="$banner->scheduleStateLabel()" />
                            <span class="tr-pill"><i class="fas fa-location-dot"></i> {{ $banner->placementLabel() }}</span>
                            <span class="tr-pill"><i class="fas fa-users"></i> {{ $audiences[$banner->audience ?: 'all'] ?? $banner->audience }}</span>
                            <span class="tr-pill text-tr-muted">ลำดับ {{ $banner->sort_order }}</span>
                        </div>

                        <div class="text-xs text-tr-muted leading-relaxed">
                            <div>
                                <i class="fas fa-calendar"></i>
                                {{ $banner->start_date ? $banner->start_date->format('d/m/Y H:i') : 'เริ่มทันที' }}
                                →
                                {{ $banner->end_date ? $banner->end_date->format('d/m/Y H:i') : 'ไม่มีกำหนดสิ้นสุด' }}
                            </div>
                            <div class="overflow-hidden text-ellipsis whitespace-nowrap">
                                <i class="fas fa-arrow-pointer"></i>
                                @if($banner->cta_type === 'screen')
                                    เปิดหน้าจอแอป: <span class="tr-num text-tr-ink">{{ $banner->cta_value }}</span>
                                @elseif($banner->cta_type === 'url')
                                    เปิดลิงก์: <span class="tr-num text-tr-ink">{{ $banner->cta_value }}</span>
                                @elseif($banner->link)
                                    ลิงก์เดิม: <span class="tr-num text-tr-ink">{{ $banner->link }}</span>
                                @else
                                    ไม่มีปุ่ม
                                @endif
                            </div>
                        </div>

                        <dl class="flex flex-wrap gap-x-5 gap-y-1 m-0">
                            <div><dt class="tr-hint">แสดงผล</dt><dd class="tr-num font-bold m-0">{{ number_format($banner->view_count) }}</dd></div>
                            <div><dt class="tr-hint">คลิก</dt><dd class="tr-num font-bold m-0">{{ number_format($banner->click_count) }}</dd></div>
                            <div><dt class="tr-hint">CTR</dt><dd class="tr-num font-bold m-0">{{ rtrim(rtrim(number_format($ctr, 2), '0'), '.') }}%</dd></div>
                        </dl>

                        <div class="flex items-center justify-end gap-2 mt-auto">
                            <a href="{{ route('admin.app-banners.edit', $banner) }}" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                            @component('admin.users._row-menu')
                                <button type="button" class="tr-btn tr-btn-sm tr-btn-ghost" @click="showPreview(@js($banner->position))"><i class="fas fa-mobile-screen" aria-hidden="true"></i> ดูในแอป</button>
                                @foreach(['up' => ['fa-arrow-up', 'เลื่อนขึ้น', $posIndex === 0], 'down' => ['fa-arrow-down', 'เลื่อนลง', $posIndex === $siblings->count() - 1]] as $direction => [$icon, $label, $off])
                                    <form method="POST" action="{{ route('admin.app-banners.move', $banner) }}" data-once>
                                        @csrf
                                        <input type="hidden" name="direction" value="{{ $direction }}">
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost" @disabled($off)><i class="fas {{ $icon }}" aria-hidden="true"></i> {{ $label }}</button>
                                    </form>
                                @endforeach
                                <form method="POST" action="{{ route('admin.app-banners.toggle', $banner) }}" data-once>
                                    @csrf
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas {{ $banner->is_active ? 'fa-toggle-off' : 'fa-toggle-on' }}" aria-hidden="true"></i> {{ $banner->is_active ? 'ปิดแบนเนอร์' : 'เปิดแบนเนอร์' }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.app-banners.destroy', $banner) }}" data-once
                                      data-confirm="ลบแบนเนอร์ &quot;{{ $banner->title }}&quot;? จะหายจากแอปทันทีและกู้คืนไม่ได้ ถ้าแค่อยากหยุดชั่วคราว ให้กด &quot;ปิดแบนเนอร์&quot; แทน"
                                      data-confirm-ok="ลบถาวร" data-confirm-tone="danger">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-ghost text-tr-danger"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                </form>
                            @endcomponent
                        </div>
                    </div>
                </article>
            @empty
                <section class="tr-card">
                    <x-royal.empty icon="fa-images" title="ยังไม่มีแบนเนอร์ในตำแหน่งนี้">
                        <a href="{{ $createUrl }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้างแบนเนอร์แรก</a>
                    </x-royal.empty>
                </section>
            @endforelse
        </div>

        {{-- ===== พรีวิวในแอป ===== --}}
        <div class="min-w-0 flex flex-col gap-4 xl:sticky xl:top-20">
            <x-royal.card title="ตัวอย่างในแอป" icon="fa-mobile-screen" hint="แสดงเฉพาะแบนเนอร์ที่กำลังแสดง ตามลำดับเหมือนที่แอปได้รับ">
                <div class="flex flex-wrap gap-1.5 mb-3.5">
                    @foreach($placements as $key => $label)
                        <button type="button" class="tr-btn tr-btn-sm" :class="placementKey === @js($key) ? 'tr-btn-primary' : ''" @click="showPreview(@js($key))">{{ $label }}</button>
                    @endforeach
                </div>
                @include('admin.app-banners._phone')
            </x-royal.card>

            <x-royal.card title="API สำหรับแอป" icon="fa-plug">
                <div class="border border-tr-border bg-tr-sunken tr-code py-2.5 px-3 rounded-xl break-all">GET {{ $apiUrl }}?placement=home</div>
                <p class="tr-hint mt-2 mb-0">placement: home · taladsod · rider · merchant — ข้อมูลอัปเดตในแอปภายใน 5 นาที (แก้ในหน้านี้ล้าง cache ทันที)</p>
            </x-royal.card>
        </div>
    </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
function bannerIndex() {
    return {
        preview: @js($preview),
        labels: @js($placements),
        placementKey: @js($previewPlacement),
        current: 0,
        timer: null,

        get slides() {
            return this.preview[this.placementKey] || [];
        },

        get placementLabel() {
            return this.labels[this.placementKey] || '';
        },

        init() {
            this.startAuto();
        },

        startAuto() {
            clearInterval(this.timer);
            this.timer = setInterval(() => {
                if (this.slides.length > 1) {
                    this.current = (this.current + 1) % this.slides.length;
                }
            }, 4000);
        },

        go(i) {
            this.current = i;
            this.startAuto();
        },

        showPreview(key) {
            this.placementKey = key;
            this.current = 0;
            this.startAuto();
        },
    };
}
</script>
@endpush
