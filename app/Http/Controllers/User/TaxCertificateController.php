<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\TaxPayeeProfile;
use App\Models\WithholdingCertificate;
use App\Services\Tax\WithholdingCertificateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * ผู้รับเงิน (สมาชิก ร้านค้า ไรเดอร์): หนังสือรับรอง 50 ทวิ ของตัวเอง — เจ้าของสั่ง 2026-12-27
 */
class TaxCertificateController extends Controller
{
    public function __construct(private readonly WithholdingCertificateService $certificates) {}

    /**
     * รายการหนังสือรับรองตามปี + ฟอร์มข้อมูลผู้รับเงิน
     */
    public function index(Request $request): View
    {
        $user = $request->user();
        $years = WithholdingCertificate::where('user_id', $user->id)->selectRaw('DISTINCT YEAR(paid_on) as y')->orderByDesc('y')->pluck('y')->map(fn ($y) => (int) $y)->all();
        $year = in_array($request->integer('year'), $years, true) ? $request->integer('year') : ($years[0] ?? now()->year);
        $mine = WithholdingCertificate::where('user_id', $user->id)->whereYear('paid_on', $year)->where('status', '!=', WithholdingCertificate::CANCELLED);

        $kinds = $this->certificates->kindsFor($user);
        $saved = TaxPayeeProfile::where('user_id', $user->id)->pluck('kind')->all();

        return view('user.wallet.tax-certificates', [
            'certificates' => (clone $mine)->orderByDesc('paid_on')->orderByDesc('id')->paginate(20)->withQueryString(),
            'totals' => (clone $mine)->selectRaw('COALESCE(SUM(income_total), 0) as income, COALESCE(SUM(tax_total), 0) as tax, SUM(status = ?) as issued', [WithholdingCertificate::ISSUED])->first(),
            'years' => $years,
            'year' => $year,
            'forms' => collect($kinds)->mapWithKeys(fn (string $kind) => [$kind => $this->certificates->profileDefaults($user, $kind) + ['saved' => in_array($kind, $saved, true)]]),
        ]);
    }

    /**
     * บันทึกข้อมูลผู้รับเงิน
     */
    public function saveProfile(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'kind' => ['required', Rule::in($this->certificates->kindsFor($user))],
            'name' => ['required', 'string', 'max:255'],
            'tax_id' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'kind.*' => 'ประเภทผู้รับเงินไม่ถูกต้อง',
            'name.required' => 'กรุณากรอกชื่อ',
            'tax_id.required' => 'กรุณากรอกเลขประจำตัวผู้เสียภาษี 13 หลัก',
            'address.required' => 'กรุณากรอกที่อยู่',
            'address.min' => 'กรุณากรอกที่อยู่ให้ครบ บ้านเลขที่ ตำบล อำเภอ จังหวัด รหัสไปรษณีย์',
            'address.max' => 'ที่อยู่ต้องไม่เกิน 500 ตัวอักษร',
        ]);

        try {
            $issued = $this->certificates->saveProfile($user, $data['kind'], $data);
        } catch (RuntimeException $e) {
            return back()->withInput()->withErrors(['tax_id' => $e->getMessage()]);
        }

        return redirect()->route('user.wallet.tax-certificates.index')
            ->with('success', 'บันทึกข้อมูลแล้ว'.($issued > 0 ? ' ออกหนังสือรับรองให้ '.$issued.' ใบ' : ' ใช้กับหนังสือรับรองใบต่อไปอัตโนมัติ'));
    }

    /**
     * เอกสารสำหรับพิมพ์
     */
    public function show(Request $request, int $certificate): View
    {
        return view('tax.withholding-certificate', [
            'certificate' => WithholdingCertificate::where('user_id', $request->user()->id)->where('status', WithholdingCertificate::ISSUED)->findOrFail($certificate),
            'backUrl' => route('user.wallet.tax-certificates.index'),
        ]);
    }

    /**
     * ใบสรุปทั้งปี (เฉพาะใบที่ออกแล้ว)
     */
    public function year(Request $request, int $year): View
    {
        $certificates = WithholdingCertificate::where('user_id', $request->user()->id)->where('status', WithholdingCertificate::ISSUED)
            ->whereYear('paid_on', $year)->orderBy('paid_on')->orderBy('id')->get();
        abort_if($certificates->isEmpty(), 404);

        return view('tax.withholding-year', compact('certificates', 'year') + ['backUrl' => route('user.wallet.tax-certificates.index', ['year' => $year])]);
    }
}
