{{-- แอดมิน: สถิติการโทรในระบบ + สายที่กำลังโทรอยู่ (ข้อมูลจาก App\Services\Analytics\CallStats · ไม่มีเสียงสนทนา) --}}
@extends('layouts.admin-royal')

@section('title', 'สถิติการโทรในระบบ')

@section('content')
@php
    use App\Services\Analytics\CallStats;

    $history = fn (array $q = []) => route('admin.calls.history', $q + $period->query());
    $reasonGroup = fn (string $r) => match ($r) {
        'declined', 'caller_cancelled', 'no_answer' => 'unanswered', 'connection_failed', 'connection_lost' => 'failed', default => null,
    };
    $typeMost = max(1, (int) $types->max('calls'));
    $reasonMost = max(1, ...array_values($reasons ?: [1]));
    $hourMost = max(1, ...array_column($hours, 'calls'));
    $hasHours = array_sum(array_column($hours, 'calls')) > 0;
@endphp
<x-royal.page-header title="สถิติการโทรในระบบ" icon="fa-phone-volume" sub="ลูกค้า ร้าน ไรเดอร์ และช่าง โทรหากันผ่านแอปและเว็บ">
    <a href="{{ $history() }}" class="tr-btn"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> ประวัติสาย</a>
    <a href="{{ route('admin.calls.index', ['export' => 'csv'] + $period->query()) }}" class="tr-btn"><i class="fas fa-file-csv" aria-hidden="true"></i> CSV</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    @unless($callsEnabled)
        <x-royal.alert tone="warning" title="ระบบโทรปิดอยู่"><a class="tr-link" href="{{ route('admin.order-chat.settings') }}">เปิดได้ที่หน้าตั้งค่าแชทและโทร</a></x-royal.alert>
    @endunless

    {{-- สายสด --}}
    <section class="tr-card" x-data="adminLiveCalls(@js($live))">
        <div class="tr-card-h pb-3">
            <i class="fas fa-tower-broadcast" aria-hidden="true"></i>
            <h2>สายที่กำลังโทรอยู่ <span class="tr-count" x-text="calls.length">{{ count($live) }}</span></h2>
            <div class="tr-card-act">
                <span class="tr-hint" role="status" x-text="error || 'อัปเดตเองทุก 5 วินาที'">อัปเดตเองทุก 5 วินาที</span>
            </div>
        </div>
        <div class="tr-table-wrap" x-show="calls.length" x-cloak>
            <table class="tr-table">
                <thead><tr><th>ผู้โทร</th><th>ผู้รับ</th><th>เรื่อง</th><th>สถานะ</th><th class="num">เวลา</th><th class="num">จัดการ</th></tr></thead>
                <tbody>
                    <template x-for="c in calls" :key="c.id">
                        <tr>
                            <td data-label="ผู้โทร"><div><b x-text="c.caller"></b><span class="sub" x-text="c.caller_role"></span></div></td>
                            <td data-label="ผู้รับ"><div><b x-text="c.callee"></b><span class="sub" x-text="c.callee_role"></span></div></td>
                            <td data-label="เรื่อง"><div>
                                <template x-if="c.url"><a class="tr-link" :href="c.url" x-text="c.subject"></a></template>
                                <template x-if="!c.url"><span x-text="c.subject"></span></template>
                                <span class="sub" x-text="c.type_label"></span>
                            </div></td>
                            <td data-label="สถานะ"><div>
                                <span class="tr-pill" :class="c.status === 'accepted' ? 'is-success' : 'is-warning'"><i class="fas" :class="c.status === 'accepted' ? 'fa-phone-volume' : 'fa-bell'" aria-hidden="true"></i><span x-text="c.status_text"></span></span>
                                <span class="tr-pill is-danger" x-show="c.weak"><i class="fas fa-signal" aria-hidden="true"></i>สัญญาณขาดช่วง</span>
                            </div></td>
                            <td data-label="เวลา" class="num" x-text="clock(c.elapsed + tick)"></td>
                            <td data-label="จัดการ" class="num"><button type="button" class="tr-btn tr-btn-sm tr-btn-danger-outline" :disabled="ending === c.id" @click="end(c)"><i class="fas fa-phone-slash" aria-hidden="true"></i> วางสาย</button></td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>
        <div x-show="!calls.length"><x-royal.empty title="ตอนนี้ไม่มีใครโทรอยู่" text="มีสายเข้าเมื่อไรจะขึ้นที่นี่เอง" icon="fa-phone" /></div>
        <p class="tr-hint px-4 py-3"><i class="fas fa-lock" aria-hidden="true"></i> หน้านี้เห็นเฉพาะข้อมูลของสาย ฟังสดไม่ได้ สายที่บันทึกไว้เปิดฟังที่ <a class="tr-link" href="{{ route('admin.order-chat.recordings') }}">เสียงสายที่บันทึก</a></p>
    </section>

    <x-analytics.period :period="$period" />

    <div class="an-kpis is-five">
        @foreach($metrics as $metric)
            <x-analytics.kpi :metric="$metric" :hero="$loop->first" />
        @endforeach
    </div>

    @if($insights !== [])
        <x-royal.card title="ควรทำอะไรต่อ" icon="fa-lightbulb" hint="คิดจากสายจริงในระบบ" flush><x-analytics.insights :items="$insights" /></x-royal.card>
    @endif

    <x-royal.card title="แนวโน้ม" icon="fa-chart-line">
        @php
            $series = [];
            foreach (['calls' => 'สายทั้งหมด', 'talked' => 'ได้คุย', 'minutes' => 'นาทีที่คุย'] as $key => $label) {
                $series[$key] = ['label' => $label, 'unit' => 'count', 'now' => array_column($now['buckets'], $key), 'before' => array_column($before['buckets'], $key)];
            }
        @endphp
        <x-analytics.line-chart :open="$period->isOpen()" title="แนวโน้มการโทร" :labels="array_values($period->buckets())" :previous-labels="array_values($period->buckets(true))" :series="$series" />
    </x-royal.card>

    <x-royal.card title="ช่วงเวลาที่โทรกันมาก" icon="fa-clock" hint="รวมทุกวันในช่วงที่เลือก">
        @if($hasHours)
            <div class="tr-bars">
                @foreach([100, 50] as $line)
                    <span class="grid-l" style="bottom:{{ $line }}%"><span>{{ rtrim(rtrim(number_format($hourMost * $line / 100, 1), '0'), '.') }}</span></span>
                @endforeach
                @foreach($hours as $h => $row)
                    @php($hourText = sprintf('%02d:00 น.', $h).' โทร '.number_format($row['calls']).' สาย ไม่ได้รับ '.number_format($row['unanswered']))
                    <div class="tr-bar" tabindex="0" role="img" aria-label="{{ $hourText }}">
                        @if($row['calls'] > 0)<i style="height:{{ round($row['calls'] / $hourMost * 100, 1) }}%"></i>@endif
                        <span class="tip">{{ $hourText }}</span>
                    </div>
                @endforeach
            </div>
            <div class="tr-bars-x" aria-hidden="true">@foreach($hours as $h => $row)<span>{{ $h % 3 === 0 ? $h : '' }}</span>@endforeach</div>
        @else
            <x-royal.empty title="ยังไม่มีสายในช่วงเวลานี้" icon="fa-clock" />
        @endif
    </x-royal.card>

    <div class="grid xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="โทรเรื่องอะไร" icon="fa-layer-group" flush>
            @if($types->isEmpty())
                <x-royal.empty title="ยังไม่มีสายในช่วงเวลานี้" icon="fa-phone" />
            @else
                <x-analytics.bars :items="$types->map(fn ($t) => [
                    'label' => CallStats::TYPE_LABELS[$t->type] ?? $t->type, 'value' => number_format($t->calls).' สาย', 'share' => $t->calls / $typeMost * 100,
                    'href' => $history(['type' => $t->type]), 'left' => 'ได้คุย '.number_format($t->talked).' สาย', 'right' => 'รวม '.number_format($t->seconds / 60, 1).' นาที',
                ])->all()" />
            @endif
        </x-royal.card>
        <x-royal.card title="สายจบเพราะอะไร" icon="fa-list-check" flush>
            @if($reasons === [])
                <x-royal.empty title="ยังไม่มีสายที่จบในช่วงเวลานี้" icon="fa-phone" />
            @else
                <x-analytics.bars :items="collect($reasons)->map(fn ($n, $r) => [
                    'label' => CallStats::REASON_LABELS[$r] ?? $r, 'value' => number_format($n).' สาย', 'share' => $n / $reasonMost * 100,
                    'href' => $reasonGroup($r) ? $history(['group' => $reasonGroup($r)]) : null,
                ])->values()->all()" />
            @endif
        </x-royal.card>
    </div>

    <x-royal.card title="ไม่ได้รับสายบ่อยสุด" icon="fa-phone-slash" hint="รวมสายที่ปฏิเสธและสายที่ผู้โทรวางก่อน" flush>
        @if($unanswered->isEmpty())
            <x-royal.empty title="ไม่มีใครพลาดสายในช่วงเวลานี้" icon="fa-circle-check" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>ผู้รับสาย</th><th>บทบาท</th><th class="num">มีคนโทรหา</th><th class="num">ไม่ได้รับ</th></tr></thead>
                <tbody>
                    @foreach($unanswered as $u)
                        <tr>
                            <td data-label="ผู้รับสาย"><a class="tr-link" href="{{ $history(['q' => $u->user_id, 'group' => 'unanswered']) }}">{{ $u->name }}</a></td>
                            <td data-label="บทบาท">{{ $u->role }}</td>
                            <td data-label="มีคนโทรหา" class="num">{{ number_format($u->calls) }}</td>
                            <td data-label="ไม่ได้รับ" class="num">{{ number_format($u->unanswered) }} ({{ number_format($u->unanswered / $u->calls * 100) }}%)</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-royal.card>
