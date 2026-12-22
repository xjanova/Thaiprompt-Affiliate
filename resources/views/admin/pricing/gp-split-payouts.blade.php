{{--
    หน้าแอดมิน "ประวัติส่วนแบ่ง GP" (ธีม V4) — admin.pricing.gp-split.payouts

    ตัวแปรจาก Admin\GpSplitSettingsController::payouts():
      $filters       {order, user, role, status, from, to} (สตริง · ว่าง = ไม่กรอง)
      $payouts       GpSplitPayout (paginate 50 · withQueryString) โหลด order:id,order_number + user (รวมที่ถูกลบ)
      $sum           ยอดรวมตามตัวกรอง (ไม่รวมแถวที่ดึงคืนแล้ว)
      $roleLabels    [role => ชื่อไทย]
      $statusLabels  [status => ชื่อไทย]
--}}
@extends('layouts.admin-v4')

@section('title', $pageTitle ?? 'ประวัติส่วนแบ่ง GP')

@php
    $orderRoute = \Illuminate\Support\Facades\Route::has('admin.ecommerce.orders.show');
    $memberRoute = \Illuminate\Support\Facades\Route::has('admin.mlm.members.show');
    $hasFilter = collect($filters)->filter(fn ($v) => $v !== '')->isNotEmpty();
@endphp

