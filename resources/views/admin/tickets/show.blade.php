@extends('layouts.admin-royal')

@section('title', 'รายละเอียด Ticket #' . $ticket->ticket_number)

@section('content')
{{--
    รายละเอียด Ticket (ธีม V4 นวลทองคำ)
    คง route/ฟอร์ม/Alpine auto-submit เดิม 100%
    ของเดิมมี HTML พังหลายจุด (style="..." ซ้อนอยู่ใน class="...", attribute หลุดนอก class) — แก้หมดในรอบนี้
--}}
@php
    $prioMeta = [
        'critical' => ['danger', 'วิกฤต'],
        'high'     => ['warning', 'สูง'],
        'medium'   => ['info', 'ปานกลาง'],
        'low'      => ['neutral', 'ต่ำ'],
    ];
    $statusMeta = [
        'open'             => ['info', 'เปิด'],
        'in_progress'      => ['warning', 'กำลังดำเนินการ'],
        'waiting_customer' => ['neutral', 'รอลูกค้า'],
        'resolved'         => ['success', 'แก้ไขแล้ว'],
        'closed'           => ['neutral', 'ปิด'],
    ];
    [$prioTone, $prioLabel] = $prioMeta[$ticket->priority] ?? ['neutral', $ticket->priority];
    [$statTone, $statLabel] = $statusMeta[$ticket->status] ?? ['neutral', $ticket->status];
@endphp

