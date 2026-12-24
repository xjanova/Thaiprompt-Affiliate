<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\MarketingMaterial;
use App\Services\MarketingLibraryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * คลังเอกสารและคลิปในเมนู "เครื่องมือการตลาด"
 *
 * ทุกไฟล์ผ่าน controller นี้และตรวจสิทธิ์ใหม่ทุกครั้งที่โหลด (ไม่มีลิงก์ตรงไปที่ไฟล์)
 */
class MarketingLibraryController extends Controller
{
    public function __construct(private readonly MarketingLibraryService $library) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $audiences = $this->library->audiencesFor($user);
        [$clips, $files] = $this->library->visibleTo($user, $audiences)->partition(fn (MarketingMaterial $m) => $m->isClip());

        return view('user.marketing.library', [
            'isAdmin' => $this->library->isAdmin($user),
            'audienceLabels' => $this->library->audienceLabels($audiences),
            'files' => $files->values(),
            'clips' => $clips->values(),
            'fileCategories' => $this->usedCategories('file_categories', $files),
            'clipCategories' => $this->usedCategories('clip_categories', $clips),
            'channel' => config('marketing_library.channel'),
            'library' => $this->library,
        ]);
    }

    /** โหลดไฟล์ (?view=1 = เปิดดูในเบราว์เซอร์ เฉพาะ PDF และรูป) */
    public function file(Request $request, MarketingMaterial $material, string $key): BinaryFileResponse
    {
        $this->authorizeView($request, $material);

        return $this->library->fileResponse($material, $key, $request, $request->boolean('view'));
    }

    public function cover(Request $request, MarketingMaterial $material): BinaryFileResponse
    {
        $this->authorizeView($request, $material);

        return $this->library->coverResponse($material);
    }

    private function authorizeView(Request $request, MarketingMaterial $material): void
    {
        abort_unless($this->library->canSee($request->user(), $material), 403, 'เอกสารนี้ไม่อยู่ในสิทธิ์ของบัญชีคุณ');
    }

    /**
     * หมวดที่มีรายการให้เห็นจริง (ไม่โชว์ตัวกรองว่าง)
     *
     * @return array<string, string>
     */
    private function usedCategories(string $key, $items): array
    {
        return array_intersect_key(config("marketing_library.$key"), $items->pluck('category', 'category')->all());
    }
}