@section('content')
<div style="display:flex; flex-direction:column; gap:18px;">

    <div>
        <div style="font-size:11px; color:var(--ink2); font-weight:600; letter-spacing:.4px;">
            หลังบ้าน · การเงินแพลตฟอร์ม · <a href="{{ route('admin.pricing.gp-split') }}" style="color:inherit;">แบ่งค่า GP</a> · ประวัติส่วนแบ่ง
        </div>
        <h1 style="font-size:clamp(22px,4vw,28px); font-weight:800; margin:4px 0 0;">ประวัติส่วนแบ่ง GP</h1>
        <div style="font-size:12.5px; color:var(--ink2); margin-top:4px; max-width:720px;">
            ทุกก้อนที่ระบบแบ่งจาก GP ของออเดอร์ที่ส่งสำเร็จ — แพลตฟอร์ม / CEO / คีย์แมน (ฝ่ายบริหาร) / ค่าบริหารสายงาน / กระเป๋ากลาง
        </div>
    </div>

    {{-- ตัวกรอง (GET) --}}
    <form method="GET" action="{{ route('admin.pricing.gp-split.payouts') }}" class="tp-card" style="padding:20px;">
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(170px, 1fr)); gap:12px;">
            <div>
                <label for="gp-f-order" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ออเดอร์ (ไอดี/เลขออเดอร์)</label>
                <input id="gp-f-order" type="text" name="order" maxlength="64" value="{{ $filters['order'] }}" class="tp-input" style="width:100%; min-height:44px;">
            </div>
            <div>
                <label for="gp-f-user" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ผู้รับ (ไอดี/ชื่อ/อีเมล/เบอร์)</label>
                <input id="gp-f-user" type="search" name="user" maxlength="100" value="{{ $filters['user'] }}" class="tp-input" style="width:100%; min-height:44px;">
            </div>
            <div>
                <label for="gp-f-role" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ส่วน</label>
                <select id="gp-f-role" name="role" class="tp-input" style="width:100%; min-height:44px;">
                    <option value="">ทั้งหมด</option>
                    @foreach($roleLabels as $value => $label)
                        <option value="{{ $value }}" @selected($filters['role'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="gp-f-status" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">สถานะ</label>
                <select id="gp-f-status" name="status" class="tp-input" style="width:100%; min-height:44px;">
                    <option value="">ทั้งหมด</option>
                    @foreach($statusLabels as $value => $label)
                        <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="gp-f-from" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ตั้งแต่วันที่</label>
                <input id="gp-f-from" type="date" name="from" value="{{ $filters['from'] }}" class="tp-input" style="width:100%; min-height:44px;">
            </div>
            <div>
                <label for="gp-f-to" style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">ถึงวันที่</label>
                <input id="gp-f-to" type="date" name="to" value="{{ $filters['to'] }}" class="tp-input" style="width:100%; min-height:44px;">
            </div>
        </div>
        <div style="display:flex; flex-wrap:wrap; gap:10px; margin-top:14px;">
            <button type="submit" class="tp-btn tp-btn-primary" style="min-height:44px;"><i class="fas fa-filter"></i> กรอง</button>
            @if($hasFilter)
                <a href="{{ route('admin.pricing.gp-split.payouts') }}" class="tp-btn tp-btn-sm" style="min-height:44px;"><i class="fas fa-xmark"></i> ล้างตัวกรอง</a>
            @endif
            <a href="{{ route('admin.pricing.gp-split.payouts', array_merge(array_filter($filters, fn ($v) => $v !== ''), ['export' => 'csv'])) }}" class="tp-btn tp-btn-sm" style="min-height:44px;">
                <i class="fas fa-file-csv"></i> ส่งออก CSV (ตามตัวกรอง)
            </a>
        </div>
    </form>

    <div class="tp-card" style="padding:20px;">
        <div style="display:flex; flex-wrap:wrap; justify-content:space-between; gap:10px; margin-bottom:14px;">
            <div class="tp-section-h"><i class="fas fa-list" style="color:var(--accent2);"></i> {{ number_format($payouts->total()) }} รายการ</div>
            <div style="font-size:13px; font-weight:700;">ยอดรวม (ไม่รวมที่ดึงคืน) ฿{{ number_format($sum, 2) }}</div>
        </div>
        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse; font-size:13px; min-width:820px;">
                <thead>
                    <tr style="text-align:left; color:var(--ink2);">
                        <th style="padding:8px;">วันที่</th>
                        <th style="padding:8px;">ออเดอร์</th>
                        <th style="padding:8px;">ส่วน</th>
                        <th style="padding:8px;">ผู้รับ</th>
                        <th style="padding:8px; text-align:right;">GP ออเดอร์</th>
                        <th style="padding:8px; text-align:right;">จำนวนเงิน</th>
                        <th style="padding:8px;">สถานะ</th>
                        <th style="padding:8px;">หมายเหตุ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($payouts as $row)
                        <tr style="border-top:1px dashed color-mix(in srgb, var(--ink2) 22%, transparent);">
                            <td style="padding:8px; white-space:nowrap;">{{ $row->created_at?->format('d/m/Y H:i') }}</td>
                            <td style="padding:8px;">
                                @if($row->order_id && $row->order && $orderRoute)
                                    <a href="{{ route('admin.ecommerce.orders.show', $row->order_id) }}" style="color:var(--accent2); font-weight:700;">#{{ $row->order->order_number ?? $row->order_id }}</a>
                                @elseif($row->order_id)
                                    #{{ $row->order->order_number ?? $row->order_id }}
                                @else
                                    <span style="color:var(--ink2);">ออเดอร์ถูกลบ</span>
                                @endif
                            </td>
                            <td style="padding:8px;">{{ $row->roleLabel() }}</td>
                            <td style="padding:8px;">
                                @if($row->user_id)
                                    @if($row->mlm_member_id && $memberRoute)
                                        <a href="{{ route('admin.mlm.members.show', $row->mlm_member_id) }}" style="color:var(--accent2); font-weight:700;">#{{ $row->user_id }} {{ $row->user?->name }}</a>
                                    @else
                                        #{{ $row->user_id }} {{ $row->user?->name }}
                                    @endif
                                    @if($row->user?->trashed()) <span style="color:var(--tp-bad, #d9534f);">(ถูกลบ)</span> @endif
                                @else
                                    —
                                @endif
                            </td>
                            <td style="padding:8px; text-align:right;">฿{{ number_format((float) $row->gp_amount, 2) }}</td>
                            <td style="padding:8px; text-align:right; font-weight:700;">฿{{ number_format((float) $row->amount, 2) }}</td>
                            <td style="padding:8px;">{{ $statusLabels[$row->status] ?? $row->status }}</td>
                            <td style="padding:8px; font-size:12px; color:var(--ink2); overflow-wrap:anywhere; max-width:280px;">{{ $row->note }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" style="padding:24px; text-align:center; color:var(--ink2);">{{ $hasFilter ? 'ไม่พบรายการตามตัวกรอง' : 'ยังไม่มีออเดอร์ที่แบ่ง GP' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div style="margin-top:12px;">{{ $payouts->links('components.royal.pagination') }}</div>
    </div>
</div>
@endsection
