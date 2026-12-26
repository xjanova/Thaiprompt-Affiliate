{{-- ตัวเลือกช่วงเวลา (ค่าเดียวกับ PageView::scopePeriod) ส่งเป็น GET ?period= --}}
<form method="GET" action="{{ url()->current() }}">
    <select name="period" class="tr-select" style="width:auto;" aria-label="ช่วงเวลา" onchange="this.form.submit()">
        @foreach(['today' => 'วันนี้', 'yesterday' => 'เมื่อวาน', '7days' => '7 วันล่าสุด', '30days' => '30 วันล่าสุด', '90days' => '90 วันล่าสุด'] as $val => $label)
            <option value="{{ $val }}" @selected($period === $val)>{{ $label }}</option>
        @endforeach
    </select>
</form>
