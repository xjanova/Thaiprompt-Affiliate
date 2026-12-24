{{-- แบบบัตรทั้งหมด (admin.id-card.index) — ตัวแปร: $cards[{title,hint,type,customised,url,card}], $fontsUrl --}}
@extends('layouts.admin-royal')

@section('title', 'แบบบัตรสมาชิกและไรเดอร์')

@section('content')
@include('admin.id-card.partials.assets')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="แบบบัตรสมาชิกและไรเดอร์" icon="fa-id-card" sub="ผู้ใช้เห็นบัตรตามแบบที่เลือกไว้ที่นี่ และเปลี่ยนเองไม่ได้ · ชื่อและรูปบนภาพเป็นตัวอย่าง" class="!mb-0" />

    @foreach(['member' => 'บัตรสมาชิก', 'rider' => 'บัตรไรเดอร์'] as $type => $heading)
        <section aria-labelledby="idc-{{ $type }}">
            <h2 id="idc-{{ $type }}" class="text-base font-semibold text-tr-ink m-0 mb-3">{{ $heading }}</h2>
            <div class="idc-grid">
                @foreach(collect($cards)->where('type', $type) as $c)
                    <article class="tr-card idc-tile">
                        <div class="idc-tile__art"><canvas data-idc="{{ json_encode($c['card'], JSON_UNESCAPED_UNICODE) }}" role="img" aria-label="ตัวอย่าง{{ $c['title'] }}"></canvas></div>
                        <div class="idc-tile__b">
                            <div>
                                <h2>{{ $c['title'] }}</h2>
                                <span class="tr-hint">ใช้กับ{{ $c['hint'] }} · {{ $c['customised'] ? 'ปรับแต่งแล้ว' : 'แบบเริ่มต้น' }}</span>
                            </div>
                            <a href="{{ $c['url'] }}" class="tr-btn tr-btn-block" aria-label="เลือกและปรับแบบ {{ $c['title'] }}"><i class="fas fa-pen-ruler" aria-hidden="true"></i> เลือกและปรับแบบ</a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach
</div>
@endsection

@push('scripts')
<script>
    // วาดทีละใบ ไม่ให้เครื่องช้าถือภาพใหญ่หลายผืนพร้อมกัน
    (async () => {
        for (const el of document.querySelectorAll('canvas[data-idc]')) {
            const out = await TpIdCard.render(Object.assign({ side: 'front', dpi: 170 }, JSON.parse(el.dataset.idc))).catch(() => null);
            if (! out) continue;
            el.width = out.width;
            el.height = out.height;
            el.getContext('2d').drawImage(out, 0, 0);
        }
    })();
</script>
@endpush
