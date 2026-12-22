{{-- ตารางหนี้: $rows = รายการ WalletDebt · $showUser = แสดงคอลัมน์ผู้ใช้ --}}
@php($trTone = ['active' => ['danger', 'fa-triangle-exclamation'], 'paid' => ['success', 'fa-circle-check'], 'waived' => ['warning', 'fa-hand-holding-dollar'], 'cancelled' => ['neutral', 'fa-ban']])
<div class="tr-table-wrap">
    <table class="tr-table">
        <thead><tr><th>ID</th>@if($showUser)<th>ผู้ใช้</th>@endif<th class="num">ยอดหนี้เดิม</th><th class="num">หักแล้ว</th><th class="num">คงเหลือ</th><th>สถานะ</th><th>แหล่งที่มา</th><th>วันที่</th><th class="act">จัดการ</th></tr></thead>
        <tbody>
            @foreach($rows as $debt)
                <tr>
                    <td data-label="ID" class="tr-num">#{{ $debt->id }}</td>
                    @if($showUser)
                        <td data-label="ผู้ใช้">
                            <a href="{{ route('admin.platform-revenue.debts.user', $debt->user_id) }}" class="tr-link">{{ $debt->user->name ?? 'User #'.$debt->user_id }}</a>
                            <span class="sub">{{ $debt->user->email ?? '' }}</span>
                        </td>
                    @endif
                    <td data-label="ยอดหนี้เดิม" class="num">฿{{ number_format($debt->original_amount, 2) }}</td>
                    <td data-label="หักแล้ว" class="num">฿{{ number_format($debt->deducted_amount, 2) }}</td>
                    <td data-label="คงเหลือ" class="num"><b class="{{ $debt->remaining_amount > 0 && $debt->status === 'active' ? 'text-tr-danger' : '' }}">฿{{ number_format($debt->remaining_amount, 2) }}</b></td>
                    <td data-label="สถานะ"><x-royal.status :tone="$trTone[$debt->status][0] ?? 'neutral'" :icon="$trTone[$debt->status][1] ?? 'fa-circle'" :label="$debt->status_label" /></td>
                    <td data-label="แหล่งที่มา">{{ $debt->source_type }}</td>
                    <td data-label="วันที่" class="whitespace-nowrap"><span>{{ $debt->created_at->format('d/m/Y') }}<span class="sub">{{ $debt->created_at->format('H:i') }} น.</span></span></td>
                    <td data-label="จัดการ" class="act">
                        <a href="{{ route('admin.platform-revenue.debts.show', $debt) }}" class="tr-btn tr-btn-sm"><i class="fas fa-eye" aria-hidden="true"></i>ดู</a>
                        @if($debt->status === 'active')
                            <button type="button" class="tr-btn tr-btn-sm" x-data x-on:click="$dispatch('waive-debt', '{{ route('admin.platform-revenue.debts.waive', $debt) }}')"><i class="fas fa-hand-holding-dollar" aria-hidden="true"></i>ยกเว้น</button>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
