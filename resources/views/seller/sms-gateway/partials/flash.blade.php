{{-- แถบข้อความผลลัพธ์ (สำเร็จ/ผิดพลาด) ของหน้า "รับชำระเงินตรง" — สีตามธีมร้านค้า --}}
@foreach(['success' => ['✅', '#5aa07e'], 'error' => ['⚠️', '#d9534f']] as $smsFlashKey => [$smsFlashIcon, $smsFlashColor])
    @if(session($smsFlashKey))
        <div class="tp-card" style="padding:14px 18px; background:color-mix(in srgb, {{ $smsFlashColor }} 11%, transparent); border:1px solid color-mix(in srgb, {{ $smsFlashColor }} 32%, transparent);">
            <div style="display:flex; gap:10px; align-items:center;">
                <span style="font-size:18px;">{{ $smsFlashIcon }}</span>
                <p style="color:var(--ink); font-weight:600; font-size:13.5px; margin:0;">{{ session($smsFlashKey) }}</p>
            </div>
        </div>
    @endif
@endforeach
