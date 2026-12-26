{{-- ป้ายประเภทรายการกระเป๋าแพลตฟอร์ม (ใช้ป้ายจาก PlatformTransaction) --}}
<x-royal.status :tone="['income' => 'success', 'transfer_in' => 'success', 'expense' => 'danger', 'transfer_out' => 'danger', 'adjustment' => 'warning', 'refund' => 'warning'][$tx->type] ?? 'neutral'"
    :icon="$tx->type_icon" :label="$tx->type_label" />
