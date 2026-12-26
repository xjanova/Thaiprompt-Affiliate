{{-- ป้ายสถานะรีวิว (ใช้ $review) --}}
<x-royal.status :value="$review->is_approved ? 'approved' : 'pending'" :label="$review->is_approved ? 'อนุมัติแล้ว' : 'รออนุมัติ'" />
@if($review->is_featured)
    <span class="tr-pill"><i class="fas fa-star" aria-hidden="true"></i> แนะนำ</span>
@endif
