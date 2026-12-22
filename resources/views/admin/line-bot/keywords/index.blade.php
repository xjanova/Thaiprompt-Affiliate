@extends('layouts.admin-royal')

@section('title', 'จัดการ Hybrid Bot Keywords')

@section('content')
@php($catLabel = ['faq' => 'FAQ', 'support' => 'Support', 'product' => 'Product', 'custom' => 'Custom', 'fortune' => 'Fortune'])
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="Keyword ตอบอัตโนมัติ" icon="fa-tags" sub="คำที่บอทจับคู่แล้วตอบเองก่อนส่งต่อให้ AI">
        <a href="{{ route('admin.line-bot.keywords.analytics') }}" class="tr-btn"><i class="fas fa-chart-line" aria-hidden="true"></i> วิเคราะห์ / นำเข้า</a>
        <a href="{{ route('admin.line-bot.keywords.activity.index') }}" class="tr-btn"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> บันทึกกิจกรรม</a>
        <a href="{{ route('admin.line-bot.keywords.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้าง Keyword</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="Keywords ทั้งหมด" :value="number_format($stats['total_keywords'])" icon="fa-tags" />
        <x-royal.kpi label="เปิดใช้งาน" :value="number_format($stats['active_keywords'])" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ปิดใช้งาน" :value="number_format($stats['inactive_keywords'])" icon="fa-ban" tone="warning" />
        <x-royal.kpi label="หมวดหมู่" :value="number_format($stats['by_category']->count())" icon="fa-folder" tone="info" />
    </div>

    <div class="grid grid-cols-1 2xl:grid-cols-3 gap-4 md:gap-5 items-start">
        <div class="2xl:col-span-2 space-y-4">
            <form method="GET" class="tr-card p-4 flex flex-wrap gap-2">
                <input type="search" name="search" value="{{ request('search') }}" placeholder="ค้นหา Keyword..." class="tr-input flex-1 min-w-[12rem]" aria-label="ค้นหา Keyword">
                <select name="category" class="tr-select w-full sm:w-48" aria-label="หมวดหมู่">
                    <option value="">ทุกหมวดหมู่</option>
                    @foreach($catLabel as $value => $label)
                        <option value="{{ $value }}" @selected(request('category') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
                @if(request('search') || request('category'))
                    <a href="{{ route('admin.line-bot.keywords.index') }}" class="tr-btn">ล้างตัวกรอง</a>
                @endif
            </form>

            <section class="tr-card">
                @if($keywords->count())
                    <div class="tr-table-wrap">
                        <table class="tr-table">
                            <thead><tr><th>Keyword</th><th>คำจับคู่</th><th>หมวดหมู่</th><th class="num">ลำดับ</th><th>สถานะ</th><th class="act">จัดการ</th></tr></thead>
                            <tbody>
                                @foreach($keywords as $keyword)
                                    <tr>
                                        <td data-label="Keyword"><span class="min-w-0"><b class="break-all">{{ $keyword->keyword }}</b>@if($keyword->description)<span class="sub">{{ Str::limit($keyword->description, 60) }}</span>@endif</span></td>
                                        <td data-label="คำจับคู่">
                                            <div class="flex flex-wrap gap-1">
                                                @foreach(array_slice($keyword->trigger_words ?? [], 0, 3) as $trigger)<span class="tr-pill">{{ $trigger }}</span>@endforeach
                                                @if(count($keyword->trigger_words ?? []) > 3)<span class="tr-pill">+{{ count($keyword->trigger_words) - 3 }}</span>@endif
                                            </div>
                                        </td>
                                        <td data-label="หมวดหมู่">{{ $catLabel[$keyword->category] ?? $keyword->category }}</td>
                                        <td data-label="ลำดับ" class="num">{{ $keyword->priority }}</td>
                                        <td data-label="สถานะ">@if($keyword->is_active)<x-royal.status value="active" label="ใช้งาน" />@else<x-royal.status value="inactive" label="ปิด" />@endif</td>
                                        <td class="act">
                                            <a href="{{ route('admin.line-bot.keywords.edit', $keyword) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                                            <form method="POST" action="{{ route('admin.line-bot.keywords.destroy', $keyword) }}" class="inline"
                                                  data-confirm="ลบ Keyword “{{ $keyword->keyword }}” ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-royal.empty icon="fa-tags" title="ไม่พบ Keyword" text="ลองเปลี่ยนคำค้น หรือสร้าง Keyword ใหม่">
                        <a href="{{ route('admin.line-bot.keywords.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้าง Keyword</a>
                    </x-royal.empty>
                @endif
            </section>
            {{ $keywords->links('components.royal.pagination') }}
        </div>

        <x-royal.card title="ทดสอบข้อความ" icon="fa-vial" hint="ดูว่า Keyword ไหนจะตอบ">
            <form x-data="{ message: '', busy: false, result: null, error: '',
                    async run() {
                        if (this.busy) return;
                        this.busy = true; this.error = ''; this.result = null;
                        try {
                            const res = await fetch(@js(route('admin.line-bot.keywords.test')), {
                                method: 'POST',
                                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                body: JSON.stringify({ message: this.message }),
                            });
                            const data = await res.json();
                            if (data.success) this.result = data; else this.error = data.error || data.message || 'ทดสอบไม่สำเร็จ';
                        } catch (e) { this.error = 'เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ'; }
                        this.busy = false;
                    } }" @submit.prevent="run()" class="space-y-3">
                <textarea x-model="message" rows="3" required maxlength="500" class="tr-textarea" placeholder="เช่น คืนเงินได้ไหม" aria-label="ข้อความทดสอบ"></textarea>
                <button type="submit" class="tr-btn tr-btn-primary tr-btn-block" :disabled="busy"><i class="fas" :class="busy ? 'fa-spinner fa-spin' : 'fa-vial'" aria-hidden="true"></i> ทดสอบ</button>
                <div class="tr-alert is-danger" x-show="error" x-cloak role="alert"><i class="fas fa-circle-xmark" aria-hidden="true"></i><div x-text="error"></div></div>
                <div class="tr-alert is-warning" x-show="result && !result.matched" x-cloak><i class="fas fa-robot" aria-hidden="true"></i><div>ไม่พบ Keyword ข้อความนี้จะถูกส่งต่อให้ AI</div></div>
                <template x-if="result && result.matched">
                    <dl class="tr-dl">
                        <div><dt>Keyword</dt><dd x-text="result.keyword"></dd></div>
                        <div><dt>หมวดหมู่</dt><dd x-text="result.category"></dd></div>
                        <div><dt>ลำดับ</dt><dd x-text="result.priority"></dd></div>
                        <div><dt>ประเภท</dt><dd x-text="result.response_type"></dd></div>
                        <div><dt>คำจับคู่</dt><dd x-text="(result.trigger_words || []).join(', ')"></dd></div>
                        <div><dt>ข้อความตอบ</dt><dd class="whitespace-pre-line" x-text="result.response_text || '(ไม่มี)'"></dd></div>
                    </dl>
                </template>
            </form>
        </x-royal.card>
    </div>
</div>
@endsection
