@extends('layouts.admin-royal')

@section('title', 'รายละเอียดผู้ใช้ - ' . $user->name)

@php
    $mlmMember = $user->mlmMembers()->first();
    // เรียงใหม่→เก่าก่อนตัด 10 รายการ
    $latestCommissions = $user->mlmCommissions->sortByDesc('created_at')->take(10);
@endphp

@section('content')
<div class="space-y-5">
    <x-royal.page-header :title="$user->name" icon="fa-user" :sub="$user->email" :back="route('admin.users.index')">
        @if($mlmMember)
            <a href="{{ route('admin.mlm.members.show', $mlmMember) }}" class="tr-btn"><i class="fas fa-network-wired"></i> ดูข้อมูลสมาชิกสายงาน</a>
        @endif
        <a href="{{ route('admin.id-card.view-user', $user) }}" class="tr-btn"><i class="fas fa-id-card"></i> บัตรสมาชิก</a>
        @can('update', $user)
            <a href="{{ route('admin.users.edit', $user) }}" class="tr-btn tr-btn-primary"><i class="fas fa-pen"></i> แก้ไขข้อมูล</a>
        @endcan
    </x-royal.page-header>

    @cannot('update', $user)
        @include('admin.users._staff-locked')
    @endcannot

    <x-royal.stats :items="[
        ['label' => 'การยืนยันอีเมล', 'value' => $user->email_verified_at ? 'ยืนยันแล้ว' : 'รอยืนยัน', 'icon' => 'fa-envelope-circle-check', 'tone' => $user->email_verified_at ? 'success' : 'warning'],
        ['label' => 'PV ส่วนตัว', 'value' => $mlmMember ? number_format($mlmMember->total_pv, 2) : '—', 'icon' => 'fa-star', 'note' => $mlmMember ? null : 'ไม่ได้เป็นสมาชิกสายงาน'],
        ['label' => 'PV ทีม', 'value' => $mlmMember ? number_format($mlmMember->total_team_pv, 2) : '—', 'icon' => 'fa-users', 'tone' => 'info', 'note' => $mlmMember ? null : 'ไม่ได้เป็นสมาชิกสายงาน'],
        ['label' => 'คอมมิชชั่นสายงาน', 'value' => number_format($user->mlmCommissions->count()), 'icon' => 'fa-money-bill-wave', 'unit' => 'รายการ'],
    ]" />

    <div class="grid lg:grid-cols-2 gap-4 items-start">
        <x-royal.card title="ข้อมูลผู้ใช้" icon="fa-id-card">
            <div class="flex items-center gap-4 mb-3">
                @include('admin.users._avatar', ['user' => $user, 'size' => 64])
                <div class="flex flex-wrap gap-2">
                    @if($user->is_super_admin)<x-royal.status tone="warning" icon="fa-crown" label="Super Admin" />@endif
                    <x-royal.status tone="neutral" icon="fa-user-shield" :label="$user->getRoleDisplayName()" />
                    @if($user->blocked_at)<x-royal.status value="suspended" />@endif
                </div>
            </div>
            <dl class="tr-dl">
                <div><dt>ชื่อ</dt><dd>{{ $user->name }}</dd></div>
                <div><dt>อีเมล</dt><dd>{{ $user->email }}</dd></div>
                <div><dt>สมัครเมื่อ</dt><dd>{{ optional($user->created_at)->format('d/m/Y H:i') ?? '-' }}</dd></div>
                <div><dt>อัพเดทล่าสุด</dt><dd>{{ optional($user->updated_at)->format('d/m/Y H:i') ?? '-' }}</dd></div>
                @if($user->email_verified_at)
                    <div><dt>ยืนยันอีเมลเมื่อ</dt><dd>{{ $user->email_verified_at->format('d/m/Y H:i') }}</dd></div>
                @endif
            </dl>
        </x-royal.card>

        <x-royal.card title="ข้อมูลสมาชิกสายงาน" icon="fa-network-wired">
            @if($mlmMember)
                <dl class="tr-dl">
                    <div><dt>รหัสสมาชิก</dt><dd><span class="tr-code">{{ $mlmMember->member_code }}</span></dd></div>
                    <div><dt>ระดับ Unilevel</dt><dd class="tr-num">{{ $mlmMember->unilevel_level }}</dd></div>
                    <div><dt>PV รวม</dt><dd class="tr-num">{{ number_format($mlmMember->total_pv, 2) }}</dd></div>
                    <div><dt>PV ทีม</dt><dd class="tr-num">{{ number_format($mlmMember->total_team_pv, 2) }}</dd></div>
                    <div><dt>สถานะ</dt><dd><x-royal.status :tone="$mlmMember->is_qualified ? 'success' : 'neutral'" :icon="$mlmMember->is_qualified ? 'fa-circle-check' : 'fa-circle-minus'" :label="$mlmMember->is_qualified ? 'ผ่านคุณสมบัติ' : 'ยังไม่ผ่านคุณสมบัติ'" /></dd></div>
                </dl>
                <a href="{{ route('admin.mlm.members.show', $mlmMember) }}" class="tr-link inline-block mt-3">ดูรายละเอียดสมาชิกสายงาน →</a>
            @else
                <x-royal.empty title="ผู้ใช้นี้ยังไม่ได้เป็นสมาชิกสายงาน" icon="fa-network-wired" />
            @endif
        </x-royal.card>
    </div>

    @if($latestCommissions->isNotEmpty())
        <x-royal.card title="ประวัติคอมมิชชั่น" icon="fa-clock-rotate-left" flush>
            <div class="tr-table-wrap">
                <table class="tr-table">
                    <thead><tr><th>วันที่</th><th>ประเภท</th><th class="num">ยอดขาย</th><th class="num">คอมมิชชั่น</th><th>สถานะ</th></tr></thead>
                    <tbody>
                        @foreach($latestCommissions as $commission)
                            <tr>
                                <td data-label="วันที่" class="tr-num">{{ optional($commission->created_at)->format('d/m/Y') }}</td>
                                <td data-label="ประเภท">{{ $commission->type }}</td>
                                <td data-label="ยอดขาย" class="num">{{ number_format($commission->sales_amount ?? 0, 2) }}฿</td>
                                <td data-label="คอมมิชชั่น" class="num font-semibold">{{ number_format($commission->commission_amount, 2) }}฿</td>
                                <td data-label="สถานะ"><x-royal.status :value="$commission->status" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if($user->mlmCommissions->count() > 10)
                <p class="tr-help text-center py-3">แสดง 10 รายการล่าสุด จากทั้งหมด {{ number_format($user->mlmCommissions->count()) }} รายการ</p>
            @endif
        </x-royal.card>
    @endif
</div>
@endsection