<div class="flex flex-col gap-4">

    {{-- ===== Header ===== --}}
    <x-royal.page-header :title="$ticket->subject" icon="fa-ticket" :back="route('admin.tickets.index')"
        :sub="'สร้างโดย '.($ticket->user?->name ?: 'ไม่ระบุชื่อ').' · '.$ticket->created_at->format('d/m/Y H:i').' · '.$ticket->created_at->diffForHumans()">
        <span class="tr-pill font-mono">#{{ $ticket->ticket_number }}</span>
        <span class="tr-pill is-{{ $prioTone }}">ความสำคัญ: {{ $prioLabel }}</span>
        <span class="tr-pill is-{{ $statTone }}">สถานะ: {{ $statLabel }}</span>
    </x-royal.page-header>

    <div class="grid xl:grid-cols-3 items-start gap-4">


        {{-- ===================== คอลัมน์ซ้าย: บทสนทนา ===================== --}}
        <div class="xl:col-span-2 flex flex-col gap-4 min-w-0">

            {{-- ข้อความต้นเรื่อง --}}
            <div class="tr-card tr-card-body p-5" style="border-left:4px solid var(--tr-info)">
                <div class="flex items-start gap-3.5">
                    <span class="border border-tr-border w-12 h-12 rounded-full text-lg font-bold flex items-center justify-center shrink-0 bg-tr-info-fill text-white">
                        {{ mb_strtoupper(mb_substr($ticket->user?->name ?: '?', 0, 1)) }}
                    </span>
                    <div class="flex-1 min-w-0">
                        <div class="flex flex-wrap items-start justify-between gap-2.5 mb-2">
                            <div>
                                <div class="text-base font-bold text-tr-ink">{{ $ticket->user?->name ?: 'ไม่ระบุชื่อ' }}</div>
                                <div class="text-xs text-tr-muted">{{ $ticket->user?->email ?: '-' }}</div>
                            </div>
                            <div class="text-right whitespace-nowrap">
                                <div class="text-xs text-tr-muted">{{ $ticket->created_at->format('d/m/Y') }}</div>
                                <div class="text-xs text-tr-muted opacity-80">{{ $ticket->created_at->format('H:i') }}</div>
                            </div>
                        </div>
                        <div class="rounded-lg border border-tr-border bg-tr-sunken p-3.5">
                            <p class="m-0 text-sm text-tr-ink whitespace-pre-wrap leading-relaxed">{{ $ticket->description }}</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ไทม์ไลน์การตอบกลับ --}}
            @foreach($ticket->replies as $reply)
                @php
                    $isStaff = $reply->isFromStaff();
                    $accent = $reply->is_internal_note ? '#e0a52e' : ($isStaff ? '#b79ae8' : '#5aa07e');
                @endphp
                <div class="tr-card tr-card-body p-5" style="border-left:4px solid {{ $accent }}">
                    @if($reply->is_internal_note)
                        <div class="mb-3">
                            <span class="tr-pill bg-tr-warning-soft text-tr-warning font-bold">
                                <i class="fa-solid fa-lock"></i> บันทึกภายใน (เฉพาะพนักงาน)
                            </span>
                        </div>
                    @endif

                    <div class="flex items-start gap-3.5">
                        <span class="border border-tr-border bg-tr-surface w-12 h-12 rounded-full text-lg font-bold flex items-center justify-center shrink-0" style="background:{{ $isStaff ? '#b79ae8' : '#5aa07e' }}">
                            {{ mb_strtoupper(mb_substr($reply->user?->name ?: '?', 0, 1)) }}
                        </span>
                        <div class="flex-1 min-w-0">
                            <div class="flex flex-wrap items-start justify-between gap-2.5 mb-2">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-base font-bold text-tr-ink">{{ $reply->user?->name ?: 'ไม่ระบุชื่อ' }}</span>
                                        @if($isStaff)
                                            <span class="tr-pill text-tr-violet font-bold" style="background:rgba(183,154,232,.18)">
                                                <i class="fa-solid fa-shield-halved"></i> พนักงาน
                                            </span>
                                        @else
                                            <span class="tr-pill bg-tr-success-soft text-tr-success font-bold">
                                                <i class="fa-solid fa-user"></i> ลูกค้า
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-tr-muted mt-0.5">{{ $reply->user?->email ?: '-' }}</div>
                                </div>
                                <div class="text-right whitespace-nowrap">
                                    <div class="text-xs text-tr-muted">{{ $reply->created_at->format('d/m/Y') }}</div>
                                    <div class="text-xs text-tr-muted opacity-80">{{ $reply->created_at->format('H:i') }}</div>
                                </div>
                            </div>
                            <div class="rounded-lg border border-tr-border bg-tr-sunken p-3.5">
                                <p class="m-0 text-sm text-tr-ink whitespace-pre-wrap leading-relaxed">{{ $reply->message }}</p>
                            </div>
                            <div class="text-xs text-tr-muted mt-1.5">{{ $reply->created_at->diffForHumans() }}</div>
                        </div>
                    </div>
                </div>
            @endforeach

            {{-- ฟอร์มตอบกลับ --}}
            @if(!$ticket->isClosed())
                <div class="tr-card tr-card-body p-5">
                    <div class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink mb-3.5"><i class="fa-solid fa-reply"></i> ตอบกลับ Ticket</div>

                    <form method="POST" action="{{ route('admin.tickets.reply', $ticket->id) }}">
                        @csrf
                        <div class="mb-3.5">
                            <label class="block text-xs text-tr-muted font-semibold mb-1.5">ข้อความ</label>
                            <textarea class="tr-textarea" name="message" rows="6" required placeholder="พิมพ์ข้อความตอบกลับ..."></textarea>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label class="rounded-lg border border-tr-border bg-tr-sunken flex items-center gap-2 py-2 px-3.5 cursor-pointer">
                                <input class="w-[15px] h-[15px] cursor-pointer" type="checkbox" name="is_internal_note" value="1" style="accent-color:var(--tr-warning)">
                                <span class="text-xs font-semibold text-tr-warning">
                                    <i class="fa-solid fa-lock"></i> บันทึกภายใน (เฉพาะพนักงานเห็น)
                                </span>
                            </label>
                            <button type="submit" class="tr-btn tr-btn-primary font-bold">
                                <i class="fa-solid fa-paper-plane"></i> ส่งข้อความ
                            </button>
                        </div>
                    </form>
                </div>
            @else
                <div class="tr-card tr-card-body py-10 px-5 text-center">
                    <i class="fa-solid fa-lock text-4xl text-tr-muted opacity-50 block mb-3.5"></i>
                    <div class="text-base font-bold text-tr-ink mb-1.5">Ticket นี้ถูกปิดแล้ว</div>
                    <p class="m-0 text-sm text-tr-muted">ไม่สามารถตอบกลับได้ กรุณาเปิด Ticket ใหม่หากต้องการติดต่อ</p>
                </div>
            @endif
        </div>

        {{-- ===================== คอลัมน์ขวา: แผงควบคุม ===================== --}}
        <div class="flex flex-col gap-4 min-w-0">

            {{-- ข้อมูล Ticket + ฟอร์มเปลี่ยนค่า (auto-submit ตอน change เหมือนเดิม) --}}
            <div class="tr-card tr-card-body p-5">
                <div class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink mb-4"><i class="fa-solid fa-circle-info"></i> ข้อมูล Ticket</div>

                <div class="flex flex-col gap-3.5">
                    {{-- สถานะ --}}
                    <div>
                        <label class="block text-xs text-tr-muted font-semibold mb-1.5">สถานะ</label>
                        <form method="POST" action="{{ route('admin.tickets.update-status', $ticket->id) }}" x-data="{}">
                            @csrf
                            @method('PUT')
                            <select class="tr-select" name="status" @change="$el.form.submit()">
                                    @foreach($statusMeta as $key => [$tone, $label])
                                        <option value="{{ $key }}" {{ $ticket->status === $key ? 'selected' : '' }}>{{ $label }}</option>
                                    @endforeach
                                </select>
                        </form>
                    </div>

                    {{-- ความสำคัญ --}}
                    <div>
                        <label class="block text-xs text-tr-muted font-semibold mb-1.5">ความสำคัญ</label>
                        <form method="POST" action="{{ route('admin.tickets.update-priority', $ticket->id) }}" x-data="{}">
                            @csrf
                            @method('PUT')
                            <select class="tr-select" name="priority" @change="$el.form.submit()">
                                    @foreach(['low','medium','high','critical'] as $key)
                                        <option value="{{ $key }}" {{ $ticket->priority === $key ? 'selected' : '' }}>{{ $prioMeta[$key][1] }}</option>
                                    @endforeach
                                </select>
                        </form>
                    </div>

                    {{-- หมวดหมู่ --}}
                    <div>
                        <label class="block text-xs text-tr-muted font-semibold mb-1.5">หมวดหมู่</label>
                        <form method="POST" action="{{ route('admin.tickets.update-category', $ticket->id) }}" x-data="{}">
                            @csrf
                            @method('PUT')
                            <select class="tr-select" name="category_id" @change="$el.form.submit()">
                                    <option value="">เลือกหมวดหมู่</option>
                                    @foreach($categories as $category)
                                        <option value="{{ $category->id }}" {{ (int) $ticket->category_id === (int) $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                                    @endforeach
                                </select>
                        </form>
                    </div>

                    {{-- มอบหมายให้ --}}
                    <div>
                        <label class="block text-xs text-tr-muted font-semibold mb-1.5">มอบหมายให้</label>
                        <form method="POST" action="{{ route('admin.tickets.assign', $ticket->id) }}" x-data="{}">
                            @csrf
                            <select class="tr-select" name="assigned_to" @change="$el.form.submit()">
                                    <option value="">ไม่มอบหมาย</option>
                                    @foreach($staffUsers as $staff)
                                        <option value="{{ $staff->id }}" {{ (int) $ticket->assigned_to === (int) $staff->id ? 'selected' : '' }}>{{ $staff->name }}</option>
                                    @endforeach
                                </select>
                        </form>
                    </div>

                    <div class="tr-divider my-0.5 mx-0"></div>

                    {{-- ไทม์ไลน์ --}}
                    @php
                        $timeline = [];
                        $timeline[] = ['fa-clock', '#5689b8', 'สร้างเมื่อ', $ticket->created_at];
                        if ($ticket->last_reply_at) {
                            $timeline[] = ['fa-comment', '#5aa07e', 'ตอบกลับล่าสุด', $ticket->last_reply_at];
                        }
                        if ($ticket->resolved_at) {
                            $timeline[] = ['fa-circle-check', '#b79ae8', 'แก้ไขเมื่อ', $ticket->resolved_at];
                        }
                    @endphp
                    <div class="flex flex-col gap-3">
                        @foreach($timeline as [$icon, $color, $label, $when])
                            <div class="flex items-center gap-2.5">
                                <span class="rounded-lg border border-tr-border bg-tr-surface w-8 h-8 text-sm flex items-center justify-center shrink-0" style="background:{{ $color }}">
                                    <i class="fa-solid {{ $icon }} text-white"></i>
                                </span>
                                <div class="min-w-0">
                                    <div class="text-xs font-bold text-tr-muted">{{ $label }}</div>
                                    <div class="text-sm font-bold text-tr-ink">{{ $when->format('d/m/Y H:i') }}</div>
                                    <div class="text-xs text-tr-muted">{{ $when->diffForHumans() }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- ข้อมูลผู้ใช้ --}}
            <div class="tr-card tr-card-body p-5">
                <div class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink mb-4"><i class="fa-solid fa-user"></i> ข้อมูลผู้ใช้</div>

                <div class="flex items-center gap-3.5 mb-4">
                    <span class="border border-tr-border w-[54px] h-[54px] rounded-full text-xl font-bold flex items-center justify-center shrink-0 bg-tr-info-fill text-white">
                        {{ mb_strtoupper(mb_substr($ticket->user?->name ?: '?', 0, 1)) }}
                    </span>
                    <div class="min-w-0">
                        <div class="text-base font-bold text-tr-ink">{{ $ticket->user?->name ?: 'ไม่ระบุชื่อ' }}</div>
                        <div class="text-xs text-tr-muted break-all">{{ $ticket->user?->email ?: '-' }}</div>
                    </div>
                </div>

                @if($ticket->user && Route::has('admin.users.show'))
                    <a href="{{ route('admin.users.show', $ticket->user->id) }}" class="tr-btn w-full justify-center font-bold"
                      >
                        <i class="fa-solid fa-up-right-from-square"></i> ดูโปรไฟล์ผู้ใช้
                    </a>
                @endif
            </div>

            {{-- การดำเนินการ --}}
            <div class="tr-card tr-card-body p-5" style="border-left:4px solid var(--tr-danger)">
                <div class="flex items-center gap-2 text-base font-bold [&>i]:text-tr-gold-ink mb-3.5"><i class="fa-solid fa-bolt"></i> การดำเนินการ</div>
                <form method="POST" action="{{ route('admin.tickets.destroy', $ticket->id) }}"
                      data-confirm="คุณแน่ใจหรือไม่ว่าต้องการลบ Ticket นี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="tr-btn w-full justify-center bg-tr-danger-fill text-white font-bold"
                            style="border-color:var(--tr-danger)">
                        <i class="fa-solid fa-trash"></i> ลบ Ticket
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
