@extends('layouts.admin-royal')

@section('title', 'ระบบวิดีโอรางวัล')

@section('content')
<div class="space-y-4 md:space-y-5" x-data="videoRewardDashboard()" x-init="load()">
    <x-royal.page-header title="ระบบวิดีโอรางวัล" icon="fa-clapperboard" sub="ภาพรวมระบบดูคลิปรับรางวัล">
        <button type="button" class="tr-btn" @click="load()"><i class="fas fa-rotate" aria-hidden="true"></i> รีเฟรช</button>
        <a href="{{ route('admin.video-rewards.exchange.requests') }}" class="tr-btn tr-btn-primary"><i class="fas fa-right-left" aria-hidden="true"></i> คำขอแลกเหรียญ</a>
    </x-royal.page-header>

    <div class="tr-alert is-danger" x-show="error" x-cloak role="alert"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div>โหลดข้อมูลไม่สำเร็จ กรุณากดรีเฟรช</div></div>

    {{-- แถบตัวเลขแบบเดียวกับ x-royal.stats แต่ค่าเติมด้วย Alpine --}}
    <div class="tr-card tr-stats">
        @foreach([
            ['total_users', 'ผู้ใช้ในระบบวิดีโอ', 'fa-users', ''],
            ['total_videos', 'วิดีโอทั้งหมด', 'fa-video', 'is-info'],
            ['total_coins_distributed', 'เหรียญที่แจกแล้ว', 'fa-coins', 'is-success'],
            ['pending_exchanges', 'คำขอแลกเหรียญรออนุมัติ', 'fa-clock', 'is-warning'],
        ] as [$key, $label, $icon, $tone])
            <div class="tr-stat {{ $tone }}">
                <i class="fas {{ $icon }}" aria-hidden="true"></i>
                <span class="tr-stat-t">
                    <span class="tr-stat-l">{{ $label }}</span>
                    <span class="tr-stat-v"><b x-text="num(data?.{{ $key }})">-</b></span>
                </span>
            </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5">
        <x-royal.card title="ตัวเลขระบบ" icon="fa-chart-line" class="xl:col-span-2">
            <dl class="tr-dl">
                <div><dt>ช่องวิดีโอ</dt><dd class="tr-num" x-text="num(data?.total_channels)">-</dd></div>
                <div><dt>ภารกิจ</dt><dd class="tr-num" x-text="num(data?.total_quests)">-</dd></div>
                <div><dt>ยอดเข้าชมวิดีโอ</dt><dd class="tr-num" x-text="num(data?.total_video_views)">-</dd></div>
                <div><dt>ดูจบ</dt><dd class="tr-num" x-text="num(data?.total_completions)">-</dd></div>
                <div><dt>เหรียญคงเหลือในระบบ</dt><dd class="tr-num" x-text="num(data?.total_coins_balance)">-</dd></div>
            </dl>
        </x-royal.card>

        <x-royal.card title="ผู้ใช้ตามระดับ" icon="fa-ranking-star">
            <p class="tr-hint m-0" x-show="data && !data.users_by_level.length" x-cloak>ยังไม่มีข้อมูล</p>
            <dl class="tr-dl">
                <template x-for="row in (data?.users_by_level || [])" :key="row.current_level_id">
                    <div>
                        <dt><span aria-hidden="true" x-text="row.current_level?.icon"></span> <span x-text="row.current_level?.name || 'ไม่ระบุระดับ'"></span></dt>
                        <dd class="tr-num" x-text="num(row.count)"></dd>
                    </div>
                </template>
            </dl>
        </x-royal.card>
    </div>
</div>
@endsection

@push('scripts')
<script>
function videoRewardDashboard() {
    return {
        data: null,
        error: false,
        num(v) { return v === undefined || v === null ? '-' : new Intl.NumberFormat('th-TH').format(v); },
        async load() {
            this.error = false;
            try {
                const res = await fetch(@js(route('admin.video-rewards.dashboard')), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const json = await res.json();
                if (!res.ok || !json.success) throw new Error();
                this.data = json.data;
            } catch (e) {
                this.error = true;
            }
        },
    };
}
</script>
@endpush
