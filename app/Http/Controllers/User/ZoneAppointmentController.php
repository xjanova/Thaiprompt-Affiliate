<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\ZoneManagerAppointment;
use App\Services\ZoneAppointmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * ออกหนังสือแต่งตั้งผู้จัดการเขต + ใบประกาศ (เจ้าของสั่ง 2026-12-18)
 *
 * สิทธิ์: ไอดี CEO (gp_split.ceo_user_id) และซูเปอร์แอดมินเท่านั้น — เช็คที่ server ทุก action (ไม่ใช่แค่ซ่อนเมนู)
 * พิมพ์ได้สองแบบ: ออฟไลน์ (หน้าพิมพ์ A4 ในระบบ) และออนไลน์ (ลิงก์ใบประกาศอิเล็กทรอนิกส์บนเว็บหลัก)
 */
class ZoneAppointmentController extends Controller
{
    public function __construct(private readonly ZoneAppointmentService $service) {}

    /**
     * ปฏิเสธผู้ที่ไม่ใช่ CEO / ซูเปอร์แอดมิน
     */
    private function authorizeManage(Request $request): void
    {
        abort_unless($this->service->canManage($request->user()), 403, 'เฉพาะ CEO และผู้ดูแลระบบสูงสุดเท่านั้น');
    }

    /**
     * หน้ารวม: ผู้จัดการเขตที่แต่งตั้งได้ + หนังสือที่ออกแล้ว + ตั้งค่าผู้ลงนาม
     */
    public function index(Request $request)
    {
        $this->authorizeManage($request);

        $signer = $this->service->signer();

        return view('user.zone-appointments.index', [
            'candidates' => $this->service->candidates(),
            'appointments' => ZoneManagerAppointment::with('user:id,name')->latest('id')->paginate(20),
            'signer' => $signer,
            'signaturePreview' => $signer['signature_path']
                ? 'data:image/png;base64,'.base64_encode((string) Storage::disk(\App\Services\ZoneAppointmentService::DISK)->get($signer['signature_path']))
                : null,
            'defaultResponsibilities' => ZoneAppointmentService::defaultResponsibilities(),
            'ceoSet' => $this->service->ceoUserId() !== null,
        ]);
    }

    /**
     * ข้อมูลตั้งต้นของฟอร์มออกหนังสือ (ชื่อ + เขตปัจจุบัน) — เรียกเมื่อกดเลือกผู้จัดการเขต
     */
    public function prefill(Request $request, User $user)
    {
        $this->authorizeManage($request);

        $terr = $this->service->territoryFor((int) $user->id);

        return response()->json([
            'success' => true,
            'name' => (string) $user->name,
            'territory' => $terr['territory'],
            'amphoe_count' => $terr['count'],
        ]);
    }

    /**
     * บันทึกชื่อ ตำแหน่ง และลายเซ็นของผู้ลงนาม
     */
    public function saveSigner(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $request->validate([
            'signer_name' => ['required', 'string', 'max:150'],
            'signer_title' => ['required', 'string', 'max:150'],
            'signature_data' => ['nullable', 'string', 'max:3000000'],
            'signature_file' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ], [
            'signer_name.required' => 'กรุณากรอกชื่อผู้ลงนาม',
            'signer_title.required' => 'กรุณากรอกตำแหน่งผู้ลงนาม',
            'signature_file.image' => 'ไฟล์ลายเซ็นต้องเป็นรูปภาพ',
            'signature_file.max' => 'ไฟล์ลายเซ็นต้องไม่เกิน 2 MB',
        ]);

        $png = null;
        if ($request->hasFile('signature_file')) {
            $png = $this->toPng((string) file_get_contents($request->file('signature_file')->getRealPath()));
        } elseif ($request->filled('signature_data')) {
            // จากแผ่นเซ็นในหน้า: data:image/png;base64,...
            if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', (string) $request->input('signature_data'), $m)) {
                throw ValidationException::withMessages(['signature_data' => 'ลายเซ็นไม่ถูกต้อง กรุณาเซ็นใหม่']);
            }
            $png = $this->toPng((string) base64_decode($m[1], true));
        }

        if (($request->hasFile('signature_file') || $request->filled('signature_data')) && $png === null) {
            throw ValidationException::withMessages(['signature_data' => 'อ่านรูปลายเซ็นไม่ได้ กรุณาลองใหม่']);
        }

