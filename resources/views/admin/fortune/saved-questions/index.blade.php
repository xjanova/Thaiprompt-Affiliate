@extends('layouts.admin-royal')

@section('title', 'คำถามที่รอแอดมินตอบ')

@section('content')
{{-- คำถามที่ AI "จันทรา" ตอบไม่ได้ — โต๊ะตอบคำถาม: รายการซ้าย ตอบ/ส่งซ้ำ/ลบ ในแผงขวา --}}
@php
    $tpStatus = (string) request('status');
    $tpQ = fn (?string $s) => request()->fullUrlWithQuery(['status' => $s, 'page' => null, 'open' => null]);
    $tpPlatforms = ['line' => ['LINE', 'fab fa-line'], 'facebook' => ['Facebook', 'fab fa-facebook-f'], 'telegram' => ['Telegram', 'fab fa-telegram']];
    // ป้ายเหตุผลจากโมเดลอาจมีอีโมจินำหน้า
    $tpClean = fn ($t) => trim((string) preg_replace('/[\p{So}\p{Sk}\x{FE0F}\x{200D}]+/u', '', (string) $t));
@endphp
<x-royal.page-header title="คำถามรอตอบ" icon="fa-circle-question" sub="คำถามที่ AI “จันทรา” ตอบไม่ได้ — คำตอบของแอดมินจะถูกส่งกลับหาผู้ใช้อัตโนมัติ" />

