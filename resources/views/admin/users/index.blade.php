@extends('layouts.admin-royal')

@php
    use App\Support\MemberDirectory;

    $titles = ['staff' => 'ทีมงานหลังบ้าน', 'review' => 'บัญชีที่ต้องตรวจ'];
    $title = $titles[$view] ?? 'รายชื่อผู้ใช้';
    $subs = [
        'staff' => 'คนที่เข้าหลังบ้านได้ และสิทธิ์เรื่องเงินกับคีย์ระบบของแต่ละคน',
        'review' => 'บทบาทไม่ตรงกับร้านหรือสิทธิ์ที่ใช้จริง แต่ละแถวบอกวิธีแก้ไว้แล้ว',
    ];
    $roleTones = ['super_admin' => 'danger', 'admin' => 'info', 'seller' => 'warning'];

    // ลิงก์ที่เปลี่ยนบางตัวกรองแต่คงตัวอื่นไว้ (แท็บใช้ index เสมอ ไม่ผูกกับทางลัดในเมนู)
    $link = fn (array $change) => route('admin.users.index', array_filter(
        array_merge(['view' => $view === 'all' ? null : $view], request()->only(['search', 'type', 'role', 'sort', 'per_page']), $change),
        fn ($v) => is_scalar($v) && $v !== ''
    ));
    $filtered = $type !== '' || $role !== '' || $search !== '';
@endphp

@section('title', $title)

