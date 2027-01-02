<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use App\Services\Shop\HomeProductRanker;
use App\Support\HomeRankSettings;
use App\Support\ThaiProvinces;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * ดูการทำงานของสินค้าแนะนำหน้าแรก: แต่ละชิ้นได้คะแนนจากด้านไหน มีคนเห็น/กดเท่าไร และปรับน้ำหนัก
 */
class HomeRankController extends Controller
{
    /** จำนวนแถวในตารางอันดับ */
    private const ROWS = 30;

    /** ช่วงที่ใช้ดูผล (วัน) */
    private const DAYS = 14;

    public function index(Request $request, HomeProductRanker $ranker): View
    {
        $memberText = is_string($request->query('member')) ? trim(mb_substr($request->query('member'), 0, 100)) : '';
        $member = match (true) {
            $memberText === '' => null,
            ctype_digit($memberText) => User::find((int) $memberText),
            default => User::where('email', $memberText)->first(),
        };
        $province = is_string($request->query('province')) ? $request->query('province') : '';
        $coords = ThaiProvinces::coords($province);

        $pool = $ranker->pool();
        $result = $ranker->rank($member, null, $coords ? [$coords['lat'], $coords['lon']] : null);
        $rows = array_slice($result['items'], 0, self::ROWS);

        $from = now()->subDays(self::DAYS - 1)->toDateString();
        $days = DB::table('home_rank_stats')->where('day', '>=', $from)
            ->groupBy('day')->orderByDesc('day')
            ->get(['day', DB::raw('SUM(views) as views'), DB::raw('SUM(clicks) as clicks')]);
        $perProduct = DB::table('home_rank_stats')->where('day', '>=', $from)
            ->whereIn('product_id', array_column($rows, 'id'))
            ->groupBy('product_id')
            ->get(['product_id', DB::raw('SUM(views) as views'), DB::raw('SUM(clicks) as clicks')])->keyBy('product_id');

        $items = collect($pool['items']);

        return view('admin.storefront.home-rank', [
            'pageTitle' => 'สินค้าแนะนำหน้าแรก',
            'set' => HomeRankSettings::all(),
            'rows' => $rows,
            'products' => Product::with('category:id,name')->whereIn('id', array_column($rows, 'id'))->get(['id', 'name', 'slug', 'price', 'category_id'])->keyBy('id'),
            'located' => $result['located'],
            'interests' => $this->categoryNames($result['interests']),
            'memberText' => $memberText,
            'member' => $member,
            'province' => $coords ? $province : '',
            'provinces' => ThaiProvinces::all(),
            'days' => $days,
            'perProduct' => $perProduct,
            'rangeDays' => self::DAYS,
            'builtAt' => Carbon::parse($pool['at']),
            'facts' => [
                'total' => $items->count(),
                'bought' => $items->where('buyers', '>', 0)->count(),
                'viewed' => $items->where('viewers', '>', 0)->count(),
                'reviewed' => $items->where('review_count', '>', 0)->count(),
                'placed' => $items->whereNotNull('lat')->count(),
            ],
        ]);
    }

    public function update(Request $request, HomeProductRanker $ranker): RedirectResponse
    {
        $rules = ['enabled' => 'required|boolean'];
        foreach (HomeRankSettings::LIMITS as $key => [, $min, $max]) {
            $rules[$key] = "required|integer|min:{$min}|max:{$max}";
        }
        $data = $request->validate($rules, [], array_map(fn (array $s) => 'น้ำหนัก'.$s[0], HomeRankSettings::SIGNALS) + [
            'window_days' => 'ช่วงที่นับความฮิต', 'near_km' => 'ระยะที่ถือว่าใกล้', 'per_shop' => 'จำนวนต่อร้าน',
            'new_slots' => 'ที่ว่างของสินค้าใหม่', 'new_days' => 'อายุสินค้าใหม่',
        ]);

        // ใกล้ลูกค้า/ตรงความต้องการใช้ไม่ได้กับทุกคน ต้องมีด้านที่ใช้กับผู้เยี่ยมชมใหม่ได้อย่างน้อยหนึ่งด้าน
        if ($data['popular'] + $data['rating'] + $data['reviews'] < 1) {
            return back()->withInput()->withErrors(['popular' => 'ความฮิต คะแนน และจำนวนรีวิว เป็นศูนย์พร้อมกันไม่ได้ ผู้เยี่ยมชมใหม่จะไม่มีอะไรให้จัดอันดับ']);
        }

        HomeRankSettings::save($data);
        $ranker->forget();

        return redirect()->route('admin.storefront.home-rank.index')->with('success', $data['enabled'] ? 'บันทึกแล้ว หน้าแรกใช้อันดับใหม่ทันที' : 'บันทึกแล้ว หน้าแรกกลับไปเรียงตามยอดขาย');
    }

    public function refresh(HomeProductRanker $ranker): RedirectResponse
    {
        $ranker->forget();
        $ranker->pool();

        return back()->with('success', 'คำนวณคะแนนใหม่แล้ว');
    }

    /**
     * @param  array<int, float>  $interests
     * @return array<string, float>
     */
    private function categoryNames(array $interests): array
    {
        arsort($interests);
        $top = array_slice($interests, 0, 6, true);
        $names = DB::table('product_categories')->whereIn('id', array_keys($top))->pluck('name', 'id');
        $out = [];
        foreach ($top as $id => $value) {
            $out[$names[$id] ?? 'หมวด '.$id] = $value;
        }

        return $out;
    }
}
