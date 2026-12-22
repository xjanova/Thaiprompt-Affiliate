@extends('layouts.admin-royal')

@section('title', 'รายละเอียด Broadcast')

@section('content')
@php($bcStatus = ['draft' => ['แบบร่าง', 'muted', 'fa-pen'], 'scheduled' => ['ตั้งเวลาไว้', 'info', 'fa-clock'], 'sending' => ['กำลังส่ง', 'warning', 'fa-paper-plane'], 'sent' => ['ส่งแล้ว', 'success', 'fa-circle-check'], 'failed' => ['ล้มเหลว', 'danger', 'fa-circle-xmark']])
@php([$label, $tone, $icon] = $bcStatus[$broadcast->status] ?? [$broadcast->status, 'muted', 'fa-circle'])
@php($bcTarget = ['all' => 'ผู้ใช้ทั้งหมด', 'users' => 'สมาชิกทั่วไป', 'sellers' => 'ผู้ขาย', 'custom' => 'กำหนดเอง'])
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="$broadcast->name" icon="fa-bullhorn" sub="รายละเอียด Broadcast" :back="route('admin.line-bot.broadcast.index')">
        <x-royal.status :tone="$tone" :icon="$icon" :label="$label" />
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ผู้รับเป้าหมาย" :value="number_format($broadcast->total_recipients ?? 0)" unit="คน" icon="fa-users" />
        <x-royal.kpi label="ส่งสำเร็จ" :value="number_format($broadcast->sent_count)" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ส่งไม่สำเร็จ" :value="number_format($broadcast->failed_count)" icon="fa-circle-xmark" tone="danger" />
        <x-royal.kpi label="ความคืบหน้า" :value="number_format($broadcast->total_recipients > 0 ? $broadcast->sent_count / $broadcast->total_recipients * 100 : 0, 1)" unit="%" icon="fa-gauge-high" tone="info" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="เนื้อหาข้อความ" icon="fa-comment-dots" class="xl:col-span-2">
            @if($broadcast->message_type === 'flex')
                <p class="m-0"><i class="fas fa-shapes text-tr-gold-ink" aria-hidden="true"></i> Flex Template: <b>{{ $broadcast->flexTemplate?->name ?? 'ไม่พบ Template' }}</b></p>
            @else
                <p class="whitespace-pre-line break-words m-0">{{ $broadcast->content ?: '—' }}</p>
            @endif
            @if($broadcast->error_message)
                <div class="tr-alert is-danger mt-3"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><div class="break-words">{{ $broadcast->error_message }}</div></div>
            @endif
        </x-royal.card>

        <div class="space-y-4 md:space-y-5">
            <x-royal.card title="รายละเอียด" icon="fa-circle-info">
                <dl class="tr-dl">
                    <div><dt>กลุ่มเป้าหมาย</dt><dd>{{ $bcTarget[$broadcast->target_type] ?? $broadcast->target_type }}</dd></div>
                    <div><dt>ประเภทข้อความ</dt><dd>{{ ucfirst($broadcast->message_type) }}</dd></div>
                    <div><dt>สร้างเมื่อ</dt><dd>{{ $broadcast->created_at->format('d/m/Y H:i') }}</dd></div>
                    @if($broadcast->creator)<div><dt>ผู้สร้าง</dt><dd>{{ $broadcast->creator->name }}</dd></div>@endif
                    @if($broadcast->scheduled_at)<div><dt>ตั้งเวลาส่ง</dt><dd>{{ $broadcast->scheduled_at->format('d/m/Y H:i') }}</dd></div>@endif
                    @if($broadcast->sent_at)<div><dt>ส่งเมื่อ</dt><dd>{{ $broadcast->sent_at->format('d/m/Y H:i') }}</dd></div>@endif
                </dl>
            </x-royal.card>

            @if($broadcast->status === 'draft' || $broadcast->status === 'scheduled')
                <x-royal.card title="การดำเนินการ" icon="fa-bolt">
                    <div class="grid gap-2">
                        <form method="POST" action="{{ route('admin.line-bot.broadcast.send', $broadcast->id) }}" data-once
                              data-confirm="ส่ง “{{ $broadcast->name }}” ถึง {{ number_format($broadcast->total_recipients) }} คนเลยหรือไม่? ข้อความที่ส่งแล้วเรียกคืนไม่ได้ และนับโควต้าข้อความ LINE" data-confirm-ok="ส่งเลย">
                            @csrf
                            <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งเดี๋ยวนี้</button>
                        </form>
                        <form method="POST" action="{{ route('admin.line-bot.broadcast.destroy', $broadcast->id) }}"
                              data-confirm="ลบแคมเปญ “{{ $broadcast->name }}” ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                        </form>
                    </div>
                </x-royal.card>
            @endif
        </div>
    </div>
</div>
@endsection
