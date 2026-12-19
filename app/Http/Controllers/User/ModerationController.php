<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\PartyReport;
use App\Services\Moderation\PartyBlockService;
use App\Services\Moderation\PartyCatalog;
use App\Services\Moderation\PartyResolver;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * หน้า "รายชื่อที่บล็อก & รายงานของฉัน" (user.moderation.index)
 *
 * ปุ่มปลดบล็อกเรียก JSON endpoint user.moderation.blocks.destroy (PartyActionController)
 */
class ModerationController extends Controller
{
    public function __construct(
        private readonly PartyBlockService $blocks,
        private readonly PartyResolver $resolver,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $myReports = PartyReport::where('reporter_user_id', $user->id)->latest('id')->limit(50)->get();
        $names = [];
        foreach ($myReports->groupBy('target_role') as $role => $group) {
            $names[$role] = $this->resolver->displayNames($group->pluck('target_user_id')->all(), (string) $role);
        }

        // รายงานที่ฉันโดน — เห็นหัวข้อ/สถานะ ไม่เห็นผู้รายงาน
        $againstMe = PartyReport::where('target_user_id', $user->id)
            ->whereIn('status', PartyCatalog::COUNTED_STATUSES)
            ->latest('id')
            ->limit(50)
            ->get();

        return view('user.moderation.index', [
            'blocks' => $this->blocks->listFor($user),
            'myReports' => $myReports,
            'targetNames' => $names,
            'againstMe' => $againstMe,
            'pageTitle' => 'รายชื่อที่บล็อก & รายงาน',
        ]);
    }
}
