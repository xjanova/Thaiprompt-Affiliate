{{--
    แอดมิน: การบล็อกข้ามฝ่ายทั้งหมด (admin.moderation.blocks.index)
    ตัวแปร: blocks (paginator), userId, role
--}}
@extends('layouts.admin-royal')

@section('title', 'การบล็อกข้ามฝ่าย')

@section('content')
@php $modCatalog = \App\Services\Moderation\PartyCatalog::class; @endphp
<div class="">
    @include('admin.moderation.partials.nav', ['heading' => 'การบล็อกข้ามฝ่าย', 'icon' => 'fa-user-slash'])

    <section class="tr-card">
        <x-royal.toolbar :action="route('admin.moderation.blocks.index')">
            <input type="number" name="user_id" aria-label="User ID" min="1" value="{{ $userId }}" placeholder="User ID (ผู้บล็อก/ผู้ถูกบล็อก)" class="tr-input">
            <select name="role" aria-label="บทบาทผู้ถูกบล็อก" class="tr-select">
                <option value="">ผู้ถูกบล็อก: ทุกบทบาท</option>
                @foreach($modCatalog::ROLE_LABELS as $modRole => $modLabel)
                    <option value="{{ $modRole }}" @selected($role === $modRole)>{{ $modLabel }}</option>
                @endforeach
            </select>
        </x-royal.toolbar>
        <div class="tr-table-wrap">
            <table class="tr-table">
                <thead>
                    <tr>
                        <th>ผู้บล็อก</th>
                        <th></th>
                        <th>ผู้ถูกบล็อก</th>
                        <th>เหตุผล</th>
                        <th>เมื่อ</th>
                        <th class="act">จัดการ</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($blocks as $modBlock)
                        <tr>
                            <td data-label="ผู้บล็อก">
                                <span class="text-xs text-tr-muted">{{ $modCatalog::roleLabel($modBlock->blocker_role) }}</span><br>
                                <a class="text-tr-ink hover:underline" href="{{ route('admin.moderation.party', [$modBlock->blocker_role, $modBlock->blocker_user_id]) }}">{{ $modBlock->blocker?->name ?? '#'.$modBlock->blocker_user_id }}</a>
                            </td>
                            <td data-label="บล็อก"><i class="fas fa-ban" aria-label="บล็อก"></i></td>
                            <td data-label="ผู้ถูกบล็อก">
                                <span class="text-xs text-tr-muted">{{ $modCatalog::roleLabel($modBlock->blocked_role) }}</span><br>
                                <a class="font-semibold text-tr-ink hover:underline" href="{{ route('admin.moderation.party', [$modBlock->blocked_role, $modBlock->blocked_user_id]) }}">{{ $modBlock->blocked?->name ?? '#'.$modBlock->blocked_user_id }}</a>
                            </td>
                            <td data-label="เหตุผล">{{ $modBlock->reason ?? '-' }}</td>
                            <td data-label="เมื่อ">{{ $modBlock->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="act">
                                <form method="POST" action="{{ route('admin.moderation.blocks.destroy', $modBlock) }}"
                                      data-confirm="ลบการบล็อกนี้? ทั้งสองฝ่ายจะถูกจับคู่กันได้อีก" data-confirm-ok="ลบ" data-confirm-tone="danger" data-once>
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-royal.empty icon="fa-user-slash" title="ไม่มีการบล็อก" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <div class="mt-4">{{ $blocks->links('components.royal.pagination') }}</div>
</div>
@endsection
