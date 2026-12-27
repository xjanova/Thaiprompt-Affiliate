{{--
 | หัวคอลัมน์ที่กดเรียงได้: <x-royal.sort-th :sort="$sort" key-name="balance" class="num">ยอดคงเหลือ</x-royal.sort-th>
 | $sort = App\Support\TableSort · ตัวกรองเดิมอยู่ครบ กลับไปหน้าแรกเมื่อเปลี่ยนการเรียง
 --}}
@props(['sort', 'keyName'])
@php($trSortOn = $sort->key === $keyName)
<th {{ $attributes }} aria-sort="{{ $trSortOn ? ($sort->desc ? 'descending' : 'ascending') : 'none' }}">
    <a href="{{ request()->fullUrlWithQuery(['sort' => $sort->next($keyName), 'page' => null]) }}" class="inline-flex items-center gap-1.5 text-inherit no-underline hover:underline" title="กดเพื่อเรียงลำดับ">{{ $slot }}<i class="fas {{ $trSortOn ? ($sort->desc ? 'fa-sort-down' : 'fa-sort-up').' text-tr-gold-ink' : 'fa-sort opacity-40' }}" aria-hidden="true"></i></a>
</th>
