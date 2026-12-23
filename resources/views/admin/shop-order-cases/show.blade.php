{{--
    แอดมิน: ตรวจเหตุผลที่ร้านปฏิเสธ/ไม่รับออเดอร์ + ตัดสิน (admin.shop-order-cases.show)
    ตัวแปร: case, rating (คะแนนร้านตอนนี้ + คะแนนหลังลดแต่ละระดับ | null = ร้านถูกลบ), recentCount (90 วัน), otherCases
--}}
@extends('layouts.admin-royal')

@section('title', 'ออเดอร์ #'.$case->order_no)

@section('own-errors', '1')

@php
    $socOrderUrl = $case->isFreshMarket() ? route('admin.fresh-market.orders.show', $case->source_id) : route('admin.ecommerce.orders.show', $case->source_id);
    $socChannels = ['web' => 'เว็บ', 'app' => 'แอป', 'line' => 'LINE', 'admin' => 'แอดมิน', 'system' => 'ระบบ'];
    $socPenalties = $rating['after'] ?? [];
@endphp

@section('content')
<x-royal.page-header :title="'ออเดอร์ #'.$case->order_no" icon="fa-store-slash" sub="ร้านปฏิเสธ/ไม่รับออเดอร์ที่ลูกค้าจ่ายเงินแล้ว">
    <a href="{{ route('admin.shop-order-cases.index') }}" class="tr-btn"><i class="fas fa-arrow-left" aria-hidden="true"></i> กลับรายการ</a>
    <a href="{{ $socOrderUrl }}" class="tr-btn"><i class="fas fa-receipt" aria-hidden="true"></i> เปิดออเดอร์</a>
