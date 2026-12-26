{{-- ฟอนต์ สไตล์ และตัววาดบัตร ของทุกหน้าใน admin/id-card — ตัวแปร: $fontsUrl --}}
@php($idcV = fn ($f) => asset('theme-nova/member/'.$f).'?v='.filemtime(public_path('theme-nova/member/'.$f)))
@push('styles')
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="{{ $fontsUrl }}">
    <link rel="stylesheet" href="{{ $idcV('id-card-admin.css') }}">
@endpush
@push('scripts')
    <script src="{{ $idcV('business-card.js') }}"></script>
    <script src="{{ $idcV('business-card-print.js') }}"></script>
    <script src="{{ $idcV('id-card.js') }}"></script>
    <script src="{{ $idcV('card-export.js') }}"></script>
@endpush
