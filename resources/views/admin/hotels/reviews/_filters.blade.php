{{-- แถวค้นหา/กรองรีวิว (ใช้ $hotels) --}}
<x-royal.toolbar :action="route('admin.hotels.reviews.index')" search="search" placeholder="หัวข้อหรือข้อความรีวิว" :keep="['status']">
    <select name="hotel_id" class="tr-select" aria-label="โรงแรม">
        <option value="">ทุกโรงแรม</option>
        @foreach($hotels as $hotel)
            <option value="{{ $hotel->id }}" @selected(request('hotel_id') == $hotel->id)>{{ $hotel->name }}</option>
        @endforeach
    </select>
    <select name="rating" class="tr-select" aria-label="คะแนน">
        <option value="">ทุกคะแนน</option>
        @for($i = 5; $i >= 1; $i--)
            <option value="{{ $i }}" @selected(request('rating') == $i)>{{ $i }} ดาว</option>
        @endfor
    </select>
</x-royal.toolbar>
