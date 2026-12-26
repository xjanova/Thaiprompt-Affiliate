<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MarketingMaterial;
use App\Services\Classroom\YouTubeId;
use App\Services\MarketingLibraryService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * แอดมินจัดการคลังสื่อการตลาด: เพิ่ม/แก้/ลบเอกสารและคลิป และเลือกว่ากลุ่มไหนเห็นอะไร
 */
class MarketingLibraryController extends Controller
{
    /** จำนวนไฟล์สูงสุดต่อ 1 รายการ */
    private const MAX_FILES = 12;

    public function __construct(private readonly MarketingLibraryService $library) {}

    public function index(Request $request): View
    {
        $kind = $request->query('kind') === MarketingMaterial::KIND_CLIP ? MarketingMaterial::KIND_CLIP : MarketingMaterial::KIND_FILE;

        return view('admin.marketing-library.index', [
            'kind' => $kind,
            'items' => MarketingMaterial::where('kind', $kind)->ordered()->paginate(40)->withQueryString(),
            'counts' => MarketingMaterial::selectRaw('kind, COUNT(*) as total')->groupBy('kind')->pluck('total', 'kind'),
            'hidden' => MarketingMaterial::where('is_active', false)->count(),
            'downloads' => (int) MarketingMaterial::sum('download_count'),
            'library' => $this->library,
        ]);
    }

    public function create(Request $request): View
    {
        $kind = $request->query('kind') === MarketingMaterial::KIND_CLIP ? MarketingMaterial::KIND_CLIP : MarketingMaterial::KIND_FILE;

        return $this->form(new MarketingMaterial(['kind' => $kind, 'audiences' => [], 'is_active' => true, 'sort_order' => 0]));
    }

    public function edit(MarketingMaterial $material): View
    {
        return $this->form($material);
    }

