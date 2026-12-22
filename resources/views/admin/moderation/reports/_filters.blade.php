{{-- ตัวกรองแถวเดียวเหนือตารางรายงาน (สถานะเลือกจากแท็บ) --}}
<x-royal.toolbar :action="route('admin.moderation.reports.index')" :keep="['status']">
    <select name="role" aria-label="บทบาทผู้ถูกรายงาน" class="tr-select">
        <option value="">ผู้ถูกรายงาน: ทุกบทบาท</option>
        @foreach(\App\Services\Moderation\PartyCatalog::ROLE_LABELS as $modRole => $modLabel)
            <option value="{{ $modRole }}" @selected($filters['role'] === $modRole)>{{ $modLabel }}</option>
        @endforeach
    </select>
    <select name="category" aria-label="หัวข้อ" class="tr-select">
        <option value="">ทุกหัวข้อ</option>
        @foreach($modAllCategories as $modCat)
            <option value="{{ $modCat['key'] }}" @selected($filters['category'] === $modCat['key'])>{{ $modCat['label'] }}</option>
        @endforeach
    </select>
    <input type="number" name="user_id" aria-label="User ID" min="1" value="{{ $filters['user_id'] }}" placeholder="User ID (ผู้รายงาน/ผู้ถูกรายงาน)" class="tr-input">
</x-royal.toolbar>
