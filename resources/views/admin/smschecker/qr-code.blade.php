@extends('layouts.admin-royal')

@section('title', 'QR Code - ' . ($device->device_name ?? $device->device_id))

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="QR Code ตั้งค่าอุปกรณ์" icon="fa-qrcode" sub="สแกนด้วยแอป SMS Checker บน Android" :back="route('admin.smschecker.device-show', $device)" class="!mb-0" />

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 md:gap-5 items-start">
        <x-royal.card :title="$device->device_name ?? $device->device_id" icon="fa-mobile-screen">
            <div class="text-center">
                <div id="qrcode-container" class="flex justify-center mb-4">
                    @if(!empty($qrCodeSvg))
                        {{-- QR พื้นขาวเสมอ ให้กล้องจับได้ --}}
                        <div id="qrcode-svg" class="p-3 rounded-xl bg-white max-w-full [&_svg]:max-w-full [&_svg]:h-auto">{!! $qrCodeSvg !!}</div>
                    @else
                        <div id="qr-loading" class="w-[300px] max-w-full h-[300px] rounded-lg grid place-items-center bg-tr-sunken text-tr-muted">
                            <span><i class="fas fa-spinner fa-spin text-3xl" aria-hidden="true"></i><br>กำลังสร้าง QR Code...</span>
                        </div>
                    @endif
                </div>
                @if(!empty($qrCodeSvg))
                    <p class="m-0"><x-royal.status tone="success" icon="fa-check" label="Error Correction H (สแกนไว)" /></p>
                @endif
                <p class="tr-hint">เปิดแอป SMS Checker → กดสแกน QR → เล็งกล้องไปที่ QR Code นี้</p>
                <button type="button" id="download-qr" class="tr-btn tr-btn-primary mb-3 {{ empty($qrCodeSvg) ? 'hidden' : '' }}"><i class="fas fa-download" aria-hidden="true"></i> ดาวน์โหลด QR Code</button>
            </div>
            <x-royal.alert tone="warning">อย่าแชร์ QR Code นี้กับผู้อื่น เพราะมี API Key สำหรับเข้าถึงระบบ</x-royal.alert>
        </x-royal.card>

        <x-royal.card title="ข้อมูลการตั้งค่า (กรอกเอง)" icon="fa-key">
            <div class="space-y-4" x-data="{ showKeys: false }">
                <div><label class="tr-label" for="server_url">Server URL</label><input id="server_url" type="text" value="{{ config('app.url') }}" readonly class="tr-input tr-code"></div>
                <div><label class="tr-label" for="device_id">Device ID</label><input id="device_id" type="text" value="{{ $device->device_id }}" readonly class="tr-input tr-code"></div>
                <div><label class="tr-label" for="api_key">API Key</label><input id="api_key" :type="showKeys ? 'text' : 'password'" type="password" value="{{ $device->api_key }}" readonly autocomplete="off" class="tr-input tr-code"></div>
                <div><label class="tr-label" for="secret_key">Secret Key</label><input id="secret_key" :type="showKeys ? 'text' : 'password'" type="password" value="{{ $device->secret_key }}" readonly autocomplete="off" class="tr-input tr-code"></div>
                <button type="button" class="tr-btn tr-btn-sm" @click="showKeys = !showKeys"><i class="fas" :class="showKeys ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i> <span x-text="showKeys ? 'ซ่อนคีย์' : 'แสดงคีย์'">แสดงคีย์</span></button>
                <x-royal.alert tone="danger">Secret Key เป็นข้อมูลลับ ห้ามเปิดเผยให้บุคคลอื่น ใช้สำหรับเข้ารหัสและลงนามข้อมูล SMS ระหว่างอุปกรณ์กับเซิร์ฟเวอร์</x-royal.alert>
            </div>
        </x-royal.card>
    </div>
</div>
@endsection

