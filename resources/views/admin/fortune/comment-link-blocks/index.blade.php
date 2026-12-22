{{--
    คอมเมนต์แปะลิงก์ → บอทบล็อกคนโพสต์อัตโนมัติ

    ตัวแปรจาก FortuneCommentLinkBlockController@index:
    - $blocks : paginator ของ FortuneCommentLinkBlock (with unblockedBy)
    - $stats  : ['total','unread','still_blocked','block_failed','need_delete','today']
    - $filter : 'all'|'unread'|'blocked'|'unblocked'|'need_delete'
    - $search : string

    ทำไมหน้านี้ต้องมี:
    รวมเหตุการณ์ "เจอลิงก์ในคอมเมนต์" ไว้ที่เดียว — ดูว่าบอทซ่อน/บล็อกอะไรไปบ้าง
    ปลดบล็อกคืนได้ และมี permalink ให้กดไปลบถาวรด้วยมือถ้าต้องการ

    (2026-08-15) ได้ pages_read_user_content + pages_manage_engagement แล้ว
    → บอทซ่อนคอมเมนต์เองได้ ไม่ใช่แค่บล็อกคนโพสต์เหมือนเดิม
--}}
@extends('layouts.admin-royal')

@section('title', 'บล็อกคอมเมนต์แปะลิงก์')

@section('content')
<x-royal.page-header title="บล็อกคอมเมนต์แปะลิงก์" icon="fa-link-slash" sub="Link-Spam Comment Moderation — เจอลิงก์ภายนอกในคอมเมนต์ → ซ่อนคอมเมนต์ + บล็อกคนโพสต์ทันที (ห้าม DM + ห้ามคอมเมนต์)">
    @if($stats['unread'] > 0)
        <form method="POST" action="{{ route('admin.fortune.comment-link-blocks.mark-all-read') }}"
              data-confirm="รับทราบทั้งหมด {{ number_format($stats['unread']) }} รายการ ?" data-confirm-ok="รับทราบ">
            @csrf
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-check-double" aria-hidden="true"></i> รับทราบทั้งหมด ({{ number_format($stats['unread']) }})</button>
        </form>
    @endif
