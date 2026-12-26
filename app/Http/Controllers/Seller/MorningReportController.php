<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\FreshMarketSeller;
use App\Models\VendorStore;
use App\Services\Shop\ShopMorningReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * เจ้าของร้านเปิด/ปิดรายงานเช้าของตัวเอง (ใช้ร่วมกันทั้งร้าน e-commerce และร้านตลาดไทยพร้อม)
 */
class MorningReportController extends Controller
{
    public function update(Request $request, ShopMorningReport $reports): RedirectResponse
    {
        $enabled = (bool) $request->validate(['enabled' => 'required|boolean'])['enabled'];
        $userId = (int) $request->user()->id;

        abort_unless(
            VendorStore::currentQuery($userId)->exists() || FreshMarketSeller::where('user_id', $userId)->exists(),
            403
        );

        $reports->setEnabled($userId, $enabled);

        return back()->with('success', $enabled ? 'เปิดรายงานเช้าแล้ว จะเริ่มส่งเช้าวันถัดไป' : 'ปิดรายงานเช้าแล้ว');
    }
}
