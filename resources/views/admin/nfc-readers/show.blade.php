@extends('layouts.admin-v3')

@section('title', 'รายละเอียดเครื่องอ่านบัตร NFC - ' . $nfcReader->name)

@section('content')
<div class="">
    {{-- Header Section --}}
    <div class="flex items-center justify-between mb-6">
        <div class="flex items-center gap-4">
            <a href="{{ route('admin.nfc-readers.index') }}"
               class="text-tr-muted hover:text-tr-ink transition-colors">
                <i class="fas fa-arrow-left text-xl"></i>
            </a>
            <div>
                <h1 class="text-2xl font-bold text-tr-ink flex items-center gap-3">
                    <i class="fas fa-broadcast-tower text-tr-info"></i>
                    {{ $nfcReader->name }}
                </h1>
                <p class="text-sm text-tr-muted mt-1">
                    รายละเอียดและสถิติการใช้งานเครื่องอ่านบัตร
                </p>
            </div>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('admin.nfc-readers.edit', $nfcReader) }}"
               class="px-6 py-3 rounded-lg font-semibold transition-all duration-200 flex items-center gap-2 bg-tr-primary text-tr-on-primary">
                <i class="fas fa-edit"></i>
                แก้ไข
            </a>
        </div>
    </div>

    {{-- Success/Error Messages --}}
    @if(session('success'))
        <div class="border-l-4 border-tr-success text-tr-success px-6 py-4 rounded-lg mb-6 bg-tr-success-soft"
             x-data="{ show: true }"
             x-show="show"
             x-transition
             x-init="setTimeout(() => show = false, 5000)">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <i class="fas fa-check-circle text-xl"></i>
                    <span>{{ session('success') }}</span>
                </div>
                <button @click="show = false" class="text-tr-success hover:text-tr-success">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="border-l-4 border-tr-danger text-tr-danger px-6 py-4 rounded-lg mb-6 bg-tr-danger-soft"
             x-data="{ show: true }"
             x-show="show"
             x-transition>
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <i class="fas fa-exclamation-circle text-xl"></i>
                    <span>{{ session('error') }}</span>
                </div>
                <button @click="show = false" class="text-tr-danger hover:text-tr-danger">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
    @endif

    {{-- Statistics Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4 mb-6">
        {{-- Total Transactions --}}
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium">รายการทั้งหมด</p>
                    <h3 class="text-3xl font-bold mt-1">{{ number_format($statistics['total_transactions']) }}</h3>
                </div>
                <div class="rounded-full p-4 bg-white/15">
                    <i class="fas fa-list text-2xl"></i>
                </div>
            </div>
        </div>

        {{-- Today Transactions --}}
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium">วันนี้</p>
                    <h3 class="text-3xl font-bold mt-1">{{ number_format($statistics['today_transactions']) }}</h3>
                </div>
                <div class="rounded-full p-4 bg-white/15">
                    <i class="fas fa-calendar-day text-2xl"></i>
                </div>
            </div>
        </div>

        {{-- Completed --}}
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium">สำเร็จ</p>
                    <h3 class="text-3xl font-bold mt-1">{{ number_format($statistics['completed_transactions']) }}</h3>
                </div>
                <div class="rounded-full p-4 bg-white/15">
                    <i class="fas fa-check-circle text-2xl"></i>
                </div>
            </div>
        </div>

        {{-- Failed --}}
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium">ล้มเหลว</p>
                    <h3 class="text-3xl font-bold mt-1">{{ number_format($statistics['failed_transactions']) }}</h3>
                </div>
                <div class="rounded-full p-4 bg-white/15">
                    <i class="fas fa-times-circle text-2xl"></i>
                </div>
            </div>
        </div>

        {{-- Total Amount Today --}}
        <div class="rounded-xl p-6 text-white bg-tr-navy">
            <div class="flex items-center justify-between">
                <div>
                    <p class="text-white/85 text-sm font-medium">ยอดเงินวันนี้</p>
                    <h3 class="text-2xl font-bold mt-1">฿{{ number_format($statistics['total_amount_today'], 2) }}</h3>
                </div>
                <div class="rounded-full p-4 bg-white/15">
                    <i class="fas fa-dollar-sign text-2xl"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        {{-- Reader Information --}}
        <div class="lg:col-span-1">
            <div class="rounded-xl border border-tr-border p-6 bg-tr-surface">
                <h3 class="text-lg font-semibold text-tr-ink mb-4 flex items-center gap-2">
                    <i class="fas fa-info-circle text-tr-info"></i>
                    ข้อมูลเครื่องอ่านบัตร
                </h3>

                <div class="space-y-4">
                    {{-- Status Badge --}}
                    <div class="flex items-center justify-between pb-3 border-b border-tr-border">
                        <span class="text-sm text-tr-muted">สถานะ</span>
                        <div class="flex gap-2">
                            @if($nfcReader->status === 'active')
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-success bg-tr-success-soft">
                                    <i class="fas fa-check-circle mr-1"></i>
                                    เปิดใช้งาน
                                </span>
                            @elseif($nfcReader->status === 'inactive')
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-ink bg-tr-sunken">
                                    <i class="fas fa-times-circle mr-1"></i>
                                    ปิดใช้งาน
                                </span>
                            @elseif($nfcReader->status === 'maintenance')
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-warning bg-tr-warning-soft">
                                    <i class="fas fa-wrench mr-1"></i>
                                    ปรับปรุง
                                </span>
                            @endif

                            @if($nfcReader->isOnline())
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-success bg-tr-success-soft">
                                    <i class="fas fa-wifi mr-1"></i>
                                    ออนไลน์
                                </span>
                            @else
                                <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold text-tr-danger bg-tr-danger-soft">
                                    <i class="fas fa-wifi-slash mr-1"></i>
                                    ออฟไลน์
                                </span>
                            @endif
                        </div>
                    </div>

                    {{-- Reader ID --}}
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-tr-muted">Reader ID</span>
                        <span class="text-sm font-mono font-semibold text-tr-ink">{{ $nfcReader->reader_id }}</span>
                    </div>

                    {{-- Serial Number --}}
                    <div class="flex items-center justify-between">
                        <span class="text-sm text-tr-muted">Serial Number</span>
                        <span class="text-sm font-mono text-tr-ink">{{ $nfcReader->serial_number }}</span>
                    </div>

                    {{-- Location --}}
                    <div class="flex items-start justify-between">
                        <span class="text-sm text-tr-muted">สถานที่</span>
                        <span class="text-sm text-tr-ink text-right">{{ $nfcReader->location }}</span>
                    </div>

                    {{-- IP Address --}}
                    @if($nfcReader->ip_address)
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-tr-muted">IP Address</span>
                            <span class="text-sm font-mono text-tr-ink">{{ $nfcReader->ip_address }}</span>
                        </div>
                    @endif

                    {{-- MAC Address --}}
                    @if($nfcReader->mac_address)
                        <div class="flex items-center justify-between">
                            <span class="text-sm text-tr-muted">MAC Address</span>
                            <span class="text-sm font-mono text-tr-ink">{{ $nfcReader->mac_address }}</span>
                        </div>
                    @endif

                    {{-- Last Heartbeat --}}
                    <div class="flex items-start justify-between pt-3 border-t border-tr-border">
                        <span class="text-sm text-tr-muted">Heartbeat ล่าสุด</span>
                        <div class="text-right">
                            @if($nfcReader->last_heartbeat)
                                <div class="text-sm text-tr-ink">{{ $nfcReader->last_heartbeat->diffForHumans() }}</div>
                                <div class="text-xs text-tr-muted">{{ $nfcReader->last_heartbeat->format('d/m/Y H:i:s') }}</div>
                            @else
                                <span class="text-sm text-tr-muted italic">ไม่มีข้อมูล</span>
                            @endif
                        </div>
                    </div>

                    {{-- Created By --}}
                    @if($nfcReader->creator)
                        <div class="flex items-center justify-between pt-3 border-t border-tr-border">
                            <span class="text-sm text-tr-muted">สร้างโดย</span>
                            <span class="text-sm text-tr-ink">{{ $nfcReader->creator->name }}</span>
                        </div>
                    @endif

                    {{-- Created At --}}
                    <div class="flex items-start justify-between">
                        <span class="text-sm text-tr-muted">สร้างเมื่อ</span>
                        <div class="text-right">
                            <div class="text-sm text-tr-ink">{{ $nfcReader->created_at->diffForHumans() }}</div>
                            <div class="text-xs text-tr-muted">{{ $nfcReader->created_at->format('d/m/Y H:i:s') }}</div>
                        </div>
                    </div>
                </div>

                {{-- Description --}}
                @if($nfcReader->description)
                    <div class="mt-4 pt-4 border-t border-tr-border">
                        <h4 class="text-sm font-semibold text-tr-ink mb-2">คำอธิบาย</h4>
                        <p class="text-sm text-tr-muted">{{ $nfcReader->description }}</p>
                    </div>
                @endif

                {{-- Settings --}}
                @if($nfcReader->settings)
                    <div class="mt-4 pt-4 border-t border-tr-border">
                        <h4 class="text-sm font-semibold text-tr-ink mb-2">การตั้งค่า</h4>
                        <pre class="text-xs p-3 rounded-lg overflow-x-auto font-mono bg-tr-sunken">{{ json_encode($nfcReader->settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    </div>
                @endif

                {{-- Actions --}}
                <div class="mt-6 pt-4 border-t border-tr-border space-y-2">
                    @if($nfcReader->status === 'active')
                        <form action="{{ route('admin.nfc-readers.deactivate', $nfcReader) }}" method="POST">
                            @csrf
                            <button type="submit" class="w-full px-4 py-2 hover:bg-tr-sunken rounded-lg font-semibold transition-colors flex items-center justify-center gap-2 bg-tr-surface border border-tr-border text-tr-ink">
                                <i class="fas fa-stop-circle"></i>
                                ปิดการใช้งาน
                            </button>
                        </form>
                    @else
                        <form action="{{ route('admin.nfc-readers.activate', $nfcReader) }}" method="POST">
                            @csrf
                            <button type="submit" class="w-full px-4 py-2 hover:opacity-90 text-white rounded-lg font-semibold transition-colors flex items-center justify-center gap-2 bg-tr-success-fill">
                                <i class="fas fa-play-circle"></i>
                                เปิดการใช้งาน
                            </button>
                        </form>
                    @endif

                    <form action="{{ route('admin.nfc-readers.maintenance', $nfcReader) }}" method="POST">
                        @csrf
                        <button type="submit" class="w-full px-4 py-2 hover:opacity-90 text-white rounded-lg font-semibold transition-colors flex items-center justify-center gap-2 bg-tr-warning-fill">
                            <i class="fas fa-wrench"></i>
                            ตั้งค่าปรับปรุง
                        </button>
                    </form>

                    <form action="{{ route('admin.nfc-readers.destroy', $nfcReader) }}"
                          method="POST"
                          onsubmit="return confirm('คุณแน่ใจที่จะลบเครื่องอ่านบัตรนี้? การลบจะไม่สามารถกู้คืนได้')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="w-full px-4 py-2 hover:opacity-90 text-white rounded-lg font-semibold transition-colors flex items-center justify-center gap-2 bg-tr-danger-fill">
                            <i class="fas fa-trash"></i>
                            ลบเครื่องอ่านบัตร
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Recent Transactions --}}
        <div class="lg:col-span-2">
            <div class="rounded-xl border border-tr-border bg-tr-surface">
                <div class="p-6 border-b border-tr-border">
                    <h3 class="text-lg font-semibold text-tr-ink flex items-center gap-2">
                        <i class="fas fa-history text-tr-info"></i>
                        รายการล่าสุด (20 รายการ)
                    </h3>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-tr-line">
                        <thead class="bg-tr-sunken">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-tr-ink uppercase">เวลา</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-tr-ink uppercase">บัตร</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-tr-ink uppercase">ผู้ใช้</th>
                                <th class="px-6 py-3 text-left text-xs font-semibold text-tr-ink uppercase">ประเภท</th>
                                <th class="px-6 py-3 text-right text-xs font-semibold text-tr-ink uppercase">จำนวน</th>
                                <th class="px-6 py-3 text-center text-xs font-semibold text-tr-ink uppercase">สถานะ</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-tr-line bg-tr-surface">
                            @forelse($recentTransactions as $transaction)
                                <tr class="hover:bg-tr-sunken transition-colors">
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-muted">
                                        <div>{{ $transaction->created_at->format('d/m/Y') }}</div>
                                        <div class="text-xs">{{ $transaction->created_at->format('H:i:s') }}</div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if($transaction->nfcCard)
                                            <span class="text-sm font-mono text-tr-ink">{{ $transaction->nfcCard->card_number }}</span>
                                        @else
                                            <span class="text-sm text-tr-muted italic">-</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4">
                                        @if($transaction->user)
                                            <div class="text-sm text-tr-ink">{{ $transaction->user->name }}</div>
                                        @else
                                            <span class="text-sm text-tr-muted italic">-</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-tr-ink">
                                        {{ $transaction->type }}
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-semibold text-tr-ink">
                                        @if($transaction->amount)
                                            ฿{{ number_format($transaction->amount, 2) }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-center">
                                        @if($transaction->status === 'completed')
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold text-tr-success bg-tr-success-soft">
                                                สำเร็จ
                                            </span>
                                        @elseif($transaction->status === 'pending')
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold text-tr-warning bg-tr-warning-soft">
                                                รอดำเนินการ
                                            </span>
                                        @elseif($transaction->status === 'failed')
                                            <span class="inline-flex items-center px-2 py-1 rounded-full text-xs font-semibold text-tr-danger bg-tr-danger-soft">
                                                ล้มเหลว
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-12 text-center">
                                        <div class="flex flex-col items-center justify-center text-tr-muted">
                                            <i class="fas fa-inbox text-4xl mb-3 text-tr-muted"></i>
                                            <p class="text-sm">ยังไม่มีรายการธุรกรรม</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
