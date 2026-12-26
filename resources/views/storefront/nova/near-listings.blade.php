{{-- สินค้าตลาดไทยพร้อมในแถวเลื่อนของหน้าแรก ($listings) — ใช้ทั้งตอนโหลดหน้าและตอนรู้ตำแหน่งแล้ว (NearMeController@feed) --}}
@foreach($listings as $listing)
    <div class="hm-rail__item">@include('taladsod.partials.listing-card', ['listing' => $listing])</div>
@endforeach
