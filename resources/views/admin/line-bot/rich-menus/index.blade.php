@extends('layouts.admin-royal')

@section('title', 'จัดการ Rich Menu')

@section('content')
<div class="space-y-4 md:space-y-5">
    <x-royal.page-header title="Rich Menu" icon="fa-table-cells-large" sub="เมนูกดในห้องแชท LINE">
        <a href="{{ route('admin.line-bot.rich-menu.thaiprompt') }}" class="tr-btn"><i class="fas fa-wand-magic-sparkles" aria-hidden="true"></i> Rich Menu Thaiprompt</a>
        <a href="{{ route('admin.line-bot.rich-menu.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้าง Rich Menu</a>
    </x-royal.page-header>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4 md:gap-5">
        @forelse($richMenus as $menu)
            <article class="tr-card overflow-hidden flex flex-col">
                @if($menu->image_path)
                    <img src="{{ asset('storage/'.$menu->image_path) }}" alt="{{ $menu->name }}" loading="lazy" class="w-full h-44 object-contain bg-tr-sunken">
                @else
                    <div class="w-full h-44 grid place-items-center bg-tr-sunken text-tr-muted"><i class="fas fa-image text-3xl" aria-hidden="true"></i></div>
                @endif
                <div class="p-4 flex-1 flex flex-col gap-2">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="font-bold truncate m-0">{{ $menu->name }}</h2>
                        @if($menu->is_default)<x-royal.status tone="success" icon="fa-star" label="เมนูหลัก" />@endif
                    </div>
                    <p class="tr-hint m-0"><i class="fas fa-comment" aria-hidden="true"></i> {{ $menu->chat_bar_text }}</p>
                    <div class="flex flex-wrap gap-2 mt-auto pt-2">
                        @unless($menu->is_default)
                            <form method="POST" action="{{ route('admin.line-bot.rich-menu.set-default', $menu->id) }}" data-once>
                                @csrf
                                <button type="submit" class="tr-btn tr-btn-sm"><i class="fas fa-star" aria-hidden="true"></i> ตั้งเป็นเมนูหลัก</button>
                            </form>
                        @endunless
                        <a href="{{ route('admin.line-bot.rich-menu.edit', $menu->id) }}" class="tr-btn tr-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> แก้ไข</a>
                        <form method="POST" action="{{ route('admin.line-bot.rich-menu.destroy', $menu->id) }}" class="ml-auto"
                              data-confirm="ลบ Rich Menu “{{ $menu->name }}” ใช่หรือไม่?" data-confirm-tone="danger" data-confirm-ok="ลบ">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="tr-btn tr-btn-sm tr-btn-danger-outline"><i class="fas fa-trash" aria-hidden="true"></i> ลบ</button>
                        </form>
                    </div>
                </div>
            </article>
        @empty
            <x-royal.card class="md:col-span-2 xl:col-span-3">
                <x-royal.empty icon="fa-table-cells-large" title="ยังไม่มี Rich Menu" text="สร้างเมนูแรกของคุณ">
                    <a href="{{ route('admin.line-bot.rich-menu.create') }}" class="tr-btn tr-btn-primary"><i class="fas fa-plus" aria-hidden="true"></i> สร้าง Rich Menu</a>
                </x-royal.empty>
            </x-royal.card>
        @endforelse
    </div>
</div>
@endsection