</x-royal.page-header>

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'รอแอดมินไปลบ', 'note' => 'Awaiting deletion', 'value' => number_format($stats['need_delete']), 'icon' => 'fa-trash-can', 'tone' => 'danger'],
        ['label' => 'ยังไม่รับทราบ', 'note' => 'Unacknowledged', 'value' => number_format($stats['unread']), 'icon' => 'fa-bell', 'tone' => 'warning'],
        ['label' => 'ยังถูกบล็อก', 'note' => 'Currently blocked', 'value' => number_format($stats['still_blocked']), 'icon' => 'fa-user-slash'],
        ['label' => 'บล็อกไม่สำเร็จ', 'note' => 'Block failed', 'value' => number_format($stats['block_failed']), 'icon' => 'fa-circle-exclamation', 'tone' => 'danger'],
        ['label' => 'วันนี้', 'note' => 'ทั้งหมด '.number_format($stats['total']), 'value' => number_format($stats['today']), 'icon' => 'fa-calendar-day'],
    ]" />

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.fortune.comment-link-blocks.index')" search="search" placeholder="ค้นหาชื่อ, PSID, โดเมน, ข้อความ">
            <select name="filter" class="tr-select" aria-label="สถานะ">
                @foreach(['all' => 'ทั้งหมด', 'link' => 'ความผิด: แปะลิงก์', 'flood' => 'ความผิด: คอมเมนต์รัว', 'need_delete' => 'รอแอดมินไปลบ', 'unread' => 'ยังไม่รับทราบ', 'blocked' => 'ยังถูกบล็อก', 'detect_only' => 'เจอจากสแกนย้อนหลัง (ยังไม่บล็อก)', 'unblocked' => 'ปลดบล็อกแล้ว'] as $value => $label)
                    <option value="{{ $value }}" @selected($filter === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>

        @if($blocks->isEmpty())
            <x-royal.empty title="ยังไม่มีคอมเมนต์แปะลิงก์ในสถานะนี้" icon="fa-shield-halved" />
        @else
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead>
                        <tr><th>ผู้โพสต์</th><th>ลิงก์ที่เจอ / ข้อความ</th><th>ผลการดำเนินการ</th><th>เมื่อ</th><th class="act">จัดการ</th></tr>
                    </thead>
                    <tbody>
                        @foreach($blocks as $block)
                            <tr>
                                <td data-label="ผู้โพสต์">
                                    <div class="min-w-0">
                                        <span class="font-semibold text-tr-ink">{{ $block->display_name ?: '(ไม่มีชื่อ)' }}</span>
                                        <span class="sub font-mono break-all">{{ $block->platform_user_id }}</span>
                                        {{-- แถวที่ยังไม่รับทราบต้องเห็นได้ทันที --}}
                                        @unless($block->is_read)<x-royal.status tone="warning" icon="fa-bell" label="ยังไม่รับทราบ" />@endunless
                                        @if($block->detected_from === 'attachment')
                                            <x-royal.status tone="neutral" icon="fa-paperclip" label="ไม่มีข้อความ (แชร์ลิงก์)" />
                                        @endif
                                    </div>
                                </td>
                                <td data-label="ลิงก์ / ข้อความ" class="max-w-sm">
                                    <div class="min-w-0">
                                        {{-- ระบุความผิดให้ชัด แอดมินจะได้ตัดสินได้เร็ว --}}
                                        @if($block->violation_type === 'flood')
                                            <x-royal.status tone="warning" icon="fa-water" :label="'คอมเมนต์รัว '.($block->flood_count ?: '?').' ครั้งติดกัน'" />
                                        @elseif($block->matched_domain)
                                            <x-royal.status tone="danger" icon="fa-link" :label="$block->matched_domain" />
                                        @endif
                                        @if($block->message)
                                            <span class="sub break-words">{{ \Illuminate\Support\Str::limit($block->message, 160) }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td data-label="ผลการดำเนินการ">
                                    <div class="min-w-0">
                                        @if($block->status === 'unblocked')
                                            <x-royal.status tone="success" icon="fa-lock-open" label="ปลดบล็อกแล้ว" />
                                            @if($block->unblockedBy)<span class="sub">โดย: {{ $block->unblockedBy->name }}</span>@endif
                                        @elseif($block->status === 'detect_only')
                                            <x-royal.status tone="info" icon="fa-magnifying-glass" label="เจอจากสแกนย้อนหลัง" />
                                            <span class="sub">ยังไม่ได้บล็อกใคร</span>
                                        @elseif($block->page_blocked)
                                            <x-royal.status tone="danger" icon="fa-ban" label="บล็อกบนเพจแล้ว" />
                                        @else
                                            <x-royal.status tone="warning" icon="fa-triangle-exclamation" label="บล็อกไม่สำเร็จ" />
                                            @if($block->block_error)<span class="sub break-words">{{ \Illuminate\Support\Str::limit($block->block_error, 90) }}</span>@endif
                                        @endif
                                        <div class="flex flex-wrap gap-1 mt-1">
                                            @if($block->hide_succeeded)
                                                <x-royal.status tone="success" icon="fa-eye-slash" label="บอทซ่อนคอมเมนต์แล้ว" />
                                            @elseif($block->comment_deleted)
                                                <x-royal.status tone="success" icon="fa-trash-can" label="แอดมินลบแล้ว" />
                                            @else
                                                <x-royal.status tone="neutral" icon="fa-comment" label="คอมเมนต์ยังอยู่" />
                                            @endif
                                            @if($block->bot_banned)<x-royal.status tone="neutral" icon="fa-comment-slash" label="บอทเลิกคุย" />@endif
                                        </div>
                                    </div>
                                </td>
                                <td data-label="เมื่อ"><div>{{ $block->created_at->format('d/m/Y') }}<span class="sub">{{ $block->created_at->format('H:i') }} น.</span></div></td>
                                <td data-label="จัดการ" class="act">
                                    <div class="flex flex-wrap justify-end gap-1">
                                        @if($block->permalink)
                                            <a href="{{ $block->permalink }}" target="_blank" rel="noopener noreferrer" class="tr-btn tr-btn-sm"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i> ไปลบคอมเมนต์</a>
                                        @else
                                            <span class="tr-hint">ไม่มี permalink</span>
                                        @endif
                                        @if(! $block->comment_deleted && ! $block->hide_succeeded)
                                            <form method="POST" action="{{ route('admin.fortune.comment-link-blocks.mark-deleted', $block) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-check" aria-hidden="true"></i> ลบแล้ว</button>
                                            </form>
                                        @endif
                                        {{-- ปลดบล็อก (เผื่อบล็อกพลาดคนจริง) --}}
                                        @if($block->status !== 'unblocked')
                                            <form method="POST" action="{{ route('admin.fortune.comment-link-blocks.unblock', $block) }}" class="inline"
                                                  data-confirm="ปลดบล็อก {{ $block->display_name ?: $block->platform_user_id }} ? จะปลดทั้งบนเพจ Facebook และปลดแบนระดับบอท" data-confirm-ok="ปลดบล็อก">
                                                @csrf
                                                <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-lock-open" aria-hidden="true"></i> ปลดบล็อก</button>
                                            </form>
                                        @endif
                                        @unless($block->is_read)
                                            <form method="POST" action="{{ route('admin.fortune.comment-link-blocks.mark-read', $block) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> รับทราบ</button>
                                            </form>
                                        @endunless
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if($blocks->hasPages())
        {{ $blocks->links('components.royal.pagination') }}
    @endif

    {{-- สถานะสิทธิ์ที่ใช้ซ่อนคอมเมนต์ (ข้อความอังกฤษไว้ให้ผู้ตรวจแอปของ Meta อ่าน) --}}
    <section class="tr-card">
        <x-royal.section title="บอทซ่อนคอมเมนต์เองได้แล้ว" icon="fa-shield-halved" hint="Automatic comment hiding is active">
            <p class="text-sm text-tr-muted leading-relaxed">
                แอปได้สิทธิ์ <code class="font-mono">pages_read_user_content</code> (อ่านคอมเมนต์) และ <code class="font-mono">pages_manage_engagement</code> (ซ่อนคอมเมนต์) แล้ว
                บอทจึง <strong>ซ่อนคอมเมนต์สแปม + บล็อกคนโพสต์</strong> ได้เองทันที การซ่อน <strong>ย้อนกลับได้เสมอ</strong> — เจ้าของคอมเมนต์ยังเห็นของตัวเอง คนอื่นไม่เห็น
            </p>
            <p class="tr-hint">The app now holds both permissions, so spam comments are hidden automatically. Hiding is reversible — the author still sees their own comment, other people do not.</p>
            <p class="text-sm text-tr-muted">ปุ่ม <strong>“ไปลบคอมเมนต์”</strong> ยังใช้ได้ ถ้าต้องการลบถาวรด้วยมือ</p>
        </x-royal.section>

        {{-- แจ้งเตือนแอดมินทาง Messenger (ฟรี ไม่กินโควต้าแบบ LINE) --}}
        <x-royal.section title="แจ้งเตือนแอดมินทาง Messenger" icon="fa-paper-plane" hint="วันไหนมีการบล็อก บอทจะทักมาบอกวันละไม่เกิน 1 ครั้ง (บล็อกเพิ่มก็ไม่ทักซ้ำ) แล้วพิมพ์ “สแปม” กลับไปเพื่อดูรายการ + ลิงก์กดไปลบ — Messenger ส่งฟรีไม่จำกัด ต่างจาก LINE ที่คิดโควต้าทุกข้อความ">
            <div class="space-y-4" x-data="{ open: {{ $notifyPsid ? 'false' : 'true' }} }">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    @if($notifyPsid && $notifyEnabled)
                        <x-royal.status tone="success" icon="fa-circle-check" label="เปิดอยู่" />
                    @elseif($notifyPsid)
                        <x-royal.status tone="neutral" icon="fa-circle-minus" label="ปิดอยู่" />
                    @else
                        <x-royal.status tone="danger" icon="fa-circle-xmark" label="ยังไม่ได้ตั้ง" />
                    @endif
                    <button type="button" class="tr-btn tr-btn-sm" @click="open = !open" :aria-expanded="open">
                        <i class="fas" :class="open ? 'fa-xmark' : 'fa-gear'" aria-hidden="true"></i>
                        <span x-text="open ? 'ปิด' : 'ตั้งค่า'">ตั้งค่า</span>
                    </button>
                </div>

                @if(session('bind_code'))
                    <div class="p-4 rounded-xl border border-tr-gold-line bg-tr-raised">
                        <p class="font-semibold text-tr-ink"><i class="fas fa-link text-tr-gold-ink" aria-hidden="true"></i> รหัสผูก (อายุ 10 นาที ใช้ครั้งเดียว)</p>
                        <p class="text-2xl font-bold font-mono tracking-wide text-tr-ink">{{ session('bind_code') }}</p>
                        <p class="tr-hint mt-1">เปิด Messenger ด้วย <strong>บัญชีส่วนตัว</strong> (ไม่ใช่ตอบในนามเพจ) → ทักไปที่เพจแม่หมอ → พิมพ์รหัสนี้ส่งไป</p>
                    </div>
                @endif

                <div x-show="open" x-cloak class="space-y-4">
                    <form method="POST" action="{{ route('admin.fortune.comment-link-blocks.notify.save') }}" class="space-y-3">
                        @csrf
                        <div>
                            <label class="tr-label" for="admin_notify_psid">PSID ของแอดมิน (Facebook) — หลายคนคั่นด้วย ,</label>
                            <input type="text" id="admin_notify_psid" name="admin_notify_psid" value="{{ $notifyPsid }}" placeholder="26165964502999706, 37818258501105933" class="tr-input w-full font-mono">
                            @if($notifyPsid)
                                <p class="tr-hint mt-1">ส่งอยู่ {{ count(array_filter(preg_split('/[,\s]+/', $notifyPsid) ?: [])) }} คน</p>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="hidden" name="admin_notify_enabled" value="0">
                                <input type="checkbox" name="admin_notify_enabled" value="1" class="tr-switch" @checked($notifyEnabled)>
                                <span class="text-tr-ink">เปิดการแจ้งเตือน</span>
                            </label>
                            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึก</button>
                        </div>
                    </form>

                    {{-- ตัวเลือก PSID ที่เดาได้จากประวัติดูดวงของแอดมินเอง --}}
                    @if(! empty($psidCandidates))
                        <div class="p-4 rounded-xl border border-tr-line bg-tr-raised space-y-1">
                            <p class="font-semibold text-tr-ink text-sm"><i class="fas fa-magnifying-glass text-tr-gold-ink" aria-hidden="true"></i> เจอ PSID ที่น่าจะเป็นแอดมิน จากประวัติดูดวง — กดคัดลอกไปวางด้านบนได้เลย</p>
                            @foreach($psidCandidates as $c)
                                <div class="flex flex-wrap items-center gap-3 text-sm">
                                    <span class="font-mono font-semibold text-tr-ink">{{ $c['psid'] }}</span>
                                    <span class="text-tr-muted">{{ $c['name'] }}</span>
                                    @if($c['last_seen'])<span class="tr-hint">ล่าสุด {{ \Illuminate\Support\Str::limit($c['last_seen'], 10, '') }}</span>@endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.fortune.comment-link-blocks.notify.bind-code') }}">
                            @csrf
                            <button type="submit" class="tr-btn"><i class="fas fa-key" aria-hidden="true"></i> ออกรหัสผูก (ถ้าไม่รู้ PSID)</button>
                        </form>
                        <form method="POST" action="{{ route('admin.fortune.comment-link-blocks.notify.test') }}">
                            @csrf
                            <button type="submit" class="tr-btn"><i class="fas fa-paper-plane" aria-hidden="true"></i> ทดสอบส่งเดี๋ยวนี้</button>
                        </form>
                    </div>

                    <p class="tr-hint"><i class="fas fa-triangle-exclamation text-tr-warning" aria-hidden="true"></i>
                        Messenger ส่งได้เฉพาะภายใน <strong>24 ชม.</strong> นับจากที่แอดมินคุยกับเพจครั้งล่าสุด
                        ถ้า “ทดสอบส่ง” ไม่ผ่าน ให้ทักเพจจากบัญชีส่วนตัวสัก 1 ข้อความก่อน
                        — หลังจากนั้นทุกครั้งที่ตอบ “สแปม” กรอบ 24 ชม. จะต่ออายุเองอัตโนมัติ
                    </p>
                </div>
            </div>
        </x-royal.section>
    </section>
</div>
@endsection
