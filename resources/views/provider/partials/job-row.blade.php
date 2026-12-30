{{-- แถวงาน 1 รายการ (วางใน <div class="nvm-txs nvm-tks">) — ตัวแปร: $booking --}}
@php
    $rowUi = \App\Support\RiderWebUi::class;
    $rowStatus = \App\Support\ProviderPanel::jobStatus($booking);
    $rowIcon = \App\Support\ProviderPanel::categoryIcon(\App\Support\ProviderPanel::categoryOf($booking));
    $rowDone = $booking->status === 'completed';
    $rowPaid = \App\Services\ServiceTrades\ProviderIncome::ofJob($booking);
    $rowMoney = $rowPaid['direct'] + $rowPaid['wallet'];
@endphp
<a class="nvm-tx" href="{{ route('provider.bookings.show', $booking) }}">
    <span class="nvm-tx__ic nvm-pv-ic {{ $rowDone ? 'is-in' : '' }}">@if($rowIcon)<img src="{{ $rowIcon }}" alt="" width="28" height="28">@else<svg class="nvm-ico"><use href="#nvm-i-{{ $rowStatus['icon'] }}"/></svg>@endif</span>
    <div class="nvm-tx__t">
        <b>{{ $booking->display_name }} · <span class="nvm-num">#{{ $booking->booking_number }}</span></b>
        <small class="nvm-num">{{ $rowDone ? 'จบงาน '.$rowUi::date($booking->completed_at) : $booking->scheduled_at_formatted }}</small>
    </div>
    <div class="nvm-tx__r">
        @if($rowDone && $rowMoney > 0)
            <span class="nvm-tx__amt nvm-num is-in">฿{{ $rowUi::money($rowMoney) }}</span>
            <time>{{ $rowPaid['direct'] > 0 ? 'เก็บจากลูกค้าเอง' : 'เข้ากระเป๋า' }}</time>
        @elseif($rowDone && $rowPaid['held'] > 0)
            <span class="nvm-tx__amt nvm-num">฿{{ $rowUi::money($rowPaid['held']) }}</span>
            <time>พักไว้ รอลูกค้ายืนยัน</time>
        @elseif($rowDone)
            <span class="nvm-chip">ไม่ได้ใส่ราคา</span>
        @else
            <span class="nvm-chip {{ $rowStatus['tone'] ? 'nvm-chip--'.$rowStatus['tone'] : '' }}">{{ $rowStatus['text'] }}</span>
        @endif
    </div>
</a>
