{{--
 | ตัวเลือกสิทธิ์ของบทบาท (ใช้ร่วม สร้าง / แก้ไข / จัดการสิทธิ์)
 | $permissions = Permission จัดกลุ่มตาม category · $selected = array ของ permission id ที่ติ๊กไว้
 --}}
@php
    // ชื่อหมวดจาก model ขึ้นต้นด้วยอีโมจิ → ตัดออก
    $plain = fn ($c) => preg_replace('/^[^\p{Thai}A-Za-z0-9]+/u', '', \App\Models\Permission::getCategoryDisplayName($c));
    $total = $permissions->flatten()->count();
    $catalog = \App\Support\AdminPermissionCatalog::ENFORCED;
    // สิทธิ์ที่ระบบตรวจจริงขึ้นก่อน ที่เหลือพับไว้ (ยังบันทึกได้ครบ)
    $enforced = $permissions->flatten()->filter(fn ($p) => isset($catalog[$p->name]))->sortBy(fn ($p) => array_search($p->name, array_keys($catalog), true));
    $rest = $permissions->map(fn ($group) => $group->reject(fn ($p) => isset($catalog[$p->name])))->filter(fn ($group) => $group->isNotEmpty());
@endphp
<div x-data="rolePerms()" class="space-y-4">
    <div class="tr-card tr-card-body flex flex-wrap items-center gap-3">
        <div class="font-semibold">สิทธิ์การเข้าถึง
            <span class="tr-hint">เลือกแล้ว <b class="tr-num" x-text="count">{{ count($selected) }}</b> จาก {{ number_format($total) }}</span>
        </div>
        <input type="search" x-model="q" placeholder="ค้นหาสิทธิ์…" aria-label="ค้นหาสิทธิ์" class="tr-input md:ml-auto md:!w-64" @keydown.enter.prevent>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="tr-btn tr-btn-sm" @click="setAll(true)"><i class="fas fa-check-double"></i> เลือกทั้งหมด</button>
            <button type="button" class="tr-btn tr-btn-sm" @click="setAll(false)"><i class="fas fa-xmark"></i> ยกเลิกทั้งหมด</button>
            <button type="button" class="tr-btn tr-btn-sm" @click="viewOnly()"><i class="fas fa-eye"></i> เฉพาะดู (View)</button>
        </div>
    </div>

    @if($total === 0)
        <div class="tr-card"><x-royal.empty title="ยังไม่มีสิทธิ์ในระบบ" icon="fa-shield-halved" /></div>
    @endif

    @if($enforced->isNotEmpty())
        <section class="tr-card" x-show="anyMatch($el)">
            <div class="tr-card-h">
                <i class="fas fa-shield-halved" aria-hidden="true"></i>
                <h2>สิทธิ์ที่มีผลจริง <span class="tr-hint font-normal">ไม่ติ๊ก = ทำไม่ได้</span></h2>
            </div>
            <div class="tr-card-body grid md:grid-cols-2 gap-2">
                @foreach($enforced as $permission)
                    <label class="tr-option" data-search="{{ mb_strtolower($permission->name . ' ' . $catalog[$permission->name][0] . ' ' . $permission->display_name) }}"
                           x-show="!q || $el.dataset.search.includes(q.toLowerCase())">
                        <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" data-name="{{ $permission->name }}"
                               class="tr-check" @checked(in_array($permission->id, $selected)) @change="recount()">
                        <span class="min-w-0">
                            <span class="block font-semibold">{{ $catalog[$permission->name][0] }}</span>
                            <span class="tr-hint block">{{ $catalog[$permission->name][1] }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </section>
    @endif

    <details :open="q !== '' || $el.open">
    <summary class="tr-card tr-card-body cursor-pointer font-semibold">สิทธิ์อื่นอีก {{ number_format($rest->flatten()->count()) }} รายการ <span class="tr-hint">ยังไม่มีหน้าไหนใช้ตรวจ ติ๊กหรือไม่ติ๊กผลเท่ากัน</span></summary>
    <div class="grid lg:grid-cols-2 2xl:grid-cols-3 gap-4 items-start mt-4">
        @foreach($rest as $category => $categoryPermissions)
            <section class="tr-card" x-show="anyMatch($el)">
                <div class="tr-card-h">
                    <i class="fas fa-folder-open" aria-hidden="true"></i>
                    <h2>{{ $plain((string) $category) }} <span class="tr-hint font-normal">({{ count($categoryPermissions) }})</span></h2>
                    <div class="tr-card-act"><button type="button" class="tr-btn tr-btn-ghost tr-btn-sm" @click="toggle($el.closest('section'))">สลับเลือก</button></div>
                </div>
                <div class="tr-card-body space-y-2">
                    @foreach($categoryPermissions as $permission)
                        <label class="tr-option" data-search="{{ mb_strtolower($permission->name . ' ' . $permission->display_name) }}"
                               x-show="!q || $el.dataset.search.includes(q.toLowerCase())">
                            <input type="checkbox" name="permissions[]" value="{{ $permission->id }}" data-name="{{ $permission->name }}"
                                   class="tr-check" @checked(in_array($permission->id, $selected)) @change="recount()">
                            <span class="min-w-0">
                                <span class="block font-semibold">{{ $permission->display_name }}</span>
                                @if($permission->description)<span class="tr-hint block">{{ $permission->description }}</span>@endif
                                <span class="tr-code text-tr-muted">{{ $permission->name }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
    </details>
    @error('permissions')<p class="tr-error">{{ $message }}</p>@enderror
</div>

@once
    @push('scripts')
    <script>
        function rolePerms() {
            return {
                q: '',
                count: 0,
                init() { this.recount(); },
                boxes(root) { return [...(root || this.$root).querySelectorAll('input[name="permissions[]"]')]; },
                recount() { this.count = this.boxes().filter(b => b.checked).length; },
                // ปุ่มกลุ่มทำเฉพาะรายการที่เห็นอยู่ (ตามคำค้น)
                visible(root) {
                    const q = this.q.toLowerCase();
                    return this.boxes(root).filter(b => !q || b.closest('[data-search]').dataset.search.includes(q));
                },
                setAll(on) { (on ? this.visible() : this.boxes()).forEach(b => b.checked = on); this.recount(); },
                viewOnly() { this.boxes().forEach(b => b.checked = (b.dataset.name || '').startsWith('view_')); this.recount(); },
                toggle(section) {
                    const list = this.visible(section), all = list.every(b => b.checked);
                    list.forEach(b => b.checked = !all);
                    this.recount();
                },
                anyMatch(el) {
                    const q = this.q.toLowerCase();
                    return !q || [...el.querySelectorAll('[data-search]')].some(l => l.dataset.search.includes(q));
                },
            };
        }
    </script>
    @endpush
@endonce
