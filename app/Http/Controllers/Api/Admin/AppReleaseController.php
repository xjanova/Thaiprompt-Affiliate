<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdminApp\Release\AdminAppReleaseStore;
use App\Services\AdminApp\Release\GithubActionsIdentity;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * 📲 Admin Mobile API: รุ่นล่าสุดของแอปแอดมิน + รับไฟล์รุ่นใหม่จาก GitHub Actions (docs/ADMIN_APP_API.md หัวข้อ 13)
 */
class AppReleaseController extends Controller
{
    public function __construct(private readonly AdminAppReleaseStore $store) {}

    /** GET /api/admin/app/update — แอปเทียบรุ่นเองแล้วเลือกไฟล์ตามเครื่อง */
    public function latest(): JsonResponse
    {
        $latest = $this->store->latest();

        return response()->json(['success' => true, 'data' => [
            'latest' => $latest === null ? null : $latest + ['page_url' => route('admin.mobile-pair.index').'#app-download'],
        ]])->header('Cache-Control', 'no-store, private');
    }

    /** PUT /api/admin/app/releases/{build}/files/{abi} — body = ไฟล์ APK ดิบ · header X-Apk-Sha256 */
    public function upload(Request $request, GithubActionsIdentity $identity, int $build, string $abi): JsonResponse
    {
        return $this->fromGithub($request, $identity, function () use ($request, $build, $abi) {
            $sha = (string) $request->header('X-Apk-Sha256');
            if (! preg_match('/^[0-9a-f]{64}$/i', $sha)) {
                throw new RuntimeException('ต้องส่ง X-Apk-Sha256');
            }

            return ['build' => $build, 'abi' => $abi, 'size' => $this->store->stage($build, $abi, $request->getContent(true), $sha)];
        });
    }

    /** POST /api/admin/app/releases/{build}/publish — {version, files: {abi: sha256}, notes: []} */
    public function publish(Request $request, GithubActionsIdentity $identity, int $build): JsonResponse
    {
        return $this->fromGithub($request, $identity, function (array $claims) use ($request, $build) {
            $in = $request->validate([
                'version' => ['required', 'string', 'regex:/^\d{1,3}\.\d{1,3}\.\d{1,3}$/'],
                'files' => ['required', 'array:'.implode(',', AdminAppReleaseStore::ABIS)],
                'files.*' => ['required', 'string', 'regex:/^[0-9a-fA-F]{64}$/'],
                'notes' => ['nullable', 'array', 'max:20'],
                'notes.*' => ['string', 'max:500'],
            ]);
            // กันสอง job เปิดรุ่นพร้อมกัน
            $latest = Cache::lock('admin_app:publish', 120)->block(30, fn () => $this->store->publish($build, $in['version'], $in['files'], $in['notes'] ?? []));
            Log::info('📲 เปิดให้โหลดแอปแอดมินรุ่นใหม่', ['version' => $latest['version'], 'build' => $latest['build'], 'run_id' => $claims['run_id'] ?? null]);

            // ไม่ส่งลิงก์ไฟล์กลับ — log ของ workflow ไม่ควรมีลิงก์โหลด
            return ['version' => $latest['version'], 'build' => $latest['build'], 'files' => array_column($latest['files'], 'abi')];
        });
    }

    /** ตรวจใบรับรองก่อนแตะไฟล์ · ใบรับรองไม่ผ่าน = 401 (ไม่บอกคนยิงว่าผิดตรงไหน) · ไฟล์ไม่ผ่าน = 422 */
    private function fromGithub(Request $request, GithubActionsIdentity $identity, Closure $run): JsonResponse
    {
        try {
            $claims = $identity->verify($request->bearerToken());
        } catch (\Throwable $e) {
            Log::warning('ปฏิเสธการส่งแอปแอดมิน', ['reason' => $e->getMessage()]);

            return response()->json(['success' => false, 'message' => 'ยืนยันตัวตนไม่ผ่าน', 'error_code' => 'IDENTITY_REJECTED'], 401);
        }

        try {
            return response()->json(['success' => true, 'data' => $run($claims)]);
        } catch (RuntimeException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'error_code' => 'RELEASE_REJECTED'], 422);
        }
    }
}
