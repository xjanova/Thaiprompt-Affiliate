<?php

namespace App\Http\Controllers\Chatbot;

use App\Http\Controllers\Controller;
use App\Models\AiBotProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * ตลาดบอทบนเว็บ — ทุก route อยู่หลัง middleware bot.package (เฉพาะคนที่มีแพ็กเกจที่รวมบอท)
 *
 * หน้ารายละเอียด หน้าการเช่า และหน้ารายได้ ใช้หน้าที่มีอยู่แล้วของระบบเช่า
 * (marketplace.show, my-rentals.index, owner-dashboard.earnings) ไม่ทำหน้าซ้ำอีกชุด
 */
class MarketplaceWebController extends Controller
{
    /**
     * หน้า Marketplace - ดูบอททั้งหมดที่ให้เช่า
     */
    public function index(Request $request)
    {
        // ค่าจาก URL อาจเป็น array (?search[]=x) — ถือว่าไม่ได้ค้นหา
        $search = is_string($request->input('search')) ? trim($request->input('search')) : '';
        $sortBy = $request->input('sort_by');

        $query = AiBotProfile::public()
            ->rentable()
            ->with(['owner', 'provider', 'model'])
            ->withCount('activeRentals');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('display_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        // รับเฉพาะแบบเรียงที่รู้จัก ค่าอื่นจาก URL = เรียงตามใหม่ล่าสุด (เดิมส่งชื่อคอลัมน์มั่วแล้วหน้า 500)
        match ($sortBy) {
            'popular' => $query->orderByDesc('active_rentals_count'),
            'price' => $query->orderBy('rental_price_per_month'),
            default => $query->latest(),
        };

        $bots = $query->orderByDesc('id')->paginate(12)->withQueryString();

        return view('chatbot.marketplace.index', compact('bots', 'search', 'sortBy'));
    }

    /**
     * รายละเอียดบอทใน Marketplace
     */
    public function show($id): RedirectResponse
    {
        $bot = AiBotProfile::public()->rentable()->findOrFail($id);

        return redirect()->route('marketplace.show', $bot->id);
    }

    /**
     * บอทที่ฉันเช่า
     */
    public function myRentals(): RedirectResponse
    {
        return redirect()->route('my-rentals.index');
    }

    /**
     * รายได้จากการให้เช่าบอท
     */
    public function myEarnings(): RedirectResponse
    {
        return redirect()->route('owner-dashboard.earnings');
    }
}