<div class="space-y-4 md:space-y-5">
    <x-royal.stats :items="[
        ['label' => 'รอตอบ', 'value' => number_format($stats['pending']), 'icon' => 'fa-clock', 'tone' => $stats['pending'] ? 'warning' : null, 'href' => $tpQ('pending')],
        ['label' => 'ตอบแล้ว', 'value' => number_format($stats['replied']), 'icon' => 'fa-circle-check', 'tone' => 'success', 'href' => $tpQ('replied')],
        ['label' => 'LINE', 'value' => number_format($stats['line']), 'icon' => 'fa-comment-dots'],
        ['label' => 'Facebook', 'value' => number_format($stats['facebook']), 'icon' => 'fa-comment'],
        ['label' => 'Telegram', 'value' => number_format($stats['telegram'] ?? 0), 'icon' => 'fa-paper-plane'],
    ]" />

    <x-royal.desk :ids="$questions->pluck('id')" title="ตอบคำถาม" icon="fa-circle-question">
        <section class="tr-card">
            <x-royal.tabs label="สถานะคำถาม" :items="[
                ['label' => 'ทั้งหมด', 'href' => $tpQ(null), 'active' => $tpStatus === '', 'count' => $stats['total'], 'icon' => 'fa-list'],
                ['label' => 'รอตอบ', 'href' => $tpQ('pending'), 'active' => $tpStatus === 'pending', 'count' => $stats['pending'], 'icon' => 'fa-clock', 'hot' => true],
                ['label' => 'ตอบแล้ว', 'href' => $tpQ('replied'), 'active' => $tpStatus === 'replied', 'count' => $stats['replied'], 'icon' => 'fa-circle-check'],
            ]" />
            <x-royal.toolbar :action="route('admin.fortune.saved-questions.index')" search="search" placeholder="ค้นหาคำถาม, ชื่อผู้ใช้, User ID" :keep="['status']">
                <select name="platform" class="tr-select" aria-label="Platform">
                    <option value="">ทุก Platform</option>
                    @foreach($tpPlatforms as $v => $p)
                        <option value="{{ $v }}" @selected(request('platform') === $v)>{{ $p[0] }}</option>
                    @endforeach
                </select>
            </x-royal.toolbar>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>คำถาม</th><th>ผู้ถาม</th><th>สถานะ</th><th>เวลา</th></tr></thead>
                    <tbody>
                        @forelse($questions as $q)
                            @php $tpPf = $tpPlatforms[$q->platform] ?? $tpPlatforms['line']; @endphp
                            <tr data-row="{{ $q->id }}">
                                <td data-label="คำถาม"><button type="button" class="tr-rowlink text-left" data-open="{{ $q->id }}">{{ Str::limit($q->question, 70) }}</button></td>
                                <td data-label="ผู้ถาม"><span>{{ $q->user_name ?: Str::limit($q->platform_user_id, 16) }}<span class="sub"><i class="{{ $tpPf[1] }}" aria-hidden="true"></i> {{ $tpPf[0] }}</span></span></td>
                                <td data-label="สถานะ">
                                    @if(! $q->is_replied)<x-royal.status value="pending" label="รอตอบ" />
                                    @elseif($q->admin_reply && ! $q->is_sent_to_user)<x-royal.status tone="danger" icon="fa-triangle-exclamation" label="ยังไม่ได้ส่ง" />
                                    @else<x-royal.status value="completed" label="ตอบแล้ว" />@endif
                                </td>
                                <td data-label="เวลา" class="whitespace-nowrap"><span>{{ $q->created_at->format('d/m/Y') }}<span class="sub">{{ $q->created_at->format('H:i') }} น.</span></span></td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="full"><x-royal.empty icon="fa-circle-check" title="ยังไม่มีคำถามที่รอตอบ" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <div class="mt-4">{{ $questions->links('components.royal.pagination') }}</div>

        <x-slot:panel>
            @foreach($questions as $q)
                @php
                    $tpPf = $tpPlatforms[$q->platform] ?? $tpPlatforms['line'];
                    $tpChannel = $q->platform === 'facebook' ? 'Facebook Messenger' : ($q->platform === 'telegram' ? 'Telegram' : 'LINE');
                @endphp
                <div data-detail="{{ $q->id }}" hidden>
                    <div class="tr-desk-b space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div><b>{{ $q->user_name ?: $q->platform_user_id }}</b><span class="block tr-hint"><i class="{{ $tpPf[1] }}" aria-hidden="true"></i> {{ $tpPf[0] }} · {{ $q->created_at->diffForHumans() }}</span></div>
                            <span class="tr-pill !whitespace-normal"><i class="fas fa-circle-info" aria-hidden="true"></i>{{ $tpClean($q->reason_label) }}</span>
                        </div>
                        <div>
                            <span class="tr-hint">คำถาม</span>
                            <p class="break-words" style="white-space:pre-wrap;">{{ $q->question }}</p>
                        </div>
                        @if($q->ai_response)
                            <div class="rounded-lg border border-tr-border p-3">
                                <span class="tr-hint"><i class="fas fa-robot" aria-hidden="true"></i> AI ตอบ</span>
                                <p class="break-words" style="white-space:pre-wrap;">{{ $q->ai_response }}</p>
                            </div>
                        @endif
                        {{-- แถวที่ AI ตอบตามหลังไม่มี admin_reply — คำตอบอยู่ในกล่อง AI ตอบ ด้านบน --}}
                        @if($q->is_replied && $q->admin_reply)
                            <div class="rounded-lg border border-tr-gold-line p-3">
                                <span class="tr-hint"><i class="fas fa-user-shield" aria-hidden="true"></i> แอดมินตอบ@if($q->replied_at) · {{ $q->replied_at->diffForHumans() }}@endif</span>
                                <p class="break-words" style="white-space:pre-wrap;">{{ $q->admin_reply }}</p>
                                @if($q->is_sent_to_user)<x-royal.status tone="success" icon="fa-paper-plane" label="ส่งถึงผู้ใช้แล้ว" />
                                @else<x-royal.status tone="warning" icon="fa-triangle-exclamation" label="ยังไม่ได้ส่ง" />@endif
                            </div>
                        @endif
                        @if(! $q->is_replied)
                            <form id="reply-{{ $q->id }}" method="POST" action="{{ route('admin.fortune.saved-questions.reply', $q) }}" data-once>
                                @csrf
                                <input type="hidden" name="question_id" value="{{ $q->id }}">
                                <label class="tr-label" for="reply-text-{{ $q->id }}">คำตอบ <span class="req">*</span></label>
                                <textarea id="reply-text-{{ $q->id }}" name="admin_reply" rows="4" required maxlength="2000" class="tr-textarea" placeholder="พิมพ์คำตอบ...">{{ (string) old('question_id') === (string) $q->id ? old('admin_reply') : '' }}</textarea>
                                <p class="tr-help">คำตอบจะถูกส่งกลับหาผู้ใช้ผ่าน {{ $tpChannel }} อัตโนมัติ</p>
                            </form>
                        @endif
                    </div>
                    <div class="tr-desk-f">
                        <form method="POST" action="{{ route('admin.fortune.saved-questions.destroy', $q) }}" data-once data-confirm="ลบคำถามนี้?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                            @csrf @method('DELETE')
                            <button type="submit" class="tr-btn tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                        </form>
                        @if(! $q->is_replied)
                            <button type="submit" form="reply-{{ $q->id }}" class="tr-btn tr-btn-primary"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งคำตอบ</button>
                        @elseif(! $q->is_sent_to_user)
                            <form method="POST" action="{{ route('admin.fortune.saved-questions.resend', $q) }}" data-once>
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-success"><i class="fas fa-paper-plane" aria-hidden="true"></i> ส่งซ้ำ ({{ $q->platform === 'facebook' ? 'FB' : ($q->platform === 'telegram' ? 'Telegram' : 'LINE') }})</button>
                            </form>
                        @endif
                    </div>
                </div>
            @endforeach
        </x-slot:panel>
    </x-royal.desk>
</div>
@endsection
