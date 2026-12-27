@extends('layouts.admin-royal')

@section('title', 'รายละเอียดผู้ใช้ - ' . $user->name)

@php
    $emailReal = \App\Support\AccountEmail::isDeliverable($user->email);
    $sponsor = $mlmMember?->originalSponsor?->user;
    $kyc = $user->latestKycVerification;
    $kycLabels = ['approved' => ['success', 'ยืนยันแล้ว'], 'pending' => ['warning', 'รอตรวจ'], 'rejected' => ['danger', 'ไม่ผ่าน'], 'expired' => ['neutral', 'หมดอายุ'], 'draft' => ['neutral', 'ทำค้างไว้']];
    [$kycTone, $kycText] = $kycLabels[$user->kyc_status ?: $kyc?->status] ?? ['neutral', 'ยังไม่ได้ส่ง'];
@endphp

@section('content')
<div class="space-y-5" x-data="{ sel: null }">
    <x-royal.page-header :title="$user->name" icon="fa-user" :sub="$user->member_number ? 'เลขสมาชิก ' . $user->member_number : 'ยังไม่มีเลขสมาชิก'" :back="route('admin.users.index')">
        <a href="{{ route('admin.id-card.view-user', $user) }}" class="tr-btn"><i class="fas fa-id-card"></i> บัตรสมาชิก</a>
        @can('update', $user)
            <a href="{{ route('admin.users.edit', $user) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen"></i> แก้ไขข้อมูล</a>
        @endcan
        @component('admin.users._row-menu', ['small' => false])
            @can('changePermissions', $user)
                <a href="{{ route('admin.users.permissions', $user) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-key"></i><span>สิทธิ์</span></a>
            @endcan
            <a href="{{ route('admin.users.dashboard', $user) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-chart-line"></i><span>รายได้สายงาน</span></a>
            @if(auth()->user()->hasPermission('view_all_wallets'))
                <a href="{{ route('admin.wallet.all', ['user_id' => $user->id]) }}" class="tr-btn tr-btn-sm tr-btn-ghost"><i class="fas fa-wallet"></i><span>กระเป๋าเงิน</span></a>
            @endif
            @include('admin.users._account-actions', ['u' => $user])
        @endcomponent
    </x-royal.page-header>

    @cannot('update', $user)
        @include('admin.users._staff-locked')
    @endcannot

    @if($user->blocked_at)
        <x-royal.alert tone="danger" icon="fa-ban" title="บัญชีนี้ถูกระงับ">
            ตั้งแต่ {{ $user->blocked_at->format('d/m/Y H:i') }}@if($blockedBy) โดย {{ $blockedBy->name }}@endif
            · เหตุผล: {{ $user->blocked_reason ?: 'ไม่ได้ระบุ' }}
        </x-royal.alert>
    @endif

    @include('admin.users._issues')

    <div class="grid lg:grid-cols-2 gap-4 items-start">
        <x-royal.card title="บัญชีและการติดต่อ" icon="fa-id-card">
            <div class="flex items-center gap-4 mb-3">
                @include('admin.users._avatar', ['user' => $user, 'size' => 64])
                <div class="flex flex-wrap gap-2">
                    @if($user->is_super_admin)<x-royal.status tone="danger" icon="fa-crown" label="Super Admin" />@endif
                    <x-royal.status tone="neutral" icon="fa-user-shield" :label="$user->getRoleDisplayName()" />
                    <x-royal.status :value="$user->blocked_at ? 'suspended' : 'active'" :label="$user->blocked_at ? 'ระงับ' : 'ปกติ'" />
                    @if($user->bot_provisioned)<x-royal.status tone="neutral" icon="fa-robot" label="บอทสร้างให้" />@endif
                </div>
            </div>
            <dl class="tr-dl">
                <div><dt>อีเมล</dt><dd class="break-all">
                    @if($emailReal)
                        {{ $user->email }} <x-royal.status :tone="$user->email_verified_at ? 'success' : 'warning'" :icon="$user->email_verified_at ? 'fa-circle-check' : 'fa-clock'" :label="$user->email_verified_at ? 'ยืนยันแล้ว' : 'รอยืนยัน'" />
                    @else
                        ยังไม่มีอีเมลจริง
                    @endif
                </dd></div>
                <div><dt>เบอร์โทร</dt><dd class="tr-num">{{ $user->phone ?: '-' }}</dd></div>
                <div><dt>LINE</dt><dd>{{ $user->line_user_id ? ($user->line_display_name ?: 'เชื่อมแล้ว') : 'ยังไม่เชื่อม' }}</dd></div>
                <div><dt>ยืนยันตัวตน</dt><dd>
                    <x-royal.status :tone="$kycTone" icon="fa-id-card" :label="$kycText" />
                    @if($kyc)<a href="{{ route('admin.kyc.show', $kyc) }}" class="tr-link ml-1">เปิดคำขอ</a>@endif
                </dd></div>
                <div><dt>สมัครเมื่อ</dt><dd class="tr-num">{{ optional($user->created_at)->format('d/m/Y H:i') ?? '-' }}</dd></div>
            </dl>
        </x-royal.card>

        <x-royal.card title="เป็นสมาชิกประเภทใด" icon="fa-users-viewfinder" hint="กดเพื่อจัดการ">
            @forelse($badges as $b)
                <{{ $b['url'] ? 'a' : 'div' }} @if($b['url']) href="{{ $b['url'] }}" @endif class="flex items-center gap-3 py-3 border-t border-tr-line first:border-0 first:pt-0">
                    <i class="fas {{ $b['icon'] }} text-tr-gold-ink w-6 text-center" aria-hidden="true"></i>
                    <span class="flex-1 min-w-0">
                        <span class="block font-semibold">{{ $b['label'] }}</span>
                        @if($b['name'])<span class="block tr-hint break-words">{{ $b['name'] }}</span>@endif
                    </span>
                    @if($b['note'])<x-royal.status :tone="$b['note'] === 'รออนุมัติ' ? 'warning' : 'danger'" icon="fa-circle-info" :label="$b['note']" />@endif
                    @if($b['url'])<i class="fas fa-chevron-right text-tr-muted" aria-hidden="true"></i>@endif
                </{{ $b['url'] ? 'a' : 'div' }}>
            @empty
                <x-royal.empty title="ยังไม่อยู่ในสายงาน และไม่มีร้านหรืองานไรเดอร์" icon="fa-user" />
            @endforelse
        </x-royal.card>

        @if($user->isStaffAccount())
            <x-royal.card title="สิทธิ์ในหลังบ้าน" icon="fa-key">
                @if($user->is_super_admin)
                    <p>Super Admin ทำได้ทุกอย่าง ไม่ต้องกำหนดสิทธิ์</p>
                @else
                    <ul class="space-y-2">
                        @foreach(\App\Support\AdminPermissionCatalog::ENFORCED as $name => [$label, $what])
                            @php($has = in_array($name, $effectivePermissions, true))
                            <li class="flex gap-2 {{ $has ? '' : 'text-tr-muted' }}">
                                <i class="fas {{ $has ? 'fa-circle-check text-tr-success' : 'fa-circle-minus' }} mt-1" aria-hidden="true"></i>
                                <span>{{ $label }} <span class="tr-hint">{{ $has ? 'ทำได้' : 'ทำไม่ได้' }}</span></span>
                            </li>
                        @endforeach
                    </ul>
                    @can('changePermissions', $user)
                        <a href="{{ route('admin.users.permissions', $user) }}" class="tr-link inline-block mt-3">แก้สิทธิ์ →</a>
                    @endcan
                @endif
            </x-royal.card>
        @endif

        @if($mlmMember)
            <x-royal.card title="สายงาน" icon="fa-sitemap">
                <dl class="tr-dl">
                    <div><dt>รหัสสายงาน</dt><dd><span class="tr-code">{{ $mlmMember->member_code }}</span></dd></div>
                    <div><dt>ระดับ</dt><dd>{{ $mlmMember->isBusiness() ? 'นักธุรกิจ' : 'ผู้บริโภค' }}</dd></div>
                    <div><dt>ผู้แนะนำ</dt><dd>@if($sponsor)<a href="{{ route('admin.users.show', $sponsor) }}" class="tr-link">{{ $sponsor->name }}</a>@else-@endif</dd></div>
                    <div><dt>ยศ</dt><dd>{{ $user->currentRank?->name ?? '-' }}</dd></div>
                    <div><dt>PV ส่วนตัว</dt><dd class="tr-num">{{ number_format($mlmMember->total_pv, 2) }}</dd></div>
                    <div><dt>PV ทีม</dt><dd class="tr-num">{{ number_format($mlmMember->total_team_pv, 2) }}</dd></div>
                </dl>
                <a href="{{ route('admin.mlm.members.show', $mlmMember) }}" class="tr-link inline-block mt-3">เปลี่ยนระดับหรือดูสายงาน →</a>
            </x-royal.card>
        @endif
    </div>

    @if($latestCommissions->isNotEmpty())
        <x-royal.card title="คอมมิชชันสายงานล่าสุด" icon="fa-clock-rotate-left" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>วันที่</th><th>ประเภท</th><th class="num">ยอดขาย</th><th class="num">คอมมิชชัน</th><th>สถานะ</th></tr></thead>
                    <tbody>
                        @foreach($latestCommissions as $commission)
                            <tr>
                                <td data-label="วันที่" class="tr-num">{{ optional($commission->created_at)->format('d/m/Y') }}</td>
                                <td data-label="ประเภท">{{ $commission->type }}</td>
                                <td data-label="ยอดขาย" class="num">{{ number_format($commission->sales_amount ?? 0, 2) }}฿</td>
                                <td data-label="คอมมิชชัน" class="num font-semibold">{{ number_format($commission->commission_amount, 2) }}฿</td>
                                <td data-label="สถานะ"><x-royal.status :value="$commission->status" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($commissionCount > 10)
                <p class="tr-help text-center py-3">แสดง 10 รายการล่าสุด จากทั้งหมด {{ number_format($commissionCount) }} รายการ</p>
            @endif
        </x-royal.card>
    @endif

    @include('admin.users._suspend-modal')
</div>
@endsection
