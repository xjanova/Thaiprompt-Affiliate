{{-- ป้ายประเภทรายการ SMS ($n) --}}
@if($n->type === 'credit')
    <x-royal.status tone="success" icon="fa-arrow-down" label="เงินเข้า" />
@else
    <x-royal.status tone="warning" icon="fa-arrow-up" label="เงินออก" />
@endif