</x-royal.page-header>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
    <div class="space-y-6 lg:col-span-2">
        <section class="tr-card p-4 md:p-6">
            <div class="mb-4 flex flex-wrap items-center gap-3">
                @include('admin.shop-order-cases._status', ['case' => $case])
                <span class="tr-pill">{{ $case->kindLabel() }}</span>
            </div>

            <dl class="tr-dl">
                <div><dt>ร้าน</dt><dd>{{ $case->shopName() }}<span class="block tr-hint">{{ $case->shopTypeLabel() }}@if($case->sellerUser) · เจ้าของ {{ $case->sellerUser->name }}@endif</span></dd></div>
                <div><dt>คะแนนร้านตอนนี้</dt><dd>@if($rating === null){{ $case->isFreshMarket() ? 'ร้านถูกลบไปแล้ว' : 'ไม่มีหน้าร้าน จึงลดดาวไม่ได้' }} @elseif($rating['count'] === 0)ยังไม่มีคะแนน @else{{ number_format($rating['average'], 2) }} ดาว<span class="block tr-hint">จาก {{ number_format($rating['count']) }} รายการ</span>@endif</dd></div>
                <div><dt>เรื่องแบบนี้ใน 90 วัน</dt><dd>{{ number_format($recentCount) }} ครั้ง</dd></div>
                <div><dt>ลูกค้า</dt><dd>{{ $case->buyer?->name ?? '-' }}</dd></div>
                <div><dt>ยอดที่จ่าย</dt><dd>฿{{ number_format((float) $case->amount, 2) }}</dd></div>
                <div><dt>ลูกค้ารอ</dt><dd>{{ $case->waitedLabel() }}<span class="block tr-hint">นับตั้งแต่ลูกค้าจ่ายเงิน รวมช่วงที่ร้านปิด</span>@if($case->accepted_after_minutes !== null)<span class="block tr-hint">ร้านกดรับหลังลูกค้าจ่าย {{ \App\Models\ShopOrderCase::minutesText($case->accepted_after_minutes) }}</span>@endif</dd></div>
                <div><dt>เกิดเรื่องเมื่อ</dt><dd>{{ $case->created_at?->format('d/m/Y H:i') }}<span class="block tr-hint">ทาง{{ $socChannels[$case->channel] ?? $case->channel }}</span></dd></div>
            </dl>

            <div class="mt-5">
                <p class="mb-1 text-sm text-tr-muted">เหตุผลของร้าน @if($case->reason_given_at)({{ $case->reason_given_at->format('d/m/Y H:i') }})@endif</p>
                <p class="whitespace-pre-line rounded-lg p-3 text-sm text-tr-ink bg-tr-sunken break-words">{{ $case->reasonLabel() }}</p>
            </div>

            @if($case->reasonDeadline())
                <div class="mt-4 rounded-lg p-3 text-sm text-tr-info bg-tr-info-soft">ร้านชี้แจงได้ถึง {{ $case->reasonDeadline()->format('d/m/Y H:i') }} หลังจากนั้นจึงพิจารณาได้</div>
            @endif

            @if(! empty($case->decisions))
                <div class="mt-5">
                    <p class="mb-1 text-sm text-tr-muted">ประวัติการพิจารณา</p>
                    <ul class="m-0 list-none p-0">
                        @foreach(array_reverse($case->decisions) as $socRow)
                            <li class="border-b border-tr-border py-2 text-sm last:border-0">
                                <b class="text-tr-ink">{{ \App\Models\ShopOrderCase::STATUSES[$socRow['status'] ?? ''] ?? '-' }}@if(! empty($socRow['stars'])) ({{ $socRow['stars'] }} ดาว)@endif</b>
                                <span class="block tr-hint">{{ $socRow['admin_name'] ?? '-' }} · {{ ! empty($socRow['at']) ? \Illuminate\Support\Carbon::parse($socRow['at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') : '' }}</span>
                                @if(! empty($socRow['note']))<span class="block whitespace-pre-line break-words text-tr-ink">{{ $socRow['note'] }}</span>@endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>

        <section class="tr-card p-4 md:p-6">
            <h2 class="mb-3 text-lg font-bold text-tr-ink"><i class="fas fa-clock-rotate-left mr-2 text-tr-gold-ink" aria-hidden="true"></i>เรื่องอื่นของร้านนี้</h2>
            @forelse($otherCases as $socOther)
                <a href="{{ route('admin.shop-order-cases.show', $socOther) }}" class="flex items-center justify-between border-b border-tr-border py-2 text-sm last:border-0 hover:bg-tr-sunken">
                    <span class="text-tr-ink">#{{ $socOther->order_no }} · {{ $socOther->kindLabel() }} · {{ $socOther->created_at?->format('d/m/Y') }}</span>
                    @include('admin.shop-order-cases._status', ['case' => $socOther])
                </a>
            @empty
                <p class="text-sm text-tr-muted">ไม่มี</p>
            @endforelse
        </section>
    </div>

    <div class="space-y-6">
        @if($errors->any())
            <p class="rounded-lg p-2 text-sm text-tr-danger bg-tr-danger-soft">{{ $errors->first() }}</p>
        @endif

        @if($case->canBeDecided())
            <section class="tr-card p-4 md:p-6" x-data="{ decision: @js(old('decision', '')), stars: @js((string) old('penalty_stars', '')) }">
                <h2 class="mb-3 text-lg font-bold text-tr-ink"><i class="fas fa-gavel mr-2 text-tr-gold-ink" aria-hidden="true"></i>ผลพิจารณา</h2>
                <form method="POST" action="{{ route('admin.shop-order-cases.decide', $case) }}" class="space-y-3"
                      :data-confirm="decision === 'penalize' ? 'ยืนยันลดดาวร้านนี้? คะแนนเฉลี่ยและอันดับร้านจะลดลง' : false" data-once>
                    @csrf
                    <div class="grid grid-cols-1 gap-2">
                        @foreach(['accept' => ['fa-circle-check', 'เหตุผลสมควร (ไม่มีผลต่อร้าน)'], 'warn' => ['fa-triangle-exclamation', 'ตักเตือน (ยังไม่ลดดาว)'], 'penalize' => ['fa-star-half-stroke', 'ลดดาวร้าน']] as $socValue => [$socIcon, $socLabel])
                            @continue($socValue === 'penalize' && $socPenalties === [])
                            <label class="flex min-h-[44px] cursor-pointer items-center gap-2 rounded-lg px-3 ring-1 ring-tr-border"
                                   :class="decision === @js($socValue) ? 'ring-tr-gold-line bg-tr-info-soft' : ''">
                                <input type="radio" name="decision" value="{{ $socValue }}" x-model="decision" class="text-tr-info" required>
                                <span class="text-sm text-tr-ink"><i class="fas {{ $socIcon }} mr-1" aria-hidden="true"></i>{{ $socLabel }}</span>
                            </label>
                        @endforeach
                    </div>
                    @if($rating !== null && $socPenalties === [])
                        <p class="m-0 text-sm text-tr-muted">ออเดอร์นี้ลดดาวร้านไปแล้วในอีกเรื่องหนึ่ง ลดซ้ำไม่ได้</p>
                    @endif
                    @if($socPenalties !== [])
                        <div x-show="decision === 'penalize'" x-cloak>
                            <label class="mb-1 block text-sm text-tr-muted" for="soc-stars">นับเป็นรีวิวกี่ดาว (น้อยดาว = ลดมาก)</label>
                            <select id="soc-stars" name="penalty_stars" class="tr-select" x-model="stars" :required="decision === 'penalize'" :disabled="decision !== 'penalize'">
                                <option value="">เลือกจำนวนดาว</option>
                                @foreach($socPenalties as $socStars => $socAverage)
                                    <option value="{{ $socStars }}">{{ $socStars }} ดาว (คะแนนร้านจะเป็น {{ number_format($socAverage, 2) }})</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div>
                        <label class="mb-1 block text-sm text-tr-muted" for="soc-note">หมายเหตุถึงร้าน <span x-text="decision === 'accept' ? '(ไม่บังคับ)' : '(ร้านเห็นข้อความนี้)'">(ร้านเห็นข้อความนี้)</span></label>
                        <textarea id="soc-note" name="admin_note" rows="3" maxlength="500" class="tr-textarea" :required="decision === 'warn' || decision === 'penalize'">{{ old('admin_note') }}</textarea>
                    </div>
                    <button type="submit" class="tr-btn tr-btn-primary tr-btn-block"><i class="fas fa-floppy-disk" aria-hidden="true"></i> บันทึกผล</button>
                </form>
            </section>
        @endif

        @if($case->isDecided())
            <section class="tr-card p-4 md:p-6">
                <h2 class="mb-3 text-lg font-bold text-tr-ink"><i class="fas fa-gavel mr-2 text-tr-gold-ink" aria-hidden="true"></i>พิจารณาแล้ว</h2>
                <p class="text-sm text-tr-ink">{{ $case->statusLabel() }}@if($case->penalty_stars) (นับเป็นรีวิว {{ $case->penalty_stars }} ดาว)@endif</p>
                <p class="text-sm text-tr-muted">โดย {{ $case->admin?->name ?? '-' }} เมื่อ {{ $case->resolved_at?->format('d/m/Y H:i') }}</p>
                <form method="POST" action="{{ route('admin.shop-order-cases.void', $case) }}" class="mt-4 space-y-3"
                      data-confirm="{{ $case->penalty_stars ? 'ยืนยันยกเลิกผลพิจารณาและคืนดาวให้ร้าน?' : 'ยืนยันยกเลิกผลพิจารณา?' }}" data-once>
                    @csrf
                    <div>
                        <label class="mb-1 block text-sm text-tr-muted" for="soc-void-note">หมายเหตุถึงร้าน (ไม่บังคับ)</label>
                        <textarea id="soc-void-note" name="admin_note" rows="2" maxlength="500" class="tr-textarea"></textarea>
                    </div>
                    <button type="submit" class="tr-btn tr-btn-block"><i class="fas fa-rotate-left" aria-hidden="true"></i> ยกเลิกผลพิจารณา</button>
                </form>
            </section>
        @endif
    </div>
</div>
@endsection