    private function form(MarketingMaterial $material): View
    {
        return view('admin.marketing-library.form', [
            'material' => $material,
            'categories' => config('marketing_library.'.$material->kind.'_categories'),
            'audiences' => config('marketing_library.audiences'),
            'maxMb' => intdiv((int) config('marketing_library.max_upload_kb'), 1024),
            'maxFiles' => self::MAX_FILES,
            'channel' => config('marketing_library.channel'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $kind = $request->validate(['kind' => ['required', Rule::in([MarketingMaterial::KIND_FILE, MarketingMaterial::KIND_CLIP])]])['kind'];
        $material = new MarketingMaterial(['kind' => $kind]);
        $this->save($request, $material);

        return redirect()->route('admin.marketing-library.index', ['kind' => $kind])->with('success', 'เพิ่ม "'.$material->title.'" แล้ว');
    }

    public function update(Request $request, MarketingMaterial $material): RedirectResponse
    {
        $this->save($request, $material);

        return redirect()->route('admin.marketing-library.index', ['kind' => $material->kind])->with('success', 'บันทึก "'.$material->title.'" แล้ว');
    }

    public function toggle(MarketingMaterial $material): RedirectResponse
    {
        $material->update(['is_active' => ! $material->is_active]);

        return back()->with('success', $material->is_active ? 'เปิดให้สมาชิกเห็นแล้ว' : 'ซ่อนจากสมาชิกแล้ว');
    }

    public function destroy(MarketingMaterial $material): RedirectResponse
    {
        $paths = [...array_column($material->files ?? [], 'path'), $material->cover_path];
        // เก็บแถวไว้ (soft delete) ให้การนำเข้ารอบหน้าไม่เอากลับมา แต่ไฟล์ลบจริง
        $material->fill(['files' => [], 'cover_path' => null])->save();
        $material->delete();
        $this->library->deletePaths($paths);

        return redirect()->route('admin.marketing-library.index', ['kind' => $material->kind])->with('success', 'ลบ "'.$material->title.'" แล้ว');
    }

    /** ตรวจและบันทึก (ใช้ร่วมกันทั้งเพิ่มและแก้) */
    private function save(Request $request, MarketingMaterial $material): void
    {
        $data = $request->validate([
            'title' => [$material->isClip() ? 'nullable' : 'required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'category' => ['required', Rule::in(array_keys(config('marketing_library.'.$material->kind.'_categories')))],
            'audiences' => ['required', 'array', 'min:1'],
            'audiences.*' => ['string', Rule::in(array_keys(config('marketing_library.audiences')))],
            'sort_order' => ['nullable', 'integer', 'between:-9999,9999'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'title.required' => 'ใส่ชื่อเอกสาร',
            'category.*' => 'เลือกหมวด',
            'audiences.*' => 'เลือกอย่างน้อย 1 กลุ่มที่เห็นรายการนี้',
            'sort_order.*' => 'ลำดับต้องเป็นตัวเลข',
        ]);

        if (array_intersect($data['audiences'], MarketingLibraryService::blockedAudiences($data['category'])) !== []) {
            throw ValidationException::withMessages(['audiences' => 'หมวดนี้เป็นเอกสารภายใน ให้ได้เฉพาะคีย์แมนและผู้บริหาร ถ้าจะเปิดให้คนอื่น เปลี่ยนหมวดก่อน']);
        }

        $material->fill([
            'description' => $data['description'] ?? null,
            'category' => $data['category'],
            'audiences' => array_values(array_unique($data['audiences'])),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ]);

        $material->isClip()
            ? $this->saveClip($request, $material, $data['title'] ?? null)
            : $this->saveFiles($request, $material, $data['title']);
    }

    private function saveClip(Request $request, MarketingMaterial $material, ?string $title): void
    {
        $input = $request->validate([
            'youtube' => ['required', 'string', 'max:300'],
            'is_short' => ['nullable', 'boolean'],
        ], ['youtube.required' => 'วางลิงก์คลิป YouTube'])['youtube'];

        $id = YouTubeId::parse($input);
        if ($id === null) {
            throw ValidationException::withMessages(['youtube' => 'ลิงก์นี้ไม่ใช่คลิป YouTube']);
        }
        if (MarketingMaterial::where('youtube_id', $id)->when($material->exists, fn ($q) => $q->whereKeyNot($material->id))->exists()) {
            throw ValidationException::withMessages(['youtube' => 'คลิปนี้อยู่ในคลังแล้ว']);
        }

        // ถาม YouTube เฉพาะตอนเปลี่ยนคลิปหรือขอใช้ชื่อจาก YouTube แก้ชื่อ/สิทธิ์ของคลิปเดิมไม่ต้องรอ
        if ($id !== $material->youtube_id || blank($title)) {
            $check = $this->library->checkClip($id);
            if (! $check['ok']) {
                throw ValidationException::withMessages(['youtube' => $check['error']]);
            }
            if ($id !== $material->youtube_id) {
                $material->duration_seconds = null;
            }
            $title = $title ?: ($check['title'] ?? null);
        }
        if (blank($title ?? $material->title)) {
            throw ValidationException::withMessages(['title' => 'ใส่ชื่อคลิป']);
        }

        $material->title = mb_substr((string) ($title ?? $material->title), 0, 150);
        $material->youtube_id = $id;
        $material->is_short = $request->boolean('is_short');
        $material->slug ??= $this->library->uniqueSlug($material->title);
        // เคยลบคลิปนี้ไปแล้วเพิ่มใหม่: เอาแถวเก่าออกก่อน (รหัสคลิปห้ามซ้ำทั้งตาราง)
        MarketingMaterial::onlyTrashed()->where('youtube_id', $id)->forceDelete();
        $material->save();
    }

    private function saveFiles(Request $request, MarketingMaterial $material, string $title): void
    {
        $maxKb = (int) config('marketing_library.max_upload_kb');
        $input = $request->validate([
            'uploads' => ['nullable', 'array', 'max:'.self::MAX_FILES],
            'uploads.*' => ['file', 'max:'.$maxKb, $this->validType(array_keys(MarketingLibraryService::TYPES))],
            'cover' => ['nullable', 'file', 'max:10240', $this->validType(['jpg', 'jpeg', 'png', 'webp'])],
            'labels' => ['nullable', 'array'],
            'labels.*' => ['nullable', 'string', 'max:60'],
            'remove' => ['nullable', 'array'],
            'remove.*' => ['string', 'max:20'],
            'remove_cover' => ['nullable', 'boolean'],
        ], [
            'uploads.max' => 'เพิ่มได้ครั้งละไม่เกิน '.self::MAX_FILES.' ไฟล์',
            'uploads.*.max' => 'ไฟล์ใหญ่เกิน '.intdiv($maxKb, 1024).' MB',
            'uploads.*.uploaded' => 'อัปโหลดไม่สำเร็จ ไฟล์อาจใหญ่เกินไป',
            'cover.max' => 'รูปปกใหญ่เกิน 10 MB',
            'cover.uploaded' => 'อัปโหลดรูปปกไม่สำเร็จ',
        ]);

        $remove = $input['remove'] ?? [];
        $kept = $removed = [];
        foreach ($material->files ?? [] as $file) {
            if (in_array($file['key'], $remove, true)) {
                $removed[] = $file['path'];

                continue;
            }
            $label = trim((string) ($input['labels'][$file['key']] ?? ''));
            $kept[] = ['label' => $label !== '' ? $label : $file['label']] + $file;
        }

        /** @var array<int, UploadedFile> $uploads */
        $uploads = $request->file('uploads', []);
        if ($kept === [] && $uploads === []) {
            throw ValidationException::withMessages(['uploads' => 'ต้องมีอย่างน้อย 1 ไฟล์']);
        }
        if (count($kept) + count($uploads) > self::MAX_FILES) {
            throw ValidationException::withMessages(['uploads' => '1 รายการมีได้ไม่เกิน '.self::MAX_FILES.' ไฟล์']);
        }

        $material->title = $title;
        $material->slug ??= $this->library->uniqueSlug($title);

        $added = [];
        $oldCover = $material->cover_path;
        try {
            foreach ($uploads as $upload) {
                $name = pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME) ?: $title;
                $added[] = $this->library->storeFile(
                    $material->slug, $upload->getRealPath(), $upload->getClientOriginalExtension(), mb_substr($name, 0, 60), mb_substr($name, 0, 120)
                );
            }

            if ($request->hasFile('cover')) {
                $cover = $this->library->storeCover($material->slug, $request->file('cover')->getRealPath());
                if ($cover === null) {
                    throw ValidationException::withMessages(['cover' => 'เปิดรูปปกนี้ไม่ได้ หรือรูปใหญ่เกินไป']);
                }
                $material->fill(['cover_path' => $cover, 'cover_is_auto' => false]);
            } else {
                // ปกที่ระบบทำให้เองต้องเปลี่ยนตามไฟล์ ไม่งั้นการ์ดโชว์รูปเก่าแต่โหลดได้ไฟล์ใหม่
                $keepCover = $oldCover && ! $request->boolean('remove_cover') && ! ($material->cover_is_auto && $removed !== []);
                $image = $keepCover ? null : collect($uploads)->first(fn (UploadedFile $f) => str_starts_with((string) $f->getMimeType(), 'image/'));
                $cover = $image ? $this->library->storeCover($material->slug, $image->getRealPath()) : null;
                if ($cover) {
                    $material->fill(['cover_path' => $cover, 'cover_is_auto' => true]);
                } elseif (! $keepCover && ($kept === [] || $request->boolean('remove_cover'))) {
                    // ไฟล์เดิมหมดแล้วและไม่มีรูปใหม่ให้ใช้ → ไม่มีปก ดีกว่าโชว์ปกของฉบับเก่า
                    $material->cover_path = null;
                }
            }

            $material->files = [...$kept, ...$added];
            $material->save();
        } catch (\Throwable $e) {
            // บันทึกไม่สำเร็จ → เก็บกวาดไฟล์ที่เพิ่งอัป ของเดิมยังอยู่ครบ
            $this->library->deletePaths([...array_column($added, 'path'), $material->cover_path !== $oldCover ? $material->cover_path : null]);
            if ($e instanceof ValidationException) {
                throw $e;
            }
            report($e);

            throw ValidationException::withMessages(['uploads' => 'บันทึกไฟล์ไม่สำเร็จ ลองใหม่อีกครั้ง']);
        }

        $this->library->deletePaths([...$removed, $material->cover_path !== $oldCover ? $oldCover : null]);
    }

    /**
     * ตรวจนามสกุลและเนื้อไฟล์จริง (ตัวตรวจ mimes ของ Laravel อ่าน pptx บางไฟล์เป็น zip แล้วปฏิเสธ)
     *
     * @param  array<int, string>  $extensions
     */
    private function validType(array $extensions): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($extensions) {
            if (! $value instanceof UploadedFile || ! $value->isValid()) {
                return;
            }
            $ext = strtolower($value->getClientOriginalExtension());
            if (! in_array($ext, $extensions, true) || ! $this->library->contentMatches($value->getRealPath(), $ext)) {
                $fail('รับเฉพาะไฟล์ '.strtoupper(implode(', ', array_diff($extensions, ['jpeg']))).' ที่เปิดได้จริง');
            }
        };
    }
}
