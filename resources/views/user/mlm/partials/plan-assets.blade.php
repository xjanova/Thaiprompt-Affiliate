{{-- สไตล์และเครื่องคำนวณของหน้าจำลองรายได้/ปันผล · ตัวแปร: $rates (App\Services\IncomePlanRates::all) --}}
@push('styles')<link rel="stylesheet" href="{{ asset('theme-nova/member/income-plan.css') }}?v={{ filemtime(public_path('theme-nova/member/income-plan.css')) }}">@endpush
@push('scripts')
<script>window.NVM_PLAN = @js($rates);</script>
<script src="{{ asset('theme-nova/member/income-plan.js') }}?v={{ filemtime(public_path('theme-nova/member/income-plan.js')) }}"></script>
@endpush
