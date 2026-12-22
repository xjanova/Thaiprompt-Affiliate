@extends('layouts.admin-royal')

@section('title', 'Broadcast Messages')

@section('content')
@php($bcStatus = ['draft' => ['แบบร่าง', 'muted', 'fa-pen'], 'scheduled' => ['ตั้งเวลาไว้', 'info', 'fa-clock'], 'sending' => ['กำลังส่ง', 'warning', 'fa-paper-plane'], 'sent' => ['ส่งแล้ว', 'success', 'fa-circle-check'], 'failed' => ['ล้มเหลว', 'danger', 'fa-circle-xmark']])
@php($bcTarget = ['all' => 'ผู้ใช้ทั้งหมด', 'users' => 'สมาชิกทั่วไป', 'sellers' => 'ผู้ขาย', 'custom' => 'กำหนดเอง'])
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="Broadcast" icon="fa-bullhorn" sub="ส่งข้อความ LINE ถึงผู้ใช้หลายคนพร้อมกัน">
        <a href="{{ route('admin.line-bot.broadcast.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้าง Broadcast</a>
    </x-royal.page-header>

    <section class="tr-card">
        @if($broadcasts->count())
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>แคมเปญ</th><th>กลุ่มเป้าหมาย</th><th class="num">ผู้รับ</th><th class="num">ส่งสำเร็จ</th><th>ตั้งเวลา</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                    <tbody>
                        @foreach($broadcasts as $broadcast)
                            @php([$label, $tone, $icon] = $bcStatus[$broadcast->status] ?? [$broadcast->status, 'muted', 'fa-circle'])
                            <tr>
                                <td data-label="แคมเปญ"><span class="min-w-0"><b>{{ $broadcast->name }}</b><span class="sub break-all">{{ Str::limit($broadcast->content ?: $broadcast->flexTemplate?->name, 120) }}</span></span></td>
                                <td data-label="กลุ่มเป้าหมาย">{{ $bcTarget[$broadcast->target_type] ?? $broadcast->target_type }}</td>
                                <td data-label="ผู้รับ" class="num">{{ number_format($broadcast->total_recipients) }}</td>
                                <td data-label="ส่งสำเร็จ" class="num">{{ number_format($broadcast->sent_count) }}</td>
                                <td data-label="ตั้งเวลา">{{ $broadcast->scheduled_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                <td data-label="สถานะ"><x-royal.status :tone="$tone" :icon="$icon" :label="$label" /></td>
                                <td class="act">
                                    <a href="{{ route('admin.line-bot.broadcast.show', $broadcast->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i> ดู</a>
                                    @if($broadcast->status === 'draft' || $broadcast->status === 'scheduled')
                                        <form method="POST" action="{{ route('admin.line-bot.broadcast.send', $broadcast->id) }}" class="inline" data-once
                                              data-confirm="ส่ง “{{ $broadcast->name }}” ถึง {{ number_format($broadcast->total_recipients) }} คนเลยหรือไม่? ข้อความที่ส่งแล้วเรียกคืนไม่ได้ และนับโควต้าข้อความ LINE" data-confirm-ok="ส่งเลย">
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งเลย</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <x-royal.empty icon="fa-bullhorn" title="ยังไม่มี Broadcast" text="เริ่มสร้างแคมเปญแรกได้เลย">
                <a href="{{ route('admin.line-bot.broadcast.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้าง Broadcast</a>
            </x-royal.empty>
        @endif
    </section>

    {{ $broadcasts->links('components.royal.pagination') }}
</div>
@endsection
