<?php

namespace App\Http\Middleware;

use App\Support\LeadershipPanel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * เปิดเฉพาะคนที่มีสิทธิ์ในแผงนั้น: leadership:ceo หรือ leadership:zone
 */
class EnsureLeadership
{
    public function handle(Request $request, Closure $next, string $area): Response
    {
        abort_unless(LeadershipPanel::allows($area, $request->user()), 403, $area === LeadershipPanel::CEO
            ? 'หน้านี้เปิดได้เฉพาะ CEO และผู้ดูแลระบบสูงสุด'
            : 'หน้านี้เปิดได้เฉพาะผู้จัดการเขต คนที่ดูแลเขตอยู่ และผู้ดูแลระบบสูงสุด');

        return $next($request);
    }
}
