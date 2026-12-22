@extends('layouts.admin-royal')

@section('title', $pageTitle)

@section('content')
{{-- 🔁 รีโพสลงเพจสาขา (2026-11-07)
     ทุกเพจ Facebook ในระบบสาขาโผล่ที่นี่เอง — เพิ่มสาขาใหม่ในหน้า "สาขา / เพจแม่หมอ" แล้วมาเปิดสวิตช์ที่นี่ได้เลย --}}
@php
    $statusTone = [
        'sending' => ['warning', 'fa-paper-plane'],
        'scheduled' => ['info', 'fa-clock'],
        'published' => ['success', 'fa-circle-check'],
        'failed' => ['danger', 'fa-circle-xmark'],
        'cancelled' => ['neutral', 'fa-ban'],
    ];
@endphp

<x-royal.page-header title="รีโพสลงเพจสาขา" icon="fa-retweet" sub="เอาโพสของเพจหลักไปลงเพจสาขาอัตโนมัติ เวลาเหลื่อมกันตามที่ตั้ง — วันเดียวกันสองเพจไม่มีโพสซ้ำกัน">
    <a href="{{ route('admin.fortune.pages.index') }}" class="tr-btn"><i class="fas fa-store" aria-hidden="true"></i> จัดการสาขา / เพจ</a>
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    {{-- ===== วิธีทำงาน ===== --}}
    <div class="tr-card p-4" x-data="{ open: false }">
        <button type="button" @click="open = !open" :aria-expanded="open" class="flex w-full items-center gap-2 text-left font-semibold text-tr-ink">
            <i class="fas fa-circle-info text-tr-gold-strong" aria-hidden="true"></i> ระบบนี้ทำงานยังไง
            <i class="fas ml-auto text-tr-muted" :class="open ? 'fa-chevron-up' : 'fa-chevron-down'" aria-hidden="true"></i>
        </button>
        <ol x-show="open" x-cloak class="list-decimal pl-5 mt-3 text-sm leading-relaxed">
            <li><b>เวลาโพส</b> = เวลาที่เพจต้นทางโพส + เวลาเหลื่อมของสาขา (เช่น ต้นทาง 07:00 → สาขา 07:30) ต้นทางเปลี่ยนตารางวันไหน สาขาตามเอง</li>
            <li><b>คอนเทนต์</b> = โพสที่ต้นทางลงไว้ <b>ก่อนวันนั้น</b> เท่านั้น → วันเดียวกันสองเพจไม่ซ้ำกัน · โพสต้นฉบับ 1 ใบลงสาขาเดียวกันได้ครั้งเดียว</li>
            <li><b>ตัดทิ้งอัตโนมัติ</b>: โพสที่มีวันที่ในข้อความ (เช่น ดวงรายวัน 06/11/2569) และคำที่ตั้งห้ามไว้ · อัลบั้มหลายรูป · โพสแชร์</li>
            <li>ระบบตั้งเวลาไว้ใน Facebook ล่วงหน้า ทำงานทุก 15 นาที · <b>ปิดสวิตช์ = ยกเลิกโพสที่ตั้งเวลาไว้ทั้งหมดของสาขานั้น</b></li>
            <li>โพสรูปที่ตั้งเวลาผ่านระบบ <b>ไม่โผล่ในหน้า "กำหนดเวลาไว้" ของ Business Suite</b> แต่ขึ้นตรงเวลา — ดู/ยกเลิกได้จากประวัติด้านล่าง</li>
        </ol>
    </div>

    @if($pages->isEmpty())
        <div class="tr-card">
            <x-royal.empty title="ยังไม่มีเพจ Facebook ในระบบสาขา" text="เพิ่มเพจในหน้า “สาขา / เพจแม่หมอ” ก่อน" icon="fa-store">
                <a href="{{ route('admin.fortune.pages.index') }}" class="tr-btn tr-btn-primary">ไปหน้าสาขา</a>
            </x-royal.empty>
        </div>
    @endif

    {{-- ===== การ์ดรายสาขา ===== --}}
    @foreach($pages as $page)
        @php
            $cfg = $page->repostConfig();
            $pageStats = $stats[$page->id] ?? [];
            $next = $nextSlots[$page->id] ?? null;
            $branchNo = $page->branchNumber();
            $sourceName = $page->repostSource?->display_label
                ?? ($defaultSource && $defaultSource->id !== $page->id ? $defaultSource->display_label.' (สาขาหลัก)' : '— ยังไม่มี —');
        @endphp
        <section class="tr-card p-4 md:p-5"
                 x-data="tpRepostCard(@js(route('admin.fortune.reposts.preview', $page)), {{ ($page->repost_enabled || $filterPageId === $page->id) ? 'true' : 'false' }})">

            {{-- หัวการ์ด --}}
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex-1 min-w-[200px] {{ $page->is_active ? '' : 'opacity-60' }}">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold text-tr-ink">{{ $page->display_label }}</span>
                        @if($page->is_default)<x-royal.status tone="warning" icon="fa-star" label="สาขาหลัก" />@endif
                        @if($branchNo !== null)<x-royal.status tone="neutral" icon="fa-code-branch" :label="'สาขา '.$branchNo" />@endif
                        @unless($page->is_active)<x-royal.status tone="neutral" icon="fa-circle-minus" label="ปิดใช้งาน" />@endunless
                        @if(empty($page->page_access_token))<x-royal.status tone="danger" icon="fa-key" label="ไม่มี token" />@endif
                    </div>
                    <div class="tr-hint mt-1">
                        ต้นทาง: {{ $sourceName }} · เหลื่อม +{{ (int) $page->repost_offset_minutes }} นาที
                        · {{ (int) $page->repost_max_per_day > 0 ? 'สูงสุด '.(int) $page->repost_max_per_day.' โพส/วัน' : 'ทุกช่องของต้นทาง' }}
                    </div>
                    <div class="flex flex-wrap gap-x-3 gap-y-1 mt-1 text-sm">
                        <span class="text-tr-muted">7 วันล่าสุด:</span>
                        <span>ตั้งเวลา <b class="num">{{ $pageStats['scheduled'] ?? 0 }}</b></span>
                        <span class="text-tr-success">ขึ้นแล้ว <b class="num">{{ $pageStats['published'] ?? 0 }}</b></span>
                        <span class="{{ ($pageStats['failed'] ?? 0) ? 'text-tr-danger' : 'text-tr-muted' }}">ไม่ผ่าน <b class="num">{{ $pageStats['failed'] ?? 0 }}</b></span>
                        @if($next)<span>· โพสถัดไป {{ \Illuminate\Support\Carbon::parse($next)->format('d/m/Y H:i') }} น.</span>@endif
                    </div>
                </div>

                {{-- 🔘 สวิตช์เปิด/ปิด --}}
                <form method="POST" action="{{ route('admin.fortune.reposts.toggle', $page) }}"
                      data-confirm="{{ $page->repost_enabled
                            ? 'ปิดรีโพสของ “'.$page->display_label.'” ?'."\n\n".'โพสที่ตั้งเวลาไว้ล่วงหน้าทั้งหมดของสาขานี้จะถูกยกเลิกด้วย'
                            : 'เปิดรีโพสลง “'.$page->display_label.'” ?'."\n\n".'ระบบจะเริ่มตั้งเวลาโพสลงหน้าเพจนี้จริงภายใน 15 นาที' }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="tr-btn {{ $page->repost_enabled ? 'tr-btn-primary' : '' }}" aria-pressed="{{ $page->repost_enabled ? 'true' : 'false' }}">
                        <i class="fas {{ $page->repost_enabled ? 'fa-toggle-on' : 'fa-toggle-off' }}" aria-hidden="true"></i>
                        {{ $page->repost_enabled ? 'เปิดรีโพสอยู่' : 'ปิดรีโพสอยู่' }}
                    </button>
                </form>

                <button type="button" class="tr-btn" @click="open = !open" :aria-expanded="open">
                    <i class="fas fa-sliders" aria-hidden="true"></i> <span x-text="open ? 'ซ่อนการตั้งค่า' : 'ตั้งค่า'">ตั้งค่า</span>
                </button>
            </div>

            <div x-show="open" x-cloak class="mt-4 pt-4 border-t border-tr-border space-y-4">
                @if($page->is_default)
                    <p class="tr-hint"><i class="fas fa-circle-info" aria-hidden="true"></i> เพจนี้เป็นสาขาหลัก = เพจต้นทางของสาขาอื่น ปกติไม่ต้องเปิดรีโพส</p>
                @endif

                {{-- ⚙️ ฟอร์มตั้งค่า --}}
                <form method="POST" action="{{ route('admin.fortune.reposts.update', $page) }}" class="space-y-4" data-once>
                    @csrf
                    @method('PUT')
                    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">
                        <label class="tr-label">
                            เพจต้นทาง (เอาโพสมาจากเพจไหน)
                            <select name="repost_source_page_id" class="tr-select w-full mt-1">
                                <option value="">สาขาหลัก{{ $defaultSource ? ' — '.$defaultSource->display_label : '' }}</option>
                                @foreach($pages as $opt)
                                    @continue($opt->id === $page->id || $opt->is_default)
                                    <option value="{{ $opt->id }}" @selected((int) $page->repost_source_page_id === $opt->id)>{{ $opt->display_label }}</option>
                                @endforeach
                            </select>
                        </label>

                        <label class="tr-label">
                            เหลื่อมจากต้นทาง (นาที)
                            <input type="number" name="repost_offset_minutes" min="5" max="720" required class="tr-input w-full mt-1"
                                   value="{{ old('repost_offset_minutes', (int) ($page->repost_offset_minutes ?: 30)) }}">
                        </label>

                        <label class="tr-label">
                            สูงสุดกี่โพสต่อวัน (0 = ทุกช่องของต้นทาง)
                            <input type="number" name="repost_max_per_day" min="0" max="50" required class="tr-input w-full mt-1"
                                   value="{{ old('repost_max_per_day', (int) $page->repost_max_per_day) }}">
                        </label>

                        <label class="tr-label">
                            เลือกโพสแบบไหนก่อน
                            <select name="pick_order" class="tr-select w-full mt-1">
                                <option value="newest" @selected($cfg['pick_order'] === 'newest')>ใหม่สุดก่อน (ตามหลังต้นทาง ~1 วัน)</option>
                                <option value="oldest" @selected($cfg['pick_order'] === 'oldest')>เก่าสุดก่อน (ไล่คลังจากของเก่า)</option>
                                <option value="random" @selected($cfg['pick_order'] === 'random')>สุ่ม (หลายสาขาจะได้คนละโพส)</option>
                            </select>
                        </label>

                        <label class="tr-label">
                            ดึงคลังโพสต้นทางย้อนหลัง (วัน)
                            <input type="number" name="lookback_days" min="1" max="180" required class="tr-input w-full mt-1"
                                   value="{{ old('lookback_days', $cfg['lookback_days']) }}">
                        </label>

                        <label class="tr-label">
                            ตั้งเวลาล่วงหน้า (ชั่วโมง)
                            <input type="number" name="lookahead_hours" min="1" max="48" required class="tr-input w-full mt-1"
                                   value="{{ old('lookahead_hours', $cfg['lookahead_hours']) }}">
                        </label>
                    </div>

                    <fieldset>
                        <legend class="tr-label">ประเภทโพสที่รีโพส</legend>
                        <div class="flex flex-wrap gap-x-5 gap-y-2 mt-1">
                            @foreach(['photo' => 'รูปภาพ (บทความ)', 'video' => 'วิดีโอ / คลิป', 'text' => 'ข้อความล้วน'] as $type => $label)
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="media_types[]" value="{{ $type }}" class="tr-check" @checked(in_array($type, $cfg['media_types'], true))>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <div class="grid md:grid-cols-2 gap-4">
                        <label class="tr-label">
                            ข้อความต่อท้ายทุกโพส (เว้นว่างได้)
                            <textarea name="caption_suffix" rows="3" maxlength="500" class="tr-textarea w-full mt-1"
                                      placeholder="เช่น แม่หมอจันทรา สาขาจังหวัดเลย">{{ old('caption_suffix', $cfg['caption_suffix']) }}</textarea>
                        </label>
                        <label class="tr-label">
                            คำที่ห้ามรีโพส (บรรทัดละคำ)
                            <textarea name="exclude_keywords" rows="3" maxlength="2000" class="tr-textarea w-full mt-1"
                                      placeholder="ดวงรายวัน">{{ old('exclude_keywords', implode("\n", $cfg['exclude_keywords'])) }}</textarea>
                            <span class="tr-hint block">โพสที่มีวันที่ในข้อความถูกตัดทิ้งเสมอ ไม่ต้องใส่</span>
                        </label>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกการตั้งค่า</button>
                        <button type="button" class="tr-btn" @click="loadPreview()" :disabled="loading">
                            <i class="fas" :class="loading ? 'fa-spinner fa-spin' : 'fa-eye'" aria-hidden="true"></i> ดูตัวอย่างแผน (ไม่โพสจริง)
                        </button>
                    </div>
                </form>

                @if($page->repost_enabled)
                    <form method="POST" action="{{ route('admin.fortune.reposts.run', $page) }}"
                          data-confirm="{{ 'ตั้งเวลาโพสลง “'.$page->display_label.'” เดี๋ยวนี้?'."\n\n".'ระบบจะสร้างโพสตั้งเวลาไว้ใน Facebook จริง' }}">
                        @csrf
                        <button type="submit" class="tr-btn"><i class="fas fa-bolt" aria-hidden="true"></i> ตั้งเวลาเดี๋ยวนี้ (ไม่ต้องรอรอบ 15 นาที)</button>
                    </form>
                @endif

                {{-- 👁️ ผลดูตัวอย่าง --}}
                <template x-if="preview">
                    <div class="rounded-tr border border-tr-border p-3 text-sm">
                        <div class="font-semibold" :class="preview.ok ? '' : 'text-tr-danger'" x-text="preview.message"></div>
                        <template x-if="preview.planned && preview.planned.length">
                            <div class="tr-table-wrap mt-2">
                                <table class="tr-table">
                                    <thead><tr><th>เวลาโพส</th><th>ประเภท</th><th>ต้นฉบับลงเมื่อ</th><th>ข้อความ</th></tr></thead>
                                    <tbody>
                                        <template x-for="row in preview.planned" :key="row.source_post_id">
                                            <tr>
                                                <td data-label="เวลาโพส" class="whitespace-nowrap" x-text="row.slot_at"></td>
                                                <td data-label="ประเภท" x-text="mediaLabel(row.media_type)"></td>
                                                <td data-label="ต้นฉบับลงเมื่อ" class="whitespace-nowrap text-tr-muted" x-text="row.source_created_at"></td>
                                                <td data-label="ข้อความ">
                                                    <a :href="'https://www.facebook.com/' + row.source_post_id" target="_blank" rel="noopener" class="underline" x-text="row.caption || '(ไม่มีข้อความ)'"></a>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                        </template>
                        <template x-if="preview.skipped && preview.skipped.length">
                            <div class="tr-hint mt-2">
                                <template x-for="why in preview.skipped" :key="why"><div x-text="'· ' + why"></div></template>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </section>
    @endforeach

    {{-- ===== ประวัติ ===== --}}
    <section class="tr-card">
        <form method="GET" action="{{ route('admin.fortune.reposts.index') }}" class="tr-toolbar">
            <h2 class="font-semibold text-tr-ink mr-auto"><i class="fas fa-clock-rotate-left text-tr-gold-strong" aria-hidden="true"></i> ประวัติรีโพส</h2>
            <select name="page_id" class="tr-select" aria-label="สาขา" onchange="this.form.submit()">
                <option value="">ทุกสาขา</option>
                @foreach($pages as $opt)
                    <option value="{{ $opt->id }}" @selected($filterPageId === $opt->id)>{{ $opt->display_label }}</option>
                @endforeach
            </select>
            <select name="status" class="tr-select" aria-label="สถานะ" onchange="this.form.submit()">
                <option value="">ทุกสถานะ</option>
                @foreach(['scheduled' => 'ตั้งเวลาแล้ว', 'published' => 'ขึ้นหน้าเพจแล้ว', 'failed' => 'ส่งไม่ผ่าน', 'cancelled' => 'ยกเลิกแล้ว', 'sending' => 'กำลังส่ง'] as $value => $label)
                    <option value="{{ $value }}" @selected($filterStatus === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </form>

        @if($history->isEmpty())
            <x-royal.empty title="ยังไม่มีประวัติรีโพส" icon="fa-clock-rotate-left" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>เวลาโพส</th><th>สาขา</th><th>ประเภท</th><th>ข้อความ / ต้นฉบับ</th><th>สถานะ</th><th class="act">จัดการ</th></tr>
                    </thead>
                    <tbody>
                        @foreach($history as $row)
                            <tr>
                                <td data-label="เวลาโพส" class="whitespace-nowrap">
                                    <div>{{ $row->slot_at?->format('d/m/Y') }}<span class="sub">{{ $row->slot_at?->format('H:i') }} น.</span></div>
                                </td>
                                <td data-label="สาขา">{{ $row->page?->display_label ?? '—' }}</td>
                                <td data-label="ประเภท" class="whitespace-nowrap">{{ $row->media_label }}</td>
                                <td data-label="ข้อความ / ต้นฉบับ">
                                    <div class="min-w-0 max-w-md">
                                        <div class="line-clamp-2">{{ $row->caption_preview ?: '(ไม่มีข้อความ)' }}</div>
                                        <a href="{{ $row->source_url }}" target="_blank" rel="noopener" class="sub underline">
                                            ต้นฉบับ{{ $row->source_created_at ? ' '.$row->source_created_at->format('d/m/Y H:i') : '' }}
                                            <i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i>
                                        </a>
                                        @if($row->error)
                                            <div class="text-sm text-tr-danger">{{ $row->error }}</div>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="สถานะ">
                                    <x-royal.status :tone="$statusTone[$row->status][0] ?? 'neutral'" :icon="$statusTone[$row->status][1] ?? 'fa-circle'" :label="$row->status_label" />
                                </td>
                                <td data-label="จัดการ" class="act">
                                    @if($row->target_post_id && $row->status === 'published')
                                        <a href="https://www.facebook.com/{{ $row->target_post_id }}" target="_blank" rel="noopener" class="tr-btn tr-btn-sm">ดูโพส</a>
                                    @endif
                                    @if($row->isCancellable())
                                        <form method="POST" action="{{ route('admin.fortune.reposts.cancel', $row) }}" class="inline"
                                              data-confirm="{{ 'ยกเลิกโพสเวลา '.$row->slot_at->format('d/m/Y H:i').' ?'."\n\n".'โพสนี้จะถูกลบออกจากคิวตั้งเวลาของ Facebook และจะไม่ถูกเลือกมาลงสาขานี้อีก' }}"
                                              data-confirm-tone="danger">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline">ยกเลิก</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if(! $history->isEmpty())
        {{ $history->links('components.royal.pagination') }}
    @endif
</div>

<script>
    // 🔁 การ์ดรายสาขา — เปิด/ปิดการตั้งค่า + ดูตัวอย่างแผน (ไม่โพสจริง)
    document.addEventListener('alpine:init', () => {
        Alpine.data('tpRepostCard', (previewUrl, startOpen) => ({
            open: startOpen,
            loading: false,
            preview: null,
            mediaLabel(type) {
                return { photo: 'รูปภาพ', video: 'วิดีโอ', text: 'ข้อความ' }[type] || type;
            },
            async loadPreview() {
                if (this.loading) return;   // กันกดรัว
                this.loading = true;
                try {
                    const res = await fetch(previewUrl, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    this.preview = res.ok
                        ? await res.json()
                        : { ok: false, message: 'ดูแผนไม่สำเร็จ (HTTP ' + res.status + ') — ลองใหม่อีกครั้ง', planned: [], skipped: [] };
                } catch (e) {
                    this.preview = { ok: false, message: 'เชื่อมต่อเซิร์ฟเวอร์ไม่ได้ — ลองใหม่อีกครั้ง', planned: [], skipped: [] };
                } finally {
                    this.loading = false;
                }
            },
        }));
    });
</script>
@endsection
