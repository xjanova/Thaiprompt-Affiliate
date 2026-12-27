{{-- ช่อง "เรียงตาม" วางใน <x-royal.toolbar> (มือถือไม่มีหัวตารางให้กด) · เลือกแล้วส่งฟอร์มทันที --}}
@props(['sort'])
<select name="sort" class="tr-select" aria-label="เรียงตาม" title="เรียงตาม" onchange="this.form.requestSubmit()">
    @foreach($sort->options() as $trSortValue => $trSortLabel)
        <option value="{{ $trSortValue }}" @selected($sort->value() === $trSortValue)>เรียง: {{ $trSortLabel }}</option>
    @endforeach
</select>
