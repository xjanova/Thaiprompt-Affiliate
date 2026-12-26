@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
{{-- รายละเอียดบุคลิก: เนื้อหา 2 คอลัมน์ซ้าย · สรุป/ระดับ/ความครบของข้อมูล ขวา --}}
@php
    // ป้าย rarity / ช่องทาง — ไม่ใช้อีโมจิและ class สีจากโมเดล
    $tpRar = ['legendary' => ['ตำนาน', 'warning', 'fa-crown'], 'epic' => ['มหากาฬ', 'info', 'fa-gem'], 'rare' => ['หายาก', 'success', 'fa-star'], 'common' => ['ทั่วไป', 'neutral', 'fa-leaf']];
    $tpPlat = ['facebook' => ['Facebook', 'fab fa-facebook-f'], 'line' => ['LINE', 'fab fa-line'], 'telegram' => ['Telegram', 'fab fa-telegram']];
    [$rLabel, $rTone, $rIcon] = $tpRar[$persona->getRarity()] ?? $tpRar['common'];
    [$pLabel, $pIcon] = $tpPlat[$persona->platform] ?? [ucfirst((string) $persona->platform), 'fas fa-globe'];
    // ป้ายจากโมเดลมีอีโมจินำหน้า
    $tpClean = fn ($t) => trim((string) preg_replace('/[\p{So}\p{Sk}\x{FE0F}\x{200D}]+/u', '', (string) $t));
    $demo = array_filter($persona->demographics ?? [], fn ($v) => $v && $v !== 'unknown');
    $demoLabel = ['age_range' => 'อายุ', 'gender_hint' => 'เพศ', 'job_hint' => 'งาน', 'location_hint' => 'ที่อยู่'];
    $style = $persona->communication_style ?? [];
    $tpLists = [
        ['บุคลิก', 'fa-masks-theater', $persona->traits ?? []],
        ['หัวข้อที่คุย', 'fa-comments', array_reverse($persona->conversation_themes ?? [])],
        ['สิ่งที่ชอบ', 'fa-heart', $persona->likes ?? []],
        ['สิ่งที่ไม่ชอบ', 'fa-heart-crack', $persona->dislikes ?? []],
    ];
@endphp
<x-royal.page-header :title="$persona->display_name ?: 'ไม่ระบุชื่อ'" icon="fa-id-badge" :sub="$pLabel.' · '.$persona->platform_user_id" :back="route('admin.fortune.personas.index')">
    <a href="{{ route('admin.fortune.personas.export', $persona->id) }}" class="tr-btn tr-btn-primary"><i class="fas fa-download" aria-hidden="true"></i> ดาวน์โหลด .md</a>
</x-royal.page-header>

