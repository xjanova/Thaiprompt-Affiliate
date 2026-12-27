{{-- ป้ายสถานะกระเป๋าหนึ่งใบ (นับล็อก PIN ชั่วคราวด้วย) --}}
@if($wallet->status === 'suspended') <x-royal.status tone="danger" icon="fa-pause" label="ระงับ" />
@elseif($wallet->status === 'locked') <x-royal.status tone="danger" icon="fa-lock" label="ถูกล็อก" />
@elseif($wallet->locked_until?->isFuture()) <x-royal.status tone="warning" icon="fa-key" :label="'ติด PIN ถึง '.$wallet->locked_until->format('H:i').' น.'" />
@else <x-royal.status tone="success" icon="fa-circle-check" label="ใช้งานได้" />
@endif
