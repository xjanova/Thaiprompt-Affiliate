@extends('layouts.admin-royal')

@section('title', 'จัดการผู้ใช้')

@php
    // สถิติ (total = ทั้งระบบ, ใช้งาน/ยืนยัน = หน้าปัจจุบัน ตามพฤติกรรมเดิม)
    $stActive   = $users->getCollection()->filter(fn ($u) => ! $u->blocked_at)->count();
    $stVerified = $users->getCollection()->filter(fn ($u) => $u->email_verified_at)->count();
    $roleTones  = ['super_admin' => 'danger', 'admin' => 'info', 'seller' => 'warning'];
@endphp

@section('content')
{{-- sel = ฟอร์มระงับบัญชีที่เลือกอยู่ (หน้าต่างเดียวใช้ร่วมทุกแถว) --}}
<div class="space-y-5" x-data="{ sel: null }">

    <x-royal.page-header title="จัดการผู้ใช้งาน" icon="fa-users" sub="หลังบ้าน · ผู้ใช้งานระบบ">
        <a href="{{ route('admin.roles.index') }}" class="tr-btn"><i class="fas fa-user-shield"></i> บทบาท</a>
        <a href="{{ route('admin.users.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-user-plus"></i> เพิ่มผู้ใช้</a>
    </x-royal.page-header>

    <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 md:gap-4">
        <x-royal.kpi label="ผู้ใช้ทั้งหมด" :value="number_format($users->total())" icon="fa-users" />
        <x-royal.kpi label="ใช้งาน (หน้านี้)" :value="number_format($stActive)" icon="fa-circle-check" tone="success" />
        <x-royal.kpi label="ยืนยันอีเมล (หน้านี้)" :value="number_format($stVerified)" icon="fa-envelope-circle-check" tone="info" />
        <x-royal.kpi label="บทบาททั้งหมด" :value="number_format($roles->count())" icon="fa-user-shield" :href="route('admin.roles.index')" />
    </div>

    <div class="tr-card overflow-hidden">
        <form method="GET" action="{{ route('admin.users.index') }}" class="tr-filter md:grid-cols-[minmax(0,1fr)_240px_130px_auto]">
            <div>
                <label for="f-search" class="tr-label">ค้นหา</label>
                <input type="search" id="f-search" name="search" value="{{ request('search') }}" placeholder="ชื่อ · อีเมล · เลขสมาชิก…" class="tr-input">
            </div>
            <div>
                <label for="f-role" class="tr-label">บทบาท</label>
                <select id="f-role" name="role" class="tr-select">
                    <option value="">ทุกบทบาท</option>
                    @foreach($roles as $role)
                        <option value="{{ $role->id }}" @selected(request('role') == $role->id)>{{ $role->display_name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="f-per" class="tr-label">ต่อหน้า</label>
                <select id="f-per" name="per_page" class="tr-select">
                    @foreach([10, 25, 50, 100] as $pp)
                        <option value="{{ $pp }}" @selected(request('per_page', 10) == $pp)>{{ $pp }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="tr-btn tr-btn-primary flex-1"><i class="fas fa-magnifying-glass"></i> กรอง</button>
                @if(request()->anyFilled(['search', 'role']))
                    <a href="{{ route('admin.users.index') }}" class="tr-btn">ล้าง</a>
                @endif
            </div>
        </form>

        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ผู้ใช้</th>
                        <th>เลขสมาชิก</th>
                        <th>บทบาท</th>
                        <th>สถานะ</th>
                        <th>สมัครเมื่อ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($users as $u)
                        @php
                            $rn = $u->roleModel->name ?? ($u->role ?? 'user');
                        @endphp
                        <tr>
                            <td data-label="ผู้ใช้">
                                <div class="flex items-center gap-3 min-w-0 text-left">
                                    <span class="tr-page-ic hidden sm:grid" style="width:40px;height:40px;font-size:16px;" aria-hidden="true">{{ mb_strtoupper(mb_substr($u->name ?: '?', 0, 1)) }}</span>
                                    <div class="min-w-0">
                                        <a href="{{ route('admin.users.show', $u) }}" class="tr-link font-semibold">{{ $u->name }}</a>
                                        <span class="sub break-all">{{ $u->email }}</span>
                                        @unless($u->email_verified_at)
                                            <span class="sub text-tr-warning"><i class="fas fa-clock" aria-hidden="true"></i> อีเมลรอยืนยัน</span>
                                        @endunless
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
                            <td data-label="บทบาท">
                                <div class="flex flex-wrap items-center gap-1 justify-end md:justify-start">
                                    <x-royal.status :tone="$roleTones[$rn] ?? 'neutral'" icon="fa-user-shield" :label="$u->roleModel->display_name ?? $u->getRoleDisplayName()" />
                                    @if($u->is_super_admin)<x-royal.status tone="warning" icon="fa-crown" label="Super" />@endif
                                </div>
                            </td>
                            <td data-label="สถานะ">
                                <x-royal.status :value="$u->blocked_at ? 'suspended' : 'active'" :label="$u->blocked_at ? 'ระงับ' : 'ปกติ'" />
                            </td>
                            <td data-label="สมัครเมื่อ" class="tr-num">{{ optional($u->created_at)->format('d/m/Y') }}</td>
                            <td class="act">
                                <a href="{{ route('admin.users.show', $u) }}" class="tr-btn tr-btn-sm" title="ดูรายละเอียด"><i class="fas fa-id-card"></i><span class="md:sr-only">ดู</span></a>
                                <a href="{{ route('admin.users.edit', $u) }}" class="tr-btn tr-btn-sm" title="แก้ไข"><i class="fas fa-pen"></i><span class="md:sr-only">แก้ไข</span></a>
                                @if(Route::has('admin.users.permissions'))
                                    <a href="{{ route('admin.users.permissions', $u) }}" class="tr-btn tr-btn-sm" title="สิทธิ์"><i class="fas fa-key"></i><span class="md:sr-only">สิทธิ์</span></a>
                                @endif
                                @if(Route::has('admin.users.dashboard'))
                                    <a href="{{ route('admin.users.dashboard', $u) }}" class="tr-btn tr-btn-sm" title="แดชบอร์ด"><i class="fas fa-gauge"></i><span class="md:sr-only">แดชบอร์ด</span></a>
                                @endif
                                @unless($u->is_super_admin)
                                    {{-- 🔒 ระงับ (ย้อนกลับได้ — เด้งออกจากแอป/เว็บทันที) / ยกเลิกระงับ --}}
                                    @if($u->blocked_at)
                                        <form action="{{ route('admin.users.unsuspend', $u) }}" method="POST" class="inline" data-confirm="ยกเลิกการระงับบัญชีนี้?">
                                            @csrf
                                            <button type="submit" class="tr-btn tr-btn-sm" title="ยกเลิกระงับ"><i class="fas fa-unlock"></i><span class="md:sr-only">ยกเลิกระงับ</span></button>
                                        </form>
                                    @else
                                        <button type="button" class="tr-btn tr-btn-sm" title="ระงับ"
                                                @click="sel = @js(['suspendUrl' => route('admin.users.suspend', $u), 'name' => $u->name])"><i class="fas fa-ban"></i><span class="md:sr-only">ระงับ</span></button>
                                    @endif
                                    {{-- 🗑️ ลบ = ปกปิดข้อมูลส่วนบุคคล + soft delete (ไม่ลบประวัติออเดอร์/การเงิน) บล็อกถ้ายังมีเงิน/ออเดอร์ค้าง --}}
                                    <form action="{{ route('admin.users.destroy', $u) }}" method="POST" class="inline"
                                          data-confirm="ลบบัญชีนี้? ข้อมูลส่วนบุคคลจะถูกปกปิดถาวร (ประวัติออเดอร์/การเงินยังเก็บไว้) — หากแค่ต้องการหยุดการใช้งาน ให้ใช้ปุ่มระงับ"
                                          data-confirm-title="ลบบัญชี" data-confirm-ok="ลบบัญชี" data-confirm-tone="danger">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline" title="ลบ"><i class="fas fa-trash"></i><span class="md:sr-only">ลบ</span></button>
                                    </form>
                                @endunless
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="full"><x-royal.empty title="ไม่พบผู้ใช้" text="ลองเปลี่ยนคำค้นหรือตัวกรอง" icon="fa-users-slash" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($users->hasPages())
            <div class="p-4 flex justify-center">{{ $users->withQueryString()->links('components.royal.pagination') }}</div>
        @endif
    </div>

    {{-- หน้าต่างระงับบัญชี (แทน prompt() เดิม — ช่อง reason ไม่บังคับ สูงสุด 500) --}}
    <div class="tr-modal" x-show="sel" x-cloak @keydown.escape.window="sel = null" @click.self="sel = null">
        <form class="tr-modal-box" method="POST" :action="sel && sel.suspendUrl" data-once role="dialog" aria-modal="true" aria-labelledby="suspend-title">
            @csrf
            <div class="tr-modal-h is-danger">
                <i class="fas fa-ban" aria-hidden="true"></i>
                <h2 id="suspend-title">ระงับบัญชี</h2>
            </div>
            <div class="tr-modal-b">
                <p class="mb-3 font-semibold" x-text="sel?.name"></p>
                <label for="suspend-reason" class="tr-label">เหตุผลที่ระงับบัญชี (ทีมงานเห็นเท่านั้น)</label>
                <textarea id="suspend-reason" name="reason" maxlength="500" class="tr-textarea"></textarea>
            </div>
            <div class="tr-modal-f">
                <button type="button" class="tr-btn" @click="sel = null">ยกเลิก</button>
                <button type="submit" class="tr-btn tr-btn-danger">ระงับบัญชี</button>
            </div>
        </form>
    </div>
</div>
@endsection
