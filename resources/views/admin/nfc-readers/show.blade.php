@extends('layouts.admin-royal')

@section('title', 'รายละเอียดเครื่องอ่านบัตร NFC - ' . $nfcReader->name)

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header :title="$nfcReader->name" icon="fa-tower-broadcast" sub="รายละเอียดและสถิติการใช้งานเครื่องอ่านบัตร" :back="route('admin.nfc-readers.index')" class="!mb-0">
        <a href="{{ route('admin.nfc-readers.edit', $nfcReader) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-5 gap-3 md:gap-4">
        <x-royal.kpi label="รายการทั้งหมด" :value="number_format($statistics['total_transactions'])" icon="fa-list" />
        <x-royal.kpi label="วันนี้" :value="number_format($statistics['today_transactions'])" icon="fa-calendar-day" />
        <x-royal.kpi label="สำเร็จ" :value="number_format($statistics['completed_transactions'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ล้มเหลว" :value="number_format($statistics['failed_transactions'])" icon="fa-circle-xmark" tone="danger" />
        <x-royal.kpi label="ยอดเงินวันนี้" :value="'฿'.number_format($statistics['total_amount_today'], 2)" icon="fa-coins" />
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <x-royal.card title="ข้อมูลเครื่องอ่านบัตร" icon="fa-circle-info">
            <dl class="tr-dl">
                <div><dt>สถานะ</dt><dd>@include('admin.nfc-readers._status', ['reader' => $nfcReader])</dd></div>
                <div><dt>Reader ID</dt><dd><span class="tr-code">{{ $nfcReader->reader_id }}</span></dd></div>
                <div><dt>Serial Number</dt><dd><span class="tr-code">{{ $nfcReader->serial_number }}</span></dd></div>
                <div><dt>สถานที่</dt><dd>{{ $nfcReader->location }}</dd></div>
                @if($nfcReader->ip_address)<div><dt>IP Address</dt><dd><span class="tr-code">{{ $nfcReader->ip_address }}</span></dd></div>@endif
                @if($nfcReader->mac_address)<div><dt>MAC Address</dt><dd><span class="tr-code">{{ $nfcReader->mac_address }}</span></dd></div>@endif
                <div><dt>Heartbeat ล่าสุด</dt><dd>@if($nfcReader->last_heartbeat){{ $nfcReader->last_heartbeat->format('d/m/Y H:i:s') }}<br><span class="tr-hint">{{ $nfcReader->last_heartbeat->diffForHumans() }}</span>@else ไม่มีข้อมูล @endif</dd></div>
                @if($nfcReader->creator)<div><dt>สร้างโดย</dt><dd>{{ $nfcReader->creator->name }}</dd></div>@endif
                <div><dt>สร้างเมื่อ</dt><dd>{{ $nfcReader->created_at->format('d/m/Y H:i:s') }}</dd></div>
            </dl>
            @if($nfcReader->description)
                <p class="tr-label mt-3 mb-1">คำอธิบาย</p><p class="m-0 whitespace-pre-line">{{ $nfcReader->description }}</p>
            @endif
            @if($nfcReader->settings)
                <p class="tr-label mt-3 mb-1">การตั้งค่า</p>
                <pre class="tr-code block whitespace-pre-wrap break-all m-0">{{ json_encode($nfcReader->settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
            @endif
            <div class="mt-4 space-y-2">
                @if($nfcReader->status === 'active')
                    <form action="{{ route('admin.nfc-readers.deactivate', $nfcReader) }}" method="POST">@csrf
                        <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-circle-stop" aria-hidden="true"></i> ปิดการใช้งาน</button></form>
                @else
                    <form action="{{ route('admin.nfc-readers.activate', $nfcReader) }}" method="POST">@csrf
                        <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-circle-play" aria-hidden="true"></i> เปิดการใช้งาน</button></form>
                @endif
                <form action="{{ route('admin.nfc-readers.maintenance', $nfcReader) }}" method="POST">@csrf
                    <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-wrench" aria-hidden="true"></i> ตั้งค่าปรับปรุง</button></form>
                <form action="{{ route('admin.nfc-readers.destroy', $nfcReader) }}" method="POST"
                      data-confirm="คุณแน่ใจที่จะลบเครื่องอ่านบัตรนี้? การลบจะไม่สามารถกู้คืนได้" data-confirm-ok="ลบ" data-confirm-tone="danger">
                    @csrf @method('DELETE')
                    <button type="submit" class="tr-btn tr-btn-danger-outline tr-btn-block"><i class="fas fa-trash" aria-hidden="true"></i> ลบเครื่องอ่านบัตร</button>
                </form>
            </div>
        </x-royal.card>

        <x-royal.card title="รายการล่าสุด (20 รายการ)" icon="fa-clock-rotate-left" class="xl:col-span-2" flush>
            @if($recentTransactions->isEmpty())
                <x-royal.empty icon="fa-inbox" title="ยังไม่มีรายการธุรกรรม" />
            @else
                <div class="tr-table-wrap"><table class="tr-table">
                    <thead><tr><th>เวลา</th><th>บัตร</th><th>ผู้ใช้</th><th>ประเภท</th><th class="num">จำนวน</th><th>สถานะ</th><th class="act">ดู</th></tr></thead>
                    <tbody>
                        @foreach($recentTransactions as $tx)
                            <tr>
                                <td data-label="เวลา">{{ $tx->created_at->format('d/m/Y') }}<span class="sub">{{ $tx->created_at->format('H:i:s') }}</span></td>
                                <td data-label="บัตร">{{ $tx->nfcCard?->card_number ?? '-' }}</td>
                                <td data-label="ผู้ใช้">{{ $tx->user?->name ?? '-' }}</td>
                                <td data-label="ประเภท">@include('admin.nfc._tx-type')</td>
                                <td data-label="จำนวน" class="num">@include('admin.nfc._tx-amount')</td>
                                <td data-label="สถานะ">@include('admin.nfc._tx-status')</td>
                                <td class="act"><a href="{{ route('admin.nfc-transactions.show', $tx) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด" aria-label="ดูรายละเอียด"><i class="fas fa-eye" aria-hidden="true"></i></a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-royal.card>
    </div>
</div>
@endsection