@push('scripts')
{{-- QR Code JS Library (fallback เมื่อ server-side SVG ไม่พร้อม) --}}
@if(empty($qrCodeSvg))
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
@endif
<script>
document.addEventListener('DOMContentLoaded', function() {
    var qrData = @json(empty($qrCodeSvg) ? $qrData : null);
    var qrText = typeof qrData === 'string' ? qrData : JSON.stringify(qrData);
    var container = document.getElementById('qrcode-container');
    var downloadBtn = document.getElementById('download-qr');
    var hasSvg = !!document.getElementById('qrcode-svg');

    if (hasSvg) {
        // Server-side SVG QR มีอยู่แล้ว → ตั้งค่าดาวน์โหลดเท่านั้น
        downloadBtn.addEventListener('click', function() {
            var svgEl = document.querySelector('#qrcode-svg svg');
            if (!svgEl) return;

            // แปลง SVG → Canvas → PNG สำหรับดาวน์โหลด
            var svgData = new XMLSerializer().serializeToString(svgEl);
            var canvas = document.createElement('canvas');
            canvas.width = 600;
            canvas.height = 600;
            var ctx = canvas.getContext('2d');

            var img = new Image();
            img.onload = function() {
                // พื้นขาว
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, 600, 600);
                ctx.drawImage(img, 0, 0, 600, 600);

                var link = document.createElement('a');
                link.download = 'smschecker-qr-{{ $device->device_id }}.png';
                link.href = canvas.toDataURL('image/png');
                link.click();
            };
            img.src = 'data:image/svg+xml;base64,' + btoa(unescape(encodeURIComponent(svgData)));
        });
        return;
    }

    // === JS Fallback: สร้าง QR Code ด้วย qrcodejs ===
    var loading = document.getElementById('qr-loading');

    if (typeof QRCode !== 'undefined') {
        if (loading) loading.remove();

        var qrDiv = document.createElement('div');
        qrDiv.id = 'qrcode';
        qrDiv.className = 'p-4 rounded-xl bg-tr-surface';
        container.appendChild(qrDiv);

        // ใช้ correctLevel H เหมือน server-side (สแกนได้ไว)
        new QRCode(qrDiv, {
            text: qrText,
            width: 300,
            height: 300,
            colorDark: '#000000',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.H,
        });

        downloadBtn.classList.remove('hidden');
        downloadBtn.addEventListener('click', function() {
            setTimeout(function() {
                var canvas = qrDiv.querySelector('canvas');
                var img = qrDiv.querySelector('img');
                if (canvas) {
                    var link = document.createElement('a');
                    link.download = 'smschecker-qr-{{ $device->device_id }}.png';
                    link.href = canvas.toDataURL('image/png');
                    link.click();
                } else if (img) {
                    var link = document.createElement('a');
                    link.download = 'smschecker-qr-{{ $device->device_id }}.png';
                    link.href = img.src;
                    link.click();
                }
            }, 100);
        });
    } else {
        // Fallback สุดท้าย: แสดง JSON data ให้ copy
        if (loading) loading.remove();
        var fallback = document.createElement('div');
        fallback.className = 'border border-tr-warning rounded-lg p-4 text-left max-w-sm mx-auto bg-tr-warning-soft';
        fallback.innerHTML = '<p class="text-sm font-semibold text-tr-warning mb-2">' +
            '<i class="fas fa-triangle-exclamation mr-1"></i>ไม่สามารถโหลด QR Code library ได้</p>' +
            '<p class="text-xs text-tr-warning mb-3">กรุณาใช้ข้อมูลด้านขวากรอกในแอพแทน หรือลองรีเฟรชหน้านี้</p>' +
            '<pre class="text-xs rounded p-3 text-tr-ink whitespace-pre-wrap break-all border bg-tr-surface">' +
            JSON.stringify(JSON.parse(qrText), null, 2) + '</pre>';
        container.appendChild(fallback);
    }
});
</script>
@endpush
