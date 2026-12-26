@extends('layouts.admin-royal')

@section('title', 'Debug Fortune -> SmsChecker')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="ตรวจบิลดูดวงที่ส่งให้ SmsChecker" icon="fa-bug" sub="Fortune Reading → SmsChecker (เปิดเฉพาะโหมด debug)" :back="route('admin.smschecker.index')" class="!mb-0" />

    @if(count($validationIssues) > 0)
        <x-royal.card title="พบปัญหาของข้อมูล" icon="fa-triangle-exclamation" :hint="count($validationIssues).' รายการ'">
            <div class="space-y-3">
                @foreach($validationIssues as $issue)
                    <x-royal.alert tone="warning">
                        <b>Fortune #{{ $issue['fortune_reading_id'] }}</b>
                        <ul class="m-0 pl-5 list-disc">
                            @foreach($issue['issues'] as $i)<li>{{ $i }}</li>@endforeach
                        </ul>
                    </x-royal.alert>
                @endforeach
            </div>
        </x-royal.card>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card title="จำนวนตามสถานะ" icon="fa-chart-column" flush>
            @if(empty($statusCounts))
                <x-royal.empty title="ยังไม่มีข้อมูล" />
            @else
                <div class="tr-table-wrap"><table class="tr-table">
                    <thead><tr><th>สถานะ</th><th class="num">จำนวน</th><th>แสดงในแอป</th></tr></thead>
                    <tbody>
                        @foreach($statusCounts as $status => $count)
                            <tr>
                                <td data-label="สถานะ"><span class="tr-code">{{ $status }}</span></td>
                                <td data-label="จำนวน" class="num">{{ number_format($count) }}</td>
                                <td data-label="แสดงในแอป">@if(in_array($status, ['pending_payment', 'paid', 'completed']))<x-royal.status tone="success" icon="fa-check" label="แสดง" />@else<x-royal.status tone="neutral" icon="fa-minus" label="ไม่แสดง" />@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-royal.card>

        <x-royal.card title="อุปกรณ์ที่ใช้งาน" icon="fa-mobile-screen" flush>
            @if($devices->isEmpty())
                <x-royal.empty icon="fa-mobile-screen" title="ไม่พบอุปกรณ์ที่ใช้งาน" />
            @else
                <div class="tr-table-wrap"><table class="tr-table">
                    <thead><tr><th>Device ID</th><th>ชื่อ</th><th>ใช้งานล่าสุด</th><th>FCM Token</th></tr></thead>
                    <tbody>
                        @foreach($devices as $device)
                            <tr>
                                <td data-label="Device ID"><span class="tr-code">{{ $device['device_id'] }}</span></td>
                                <td data-label="ชื่อ">{{ $device['device_name'] }}</td>
                                <td data-label="ใช้งานล่าสุด">{{ $device['last_active_at'] ?? 'ไม่เคย' }}</td>
                                <td data-label="FCM Token">@if($device['has_fcm_token'])<x-royal.status tone="success" icon="fa-check" label="มี" />@else<x-royal.status tone="danger" icon="fa-xmark" label="ไม่มี" />@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </x-royal.card>
    </div>

    <x-royal.card title="ข้อมูลที่ API จะส่งออก" icon="fa-code" :hint="count($transformed).' รายการ'">
        @if(empty($transformed))
            <x-royal.empty title="ไม่มีบิลดูดวงที่เข้าเงื่อนไข" />
        @else
            <div class="space-y-4">
                @foreach($transformed as $idx => $order)
                    <details class="rounded-xl border border-tr-border px-4 py-3">
                        <summary class="cursor-pointer">#{{ $idx + 1 }} · ID <span class="tr-code">{{ $order['id'] }}</span> · <span class="tr-code">{{ $order['approval_status'] }}</span> · <b>{{ number_format($order['order_details_json']['amount'] ?? 0, 2) }} THB</b></summary>
                        <div class="grid grid-cols-1 xl:grid-cols-2 gap-3 mt-3">
                            <div class="min-w-0"><p class="tr-label">API Response JSON</p><pre class="m-0 p-3 rounded-lg bg-tr-sunken text-xs max-h-72 overflow-auto">{{ json_encode($order, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                            <div class="min-w-0"><p class="tr-label">Debug Info</p><pre class="m-0 p-3 rounded-lg bg-tr-sunken text-xs max-h-72 overflow-auto">{{ json_encode($order['_debug'] ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                        </div>
                    </details>
                @endforeach
            </div>
        @endif
    </x-royal.card>

    <x-royal.card title="ข้อมูลดิบในฐานข้อมูล (20 ล่าสุด)" icon="fa-database" flush>
        @if($fortuneReadings->isEmpty())
            <x-royal.empty title="ยังไม่มีข้อมูล" />
        @else
            <div class="tr-table-wrap"><table class="tr-table">
                <thead><tr><th>ID</th><th>Status</th><th>bill_reference</th><th class="num">bill_amount</th><th>fortune_type</th><th>customer</th><th>paid_at</th><th>created_at</th></tr></thead>
                <tbody>
                    @foreach($fortuneReadings as $r)
                        <tr>
                            <td data-label="ID" class="tr-num">{{ $r->id }}</td>
                            <td data-label="Status"><span class="tr-code">{{ $r->conversation_status }}</span></td>
                            <td data-label="bill_reference">{{ $r->bill_reference ?? 'NULL' }}</td>
                            <td data-label="bill_amount" class="num">{{ $r->bill_amount ?? 'NULL' }}</td>
                            <td data-label="fortune_type">{{ $r->fortune_type ?? 'NULL' }}</td>
                            <td data-label="customer">{{ $r->customer_name ?? 'NULL' }}</td>
                            <td data-label="paid_at">{{ $r->paid_at ?? 'NULL' }}</td>
                            <td data-label="created_at">{{ $r->created_at }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
        @endif
    </x-royal.card>
</div>
@endsection
