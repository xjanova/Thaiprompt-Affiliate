<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Services\HallOfFame\HallOfFameService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 🏆 ทำเนียบคนเก่ง — หน้ารวมทุกด้าน และหน้า 50 อันดับของแต่ละด้าน
 */
class HallOfFameController extends Controller
{
    public function __construct(private readonly HallOfFameService $hall) {}

    /**
     * หน้ารวม: 3 อันดับแรกของทุกด้าน
     */
    public function index(Request $request): View
    {
        $boards = HallOfFameService::boards();
        $tops = $broken = [];
        foreach (array_keys($boards) as $board) {
            $rows = $this->attempt(fn () => $this->hall->top($board));
            $tops[$board] = $rows ?? [];
            if ($rows === null) {
                $broken[] = $board;
            }
        }

        // ด้านที่มีเจ้าของตำแหน่งแล้วขึ้นก่อน ลำดับเดิมในกลุ่มเดียวกันไม่เปลี่ยน
        uksort($boards, fn (string $a, string $b) => ($tops[$a] === []) <=> ($tops[$b] === []));

        // ด้านที่ตัวเองติด 50 อันดับแรก
        $mine = [];
        foreach ($tops as $board => $rows) {
            foreach ($rows as $row) {
                if ($row['user_id'] === (int) $request->user()->id) {
                    $mine[$board] = $row['position'];
                }
            }
        }

        return view('user.hall-of-fame.index', compact('boards', 'tops', 'mine', 'broken'));
    }

    /**
     * หน้า 50 อันดับของด้านหนึ่ง (?period=year|month|day&at=... ดู HallOfFamePeriod)
     */
    public function show(Request $request, string $board): View
    {
        $boards = HallOfFameService::boards();
        abort_unless(isset($boards[$board]), 404);

        $period = HallOfFameService::period($board, $request->query('period'), $request->query('at'));

        $result = $this->attempt(fn () => [
            'rows' => $this->hall->top($board, $period),
            'standing' => $this->hall->standing($request->user(), $board, $period),
        ]);

        return view('user.hall-of-fame.show', [
            'boards' => $boards,
            'board' => $board,
            'info' => $boards[$board],
            'period' => $period,
            'rows' => $result['rows'] ?? [],
            'standing' => $result['standing'] ?? null,
            'broken' => $result === null,
            'hiddenFromBoard' => in_array((int) $request->user()->id, HallOfFameService::hiddenUserIds(), true),
        ]);
    }

    /**
     * ด้านเดียวที่ดึงข้อมูลไม่ได้ต้องไม่ทำให้ทั้งหน้าล่ม: บันทึก error แล้วคืน null
     *
     * @template T
     *
     * @param  \Closure(): T  $load
     * @return T|null
     */
    private function attempt(\Closure $load): mixed
    {
        try {
            return $load();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }
}