        $this->service->saveSigner($request->input('signer_name'), $request->input('signer_title'), $png);

        if ($request->boolean('clear_signature') && $png === null) {
            $this->service->clearSignature();
        }

        return back()->with('success', 'บันทึกข้อมูลผู้ลงนามแล้ว');
    }

    /**
     * ออกหนังสือแต่งตั้ง
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorizeManage($request);

        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'appointee_name' => ['required', 'string', 'max:150'],
            'position_title' => ['nullable', 'string', 'max:100'],
            'effective_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after:effective_date'],
            'responsibilities' => ['nullable', 'string', 'max:5000'],
        ], [
            'user_id.required' => 'กรุณาเลือกผู้จัดการเขต',
            'appointee_name.required' => 'กรุณากรอกชื่อ-นามสกุลผู้ได้รับแต่งตั้ง',
            'effective_date.required' => 'กรุณาระบุวันที่มีผล',
            'end_date.after' => 'วันสิ้นสุดต้องอยู่หลังวันที่มีผล',
        ]);

        $lines = preg_split('/\r\n|\r|\n/', (string) ($data['responsibilities'] ?? '')) ?: [];
        // ตัดเลขข้อที่ผู้ใช้พิมพ์นำหน้ามา (เช่น "1. ", "๒) ") — เอกสารใส่เลขข้อให้เอง
        $lines = array_map(fn ($l) => preg_replace('/^\s*[0-9๐-๙]+[\.\)]\s*/u', '', (string) $l), $lines);

        try {
            $appointment = $this->service->issue($request->user(), User::findOrFail($data['user_id']), [
                'appointee_name' => $data['appointee_name'],
                'position_title' => $data['position_title'] ?? null,
                'effective_date' => $data['effective_date'],
                'end_date' => $data['end_date'] ?? null,
                'responsibilities' => $lines,
            ]);
        } catch (\RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('user.zone-appointments.index')
            ->with('success', 'ออกหนังสือแต่งตั้งเลขที่ '.$appointment->appointment_no.' แล้ว')
            ->with('issued_id', $appointment->id);
    }

    /**
     * เพิกถอนหนังสือแต่งตั้ง
     */
    public function revoke(Request $request, ZoneManagerAppointment $appointment): RedirectResponse
    {
        $this->authorizeManage($request);

        $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ], ['reason.required' => 'กรุณาระบุเหตุผลการเพิกถอน']);

        $this->service->revoke($appointment, $request->user(), (string) $request->input('reason'));

        return back()->with('success', 'เพิกถอนหนังสือเลขที่ '.$appointment->appointment_no.' แล้ว');
    }

    /**
     * พิมพ์หนังสือแต่งตั้ง (A4 แนวตั้ง) — แบบออฟไลน์
     */
    public function printLetter(Request $request, ZoneManagerAppointment $appointment)
    {
        $this->authorizeManage($request);

        return view('zone-appointments.print', $this->printData($appointment, 'letter'));
    }

    /**
     * พิมพ์ใบประกาศ (A4 แนวนอน) — แบบออฟไลน์
     */
    public function printCertificate(Request $request, ZoneManagerAppointment $appointment)
    {
        $this->authorizeManage($request);

        return view('zone-appointments.print', $this->printData($appointment, 'certificate'));
    }

    /**
     * ข้อมูลที่หน้าพิมพ์ใช้ร่วมกัน
     *
     * @return array<string, mixed>
     */
    private function printData(ZoneManagerAppointment $appointment, string $type): array
    {
        $url = $appointment->publicUrl();

        return [
            'a' => $appointment,
            'type' => $type,
            'qr' => $this->service->qrSvg($url),
            'url' => $url,
            'signature' => $appointment->signatureDataUri(),
            'backUrl' => route('user.zone-appointments.index'),
        ];
    }

    /**
     * แปลงรูปเป็น PNG (เก็บความโปร่งใส) ย่อด้านยาวไม่เกิน 1200px · อ่านไม่ได้ = null
     */
    private function toPng(string $bytes): ?string
    {
        if ($bytes === '' || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $im = @imagecreatefromstring($bytes);
        if (! $im) {
            return null;
        }

        $w = imagesx($im);
        $h = imagesy($im);
        $scale = min(1, 1200 / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);

        ob_start();
        imagepng($out);
        $png = (string) ob_get_clean();
        imagedestroy($im);
        imagedestroy($out);

        return $png !== '' ? $png : null;
    }
}
