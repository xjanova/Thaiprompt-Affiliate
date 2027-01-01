{{-- ส่วนบนร่วมของ ห้องของฉัน · ปฏิทิน · จัดการทุกห้อง — ส่ง $title, $lead, $tab และสิทธิ์ $canHost, $admin --}}
@push('styles')
<link rel="stylesheet" href="{{ asset('theme-nova/member/meeting.css') }}?v={{ filemtime(public_path('theme-nova/member/meeting.css')) }}">
@endpush
<header class="mtg-head">
    <div>
        <h1>{{ $title }}</h1>
        <p class="mtg-sub">{{ $lead }}</p>
    </div>
    @if ($canHost)
        <nav class="mtg-tabs" aria-label="ระบบห้องประชุม">
            @foreach (array_filter(['index' => ['people', 'ห้องของฉัน'], 'calendar' => ['calendar', 'ปฏิทิน'], 'control' => $admin ? ['gear', 'จัดการ'] : null]) as $key => [$icon, $label])
                <a href="{{ route('meeting.'.$key) }}" @if ($tab === $key) aria-current="page" @endif>@include('meeting._icon', ['name' => $icon]){{ $label }}</a>
            @endforeach
        </nav>
    @endif
</header>
@if (session('notice'))<p role="status" class="mtg-note mtg-note--ok">@include('meeting._icon', ['name' => 'check']){{ session('notice') }}</p>@endif
@if ($errors->any())<p role="alert" class="mtg-note mtg-note--bad">@include('meeting._icon', ['name' => 'alert']){{ $errors->first() }}</p>@endif

@once
@push('scripts')
<dialog class="mtg-ask" aria-labelledby="mtg-ask-title">
    <h2 id="mtg-ask-title"></h2><p></p>
    <div><button type="button" class="nvm-btn nvm-btn--line" data-no>ยกเลิก</button><button type="button" class="nvm-btn nvm-btn--bad" data-yes></button></div>
</dialog>
<script>
// ปุ่มที่มี data-ask ต้องยืนยันก่อนส่ง และทุกฟอร์มส่งได้ครั้งเดียวจนกว่าหน้าใหม่จะขึ้น
(() => {
    const box = document.querySelector('.mtg-ask');
    let button = null;
    box.addEventListener('click', (e) => {
        if (e.target === box || e.target.closest('[data-no]')) return box.close();
        if (!e.target.closest('[data-yes]')) return;
        box.close();
        button?.form.requestSubmit(button);
    });
    document.addEventListener('click', (e) => {
        const hit = e.target.closest('.mtg [data-ask]');
        if (!hit) return;
        e.preventDefault();
        button = hit;
        box.querySelector('h2').textContent = hit.dataset.ask;
        box.querySelector('p').textContent = hit.dataset.askText;
        box.querySelector('[data-yes]').textContent = hit.dataset.askOk;
        box.showModal();
        box.querySelector('[data-no]').focus();
    });
    document.addEventListener('submit', (e) => {
        if (!e.target.matches('.mtg form[method=POST]')) return;
        if ('sent' in e.target.dataset) return e.preventDefault();
        e.target.dataset.sent = '';
    });
    addEventListener('pageshow', (e) => e.persisted && document.querySelectorAll('[data-sent]').forEach((form) => delete form.dataset.sent));
})();
</script>
@endpush
@endonce