@section('content')
{{-- sel = ฟอร์มระงับบัญชีที่เลือกอยู่ (หน้าต่างเดียวใช้ร่วมทุกแถว) --}}
<div class="space-y-5" x-data="{ sel: null }">

    <x-royal.page-header :title="$title" icon="fa-users" :sub="$subs[$view] ?? 'ค้นหาได้ด้วยชื่อ อีเมล เบอร์ เลขสมาชิก รหัสสายงาน หรือชื่อร้าน'">
        <a href="{{ route('admin.roles.index') }}" class="tr-btn"><i class="fas fa-user-shield"></i> บทบาท</a>
        <a href="{{ route('admin.users.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-user-plus"></i> เพิ่มผู้ใช้</a>
    </x-royal.page-header>

    {{-- จำนวนคนตามประเภทสมาชิกทั้งระบบ · กดเพื่อกรอง --}}
    {{-- 6 ช่องต้องอยู่แถวเดียวบนจอใหญ่ และ 2 ช่องต่อแถวบนมือถือ (ค่ากลาง 210px ทำให้ตกบรรทัดไม่เท่ากัน) --}}
    <x-royal.stats style="grid-template-columns: repeat(auto-fit, minmax(150px, 1fr))" :items="collect(['business', 'consumer', 'fresh_shop', 'ecommerce', 'rider', 'provider'])->map(fn ($key) => [
        'label' => MemberDirectory::TYPES[$key][0],
        'value' => number_format($typeCounts[$key]),
        'icon' => MemberDirectory::TYPES[$key][1],
        'tone' => MemberDirectory::TYPES[$key][2],
        'unit' => 'คน',
        'href' => route('admin.users.index', ['type' => $key]),
    ])->all()" />

    <div class="tr-card overflow-hidden">
        <x-royal.tabs label="กลุ่มบัญชี" :items="collect(MemberDirectory::VIEWS)->map(fn ($v, $key) => [
            'label' => $v[0],
            'icon' => $v[1],
            'href' => $link(['view' => $key === 'all' ? null : $key]),
            'active' => $view === $key,
            'count' => $viewCounts[$key],
            'hot' => $key === 'review',
        ])->values()->all()" />

        <form method="GET" action="{{ route('admin.users.index') }}" class="tr-toolbar"
              onsubmit="for (const el of this.elements) { if (el.name && !el.value) el.disabled = true; }">
            @if($view !== 'all')<input type="hidden" name="view" value="{{ $view }}">@endif
            <label class="tr-find"><i class="fas fa-magnifying-glass" aria-hidden="true"></i><input type="search" maxlength="100" name="search" value="{{ $search }}" class="tr-input" placeholder="ชื่อ เบอร์ รหัส ชื่อร้าน" aria-label="ค้นหาผู้ใช้"></label>
            <select name="type" class="tr-select" aria-label="ประเภทสมาชิก" onchange="this.form.requestSubmit()">
                <option value="">ทุกประเภทสมาชิก</option>
                @foreach(MemberDirectory::TYPES as $key => [$label])
                    <option value="{{ $key }}" @selected($type === $key)>{{ $label }} ({{ number_format($typeCounts[$key]) }})</option>
                @endforeach
            </select>
            <select name="role" class="tr-select" aria-label="บทบาท" onchange="this.form.requestSubmit()">
                <option value="">ทุกบทบาท</option>
                @foreach($roles as $r)
                    <option value="{{ $r->name }}" @selected($role === $r->name)>{{ $r->display_name }}</option>
                @endforeach
            </select>
            <select name="sort" class="tr-select" aria-label="เรียงตาม" onchange="this.form.requestSubmit()">
                <option value="">สมัครล่าสุดก่อน</option>
                <option value="oldest" @selected(request('sort') === 'oldest')>สมัครเก่าสุดก่อน</option>
                <option value="name" @selected(request('sort') === 'name')>ชื่อ ก-ฮ</option>
            </select>
            <select name="per_page" class="tr-select" aria-label="จำนวนต่อหน้า" onchange="this.form.requestSubmit()">
                @foreach([25, 50, 100] as $pp)
                    <option value="{{ $pp === 25 ? '' : $pp }}" @selected($perPage === $pp)>{{ $pp }} ต่อหน้า</option>
                @endforeach
            </select>
            <button type="submit" class="tr-btn tr-btn-primary"><i class="fas fa-magnifying-glass" aria-hidden="true"></i> ค้นหา</button>
            @if($filtered)
                <a href="{{ route('admin.users.index', $view === 'all' ? [] : ['view' => $view]) }}" class="tr-btn tr-btn-ghost"><i class="fas fa-xmark" aria-hidden="true"></i> ล้าง</a>
            @endif
        </form>

        @if($filtered)
            <p class="tr-hint px-4 pt-3">พบ {{ number_format($users->total()) }} คน ตามตัวกรอง</p>
        @endif

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ผู้ใช้</th>
                        <th>เลขสมาชิก</th>
                        <th>ประเภทสมาชิก</th>
                        <th>บทบาท</th>
                        <th>สถานะ</th>
                        <th>สมัครเมื่อ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $u)
                        @php($userBadges = $badges[$u->id] ?? [])
                        @php($userIssues = $directory->issuesFor($u, $userBadges))
                        <tr>
                            <td data-label="ผู้ใช้">
                                <div class="flex items-center gap-3 min-w-0 text-left">
                                    <span class="hidden sm:block flex-none">@include('admin.users._avatar', ['user' => $u, 'size' => 40])</span>
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.users.show', $u) }}" class="tr-link font-semibold">{{ $u->name }}</a>
                                        @if(\App\Support\AccountEmail::isDeliverable($u->email))
                                            <span class="sub break-all">{{ $u->email }}</span>
                                            @unless($u->email_verified_at)
                                                <span class="sub text-tr-warning"><i class="fas fa-clock" aria-hidden="true"></i> อีเมลรอยืนยัน</span>
                                            @endunless
                                        @else
                                            <span class="sub">{{ $u->bot_provisioned ? 'บอทสร้างให้' : ($u->line_user_id ? 'สมัครผ่าน LINE' : 'ยังไม่มีอีเมลจริง') }}</span>
                                        @endif
                                        @if($u->phone)<span class="sub tr-num">{{ $u->phone }}</span>@endif
                                    </div>
                                </div>
                            </td>
                            <td data-label="เลขสมาชิก">
                                @if($u->member_number)
                                    <span class="tr-num font-semibold">{{ $u->member_number }}</span>
                                @else
                                    <form action="{{ route('admin.users.generate-member-number', $u) }}" method="POST" data-confirm="สร้างเลขสมาชิกให้ผู้ใช้นี้?">
                                        @csrf
                                        <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-wand-magic-sparkles"></i> สร้างเลข</button>
                                    </form>
                                @endif
                            </td>
                            <td data-label="ประเภทสมาชิก">@include('admin.users._type-badges', ['items' => $userBadges])</td>
                            <td data-label="บทบาท">
                                <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-1 justify-end md:justify-start">
                                    @if($u->is_super_admin)
                                        <x-royal.status tone="danger" icon="fa-crown" label="Super Admin" />
                                    @else
                                        <x-royal.status :tone="$roleTones[$u->role] ?? 'neutral'" icon="fa-user-shield" :label="$roles->firstWhere('name', $u->role)?->display_name ?? $u->role" />
                                    @endif
                                </div>
                                @foreach($userIssues as $issue)
                                    <span class="sub text-tr-warning"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> {{ $issue['title'] }}@if($view === 'review') — {{ $issue['fix'] }}@endif</span>
                                @endforeach
                                @if($view === 'staff' && ! $u->is_super_admin)
                                    @php($can = \App\Support\AdminPermissionCatalog::effectiveFor($u))
                                    <span class="sub">{{ $can === [] ? 'ไม่มีสิทธิ์เรื่องเงินหรือคีย์ระบบ' : collect($can)->map(fn ($p) => \App\Support\AdminPermissionCatalog::ENFORCED[$p][0])->implode(' · ') }}</span>
                                @endif
                                </div>
                            </td>
                            <td data-label="สถานะ">
                                <div class="min-w-0">
                                <x-royal.status :value="$u->blocked_at ? 'suspended' : 'active'" :label="$u->blocked_at ? 'ระงับ' : 'ปกติ'" />
                                @if($u->kyc_status === 'approved')
                                    <span class="sub"><i class="fas fa-id-card" aria-hidden="true"></i> ยืนยันตัวตนแล้ว</span>
                                @elseif($u->kyc_status === 'pending')
                                    <span class="sub text-tr-warning"><i class="fas fa-id-card" aria-hidden="true"></i> รอตรวจตัวตน</span>
                                @endif
                                </div>
                            </td>
                            <td data-label="สมัครเมื่อ" class="tr-num">{{ optional($u->created_at)->format('d/m/Y') }}</td>
                            <td class="act">
                                <a href="{{ route('admin.users.show', $u) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด"><i class="fas fa-id-card"></i><span class="md:sr-only">ดู</span></a>
                                @component('admin.users._row-menu')
                                    @can('update', $u)
                                        <a href="{{ route('admin.users.edit', $u) }}" class="tr-btn tr-btn-sm tr-btn-ghost" title="แก้ไข"><i class="fas fa-pen"></i><span>แก้ไข</span></a>
                                    @else
                                        <span class="tr-hint px-2 py-1 max-w-[220px]"><i class="fas fa-lock" aria-hidden="true"></i> {{ \App\Policies\UserPolicy::STAFF_DENIED_MESSAGE }}</span>
                                    @endcan
                                    @can('changePermissions', $u)
                                        <a href="{{ route('admin.users.permissions', $u) }}" class="tr-btn tr-btn-sm tr-btn-ghost" title="สิทธิ์"><i class="fas fa-key"></i><span>สิทธิ์</span></a>
                                    @endcan
                                    <a href="{{ route('admin.users.dashboard', $u) }}" class="tr-btn tr-btn-sm tr-btn-ghost" title="รายได้สายงาน"><i class="fas fa-chart-line"></i><span>รายได้สายงาน</span></a>
                                    @include('admin.users._account-actions', ['u' => $u])
                                @endcomponent
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="full">
                            @if($view === 'review' && ! $filtered)
                                <x-royal.empty title="ทุกบัญชีสอดคล้องกันดี" text="ไม่มีบัญชีที่บทบาทขัดกับร้านหรือสิทธิ์" icon="fa-circle-check" />
                            @else
                                <x-royal.empty title="ไม่พบผู้ใช้" text="ลองเปลี่ยนคำค้น ตัวกรอง หรือเลือกแท็บทั้งหมด" icon="fa-users-slash" />
                            @endif
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{ $users->links('components.royal.pagination') }}

    @include('admin.users._suspend-modal')
</div>
@endsection