<div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
    <div class="xl:col-span-2 space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="สไตล์การสื่อสาร" icon="fa-comment-dots">
            <div class="space-y-3">
                @foreach($radarStats as $axis)
                    <div>
                        <div class="flex justify-between gap-3"><span>{{ $axis['axis'] }}</span><b class="tr-num">{{ $axis['value'] }} / 100</b></div>
                        <div class="tr-share"><i style="--c:var(--tr-chart);width:{{ max(0, min(100, (int) $axis['value'])) }}%;"></i></div>
                    </div>
                @endforeach
            </div>
            @if(! empty($style))
                <dl class="tr-dl mt-4">
                    @foreach($style as $k => $v)
                        <div><dt>{{ str_replace('_', ' ', $k) }}</dt><dd>{{ is_array($v) ? implode(', ', $v) : $v }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </x-royal.card>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($tpLists as [$title, $icon, $items])
                <x-royal.card :title="$title.' ('.count($items).')'" :icon="$icon">
                    @if(empty($items))
                        <p class="text-tr-muted">ยังไม่มีข้อมูล</p>
                    @else
                        <ul class="list-disc pl-5 space-y-1">
                            @foreach($items as $item)<li class="break-words">{{ $item }}</li>@endforeach
                        </ul>
                    @endif
                </x-royal.card>
            @endforeach
        </div>

        @if($readings->isNotEmpty())
            <x-royal.card title="ประวัติการดูดวง (10 ล่าสุด)" icon="fa-scroll" :flush="true">
                <div class="tr-table-wrap">
                    <table class="tr-table">
                        <thead><tr><th>เลขที่</th><th>ประเภท</th><th>สถานะ</th><th class="num">ราคา</th><th>เวลา</th></tr></thead>
                        <tbody>
                            @foreach($readings as $r)
                                <tr>
                                    <td data-label="เลขที่"><a class="tr-link" href="{{ route('admin.fortune.readings.show', $r->id) }}">#{{ $r->id }}</a></td>
                                    <td data-label="ประเภท">{{ match($r->reading_type) { 'deep' => 'เชิงลึก', 'celtic_cross' => 'Celtic', default => 'พื้นฐาน' } }}</td>
                                    {{-- 🔲 (2026-09-13) ป้ายขั้นชุดเดียวกับ Warroom — รหัสดิบอยู่ใน title --}}
                                    <td data-label="สถานะ" title="{{ $r->conversation_status }}">{{ $tpClean(\App\Support\FortuneFunnelStage::label($r)) }}</td>
                                    <td data-label="ราคา" class="num">{{ $r->is_paid ? '฿'.number_format($r->amount_paid, 2) : '—' }}</td>
                                    <td data-label="เวลา" class="whitespace-nowrap"><span>{{ $r->created_at?->format('d/m/Y') }}<span class="sub">{{ $r->created_at?->format('H:i') }} น.</span></span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-royal.card>
        @endif

        <section class="tr-card" x-data="{ open: false }">
            <div class="tr-card-h">
                <i class="fas fa-file-lines" aria-hidden="true"></i><h2>Markdown (ObsidianX)</h2>
                <span class="ml-auto flex gap-2">
                    <button type="button" class="tr-btn tr-btn-sm" @click="navigator.clipboard.writeText(document.getElementById('mdContent').textContent); $dispatch('notify', { type: 'success', message: 'คัดลอก Markdown แล้ว' })"><i class="fas fa-copy" aria-hidden="true"></i> คัดลอก</button>
                    <button type="button" class="tr-btn tr-btn-sm" @click="open = !open" :aria-expanded="open"><i class="fas" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i> <span x-text="open ? 'ซ่อน' : 'ดู'">ดู</span></button>
                </span>
            </div>
            <div class="tr-card-body" x-show="open" x-cloak>
                <pre id="mdContent" class="tr-code whitespace-pre-wrap break-words overflow-auto max-h-96">{{ $markdownExport }}</pre>
            </div>
        </section>
    </div>

    <aside class="space-y-4 md:space-y-5 min-w-0">
        <x-royal.card title="สรุป" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>ระดับ</dt><dd><x-royal.status :tone="$rTone" :icon="$rIcon" :label="$rLabel" /></dd></div>
                <div><dt>ช่องทาง</dt><dd><i class="{{ $pIcon }}" aria-hidden="true"></i> {{ $pLabel }}</dd></div>
                <div><dt>เลเวล</dt><dd class="tr-num">{{ $level }} (XP {{ $xpProgress }}%)</dd></div>
                <div><dt>จำนวนสังเกต</dt><dd class="tr-num">{{ number_format($persona->observation_count ?? 0) }} ครั้ง</dd></div>
                <div><dt>เจอครั้งแรก</dt><dd class="tr-num">{{ $persona->created_at?->format('d/m/Y') ?? '—' }}</dd></div>
                <div><dt>คุยล่าสุด</dt><dd>{{ $persona->last_observed_at?->diffForHumans() ?? '—' }}</dd></div>
                <div><dt>บิลที่จ่าย / ทั้งหมด</dt><dd class="tr-num">{{ $readingStats['paid'] }} / {{ $readingStats['total'] }}</dd></div>
            </dl>
            <div class="tr-total mt-3"><span class="text-tr-muted">จ่ายดูดวงรวม</span><b>฿{{ number_format($readingStats['total_spent'], 2) }}</b></div>
        </x-royal.card>

        <x-royal.card title="ความครบของข้อมูล" icon="fa-database">
            <p class="tr-hero"><span>ครบแล้ว</span><b>{{ $completeness }}%</b></p>
            <div class="space-y-3">
                @foreach($statBars as $bar)
                    <div>
                        <div class="flex justify-between gap-3"><span>{{ $tpClean($bar['label']) }}</span><span class="tr-num text-tr-muted">{{ $bar['count'] }}/{{ $bar['cap'] }}</span></div>
                        <div class="tr-share"><i style="--c:var(--tr-chart);width:{{ $bar['percent'] }}%;{{ $bar['percent'] ? '' : 'min-width:0;' }}"></i></div>
                    </div>
                @endforeach
            </div>
        </x-royal.card>

        <x-royal.card title="ข้อมูลประชากร" icon="fa-users">
            @if(empty($demo))
                <p class="text-tr-muted">ยังไม่มีข้อมูล</p>
            @else
                <dl class="tr-dl">
                    @foreach($demo as $k => $v)
                        <div><dt>{{ $demoLabel[$k] ?? $k }}</dt><dd>{{ is_array($v) ? implode(', ', $v) : $v }}</dd></div>
                    @endforeach
                </dl>
            @endif
        </x-royal.card>

        @if(! empty($persona->topic_tags_array))
            <x-royal.card title="แท็ก" icon="fa-tags">
                <div class="flex flex-wrap gap-2">
                    @foreach($persona->topic_tags_array as $tag)
                        <a href="{{ route('admin.fortune.personas.index', ['tag' => $tag]) }}" class="tr-pill">#{{ $tag }}</a>
                    @endforeach
                </div>
            </x-royal.card>
        @endif
    </aside>
</div>
@endsection