</div>
@endsection

@push('scripts')
<script>
function adminLiveCalls(initial) {
    return {
        calls: initial, tick: 0, error: '', ending: null, busy: false, version: 0, pollTimer: null, clockTimer: null,
        init() {
            this.clockTimer = setInterval(() => { this.tick++; }, 1000);
            this.pollTimer = setInterval(() => { if (!document.hidden) this.refresh(); }, 5000);
        },
        destroy() { clearInterval(this.clockTimer); clearInterval(this.pollTimer); },
        set(calls) { this.calls = calls; this.tick = 0; this.error = ''; this.version++; },
        clock(s) {
            const two = (n) => String(n).padStart(2, '0');
            return s >= 3600 ? `${Math.floor(s / 3600)}:${two(Math.floor(s % 3600 / 60))}:${two(s % 60)}` : `${Math.floor(s / 60)}:${two(s % 60)}`;
        },
        async refresh() {
            if (this.busy) return;
            this.busy = true;
            const version = this.version;
            try {
                const res = await fetch(@js(route('admin.calls.live')), { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(10000) });
                if (res.status === 401 || res.status === 419) { this.error = 'หมดเวลาเข้าสู่ระบบ โหลดหน้านี้ใหม่'; return; }
                if (!res.ok) throw new Error(res.status);
                const body = await res.json();
                // วางสายไประหว่างรอคำตอบ = คำตอบนี้เก่าแล้ว
                if (version === this.version) this.set(body.data);
            } catch (e) {
                this.error = 'อัปเดตไม่ได้ กำลังลองใหม่';
            } finally { this.busy = false; }
        },
        async end(call) {
            if (this.ending !== null) return;
            if (!await trAsk(`สายระหว่าง ${call.caller} กับ ${call.callee} จะถูกตัดทันที`, { title: 'วางสายนี้ไหม', ok: 'วางสาย', tone: 'danger' })) return;
            this.ending = call.id;
            try {
                const res = await fetch(@js(url('/admin/calls')) + `/${call.id}/end`, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) }, signal: AbortSignal.timeout(15000) });
                const body = await res.json().catch(() => ({}));
                if (res.ok) this.set(body.data);
                else this.error = res.status === 409 && body.message ? body.message : 'วางสายไม่สำเร็จ ลองอีกครั้ง';
            } catch (e) {
                this.error = 'วางสายไม่สำเร็จ ลองอีกครั้ง';
            } finally { this.ending = null; }
        },
    };
}
</script>
@endpush
