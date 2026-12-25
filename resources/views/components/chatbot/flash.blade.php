{{-- ผลของฟอร์มที่เพิ่งส่ง: ข้อความจาก controller และช่องที่กรอกไม่ผ่าน --}}
@if(session('success'))
    <x-chatbot.notice tone="success" role="status" class="mb-6 font-medium">{{ session('success') }}</x-chatbot.notice>
@endif
@foreach(array_filter([session('error'), ...$errors->all()]) as $message)
    <x-chatbot.notice tone="error" role="alert" class="mb-6 font-medium">{{ $message }}</x-chatbot.notice>
@endforeach
