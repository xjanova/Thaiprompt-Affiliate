{{-- ป้ายระดับความสำคัญ · ต้องส่ง $priority และ $label --}}
<span class="tr-pill {{ ['urgent' => 'is-danger', 'high' => 'is-warning', 'normal' => 'is-info'][$priority] ?? '' }}">{{ $label }}</span>
