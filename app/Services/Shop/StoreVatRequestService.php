<?php

namespace App\Services\Shop;

use App\Models\AccountingActivityLog;
use App\Models\StoreVatRequest;
use App\Models\User;
use App\Models\VendorStore;
use App\Services\Kyc\KycDocumentStorage;
use App\Services\NotificationService;
use App\Services\WebPService;
use App\Support\Tax\ThaiTaxId;
use Exception;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * 🧾 สถานะจดทะเบียน VAT ของร้าน (เจ้าของสั่ง 2026-12-25): ร้านเปิดเองไม่ได้ ต้องให้แอดมินตรวจ
 *
 * ร้านจด VAT ไม่โดนหัก 3% ตอนถอน จึงมีแรงจูงใจให้แจ้งเท็จ:
 * 1. ร้านส่งเลข 13 หลัก + ชื่อตามทะเบียน + รูป ภ.พ.20 (submit) → ระหว่างรอยังหัก 3% ตามเดิม
 * 2. ระบบตรวจเลขตรวจสอบ และเลขซ้ำกับร้าน VAT ของเจ้าของคนอื่น
 * 3. แอดมินเทียบกับทะเบียนกรมสรรพากร แล้วอนุมัติ/ไม่ผ่าน
 * 4. อนุมัติแล้วสถานะและเลขถูกล็อก แก้ได้เฉพาะแอดมิน (Admin\VendorStoreController)
 */
class StoreVatRequestService
{
    /** หน้าค้นหาผู้ประกอบการ VAT ของกรมสรรพากร */
    public const REGISTRY_URL = 'https://vsreg.rd.go.th/VATINFOWSWeb/jsp/V001.jsp';

    /** โฟลเดอร์ย่อยในโฟลเดอร์ KYC ของผู้ใช้ (private + ลบตามบัญชี) */
    private const SUBDIR = 'vat';

    public const DOCUMENT_RULES = ['file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'];

    public const LOCKED_MESSAGE = 'สถานะ VAT และเลขผู้เสียภาษีของร้านที่ยืนยันแล้ว แก้ได้เฉพาะแอดมิน กรุณาติดต่อทีมงาน';

    public const REQUEST_FIRST_MESSAGE = 'ร้านเปิด VAT เองไม่ได้ กรุณาส่งคำขอพร้อมรูป ภ.พ.20 ที่หน้าตั้งค่าร้านบนเว็บ';

    public function __construct(private KycDocumentStorage $documents) {}

    /**
     * สถานะที่ร้านเห็น
     *
     * @return array{status: 'approved'|'pending'|'rejected'|'none', request: ?StoreVatRequest}
     */
    public function stateFor(VendorStore $store): array
    {
        if ($store->vat_registered) {
            return ['status' => 'approved', 'request' => null];
        }

        $latest = StoreVatRequest::where('store_id', $store->id)->latest('id')->first();

        // คำขอที่เคยอนุมัติแต่ตอนนี้ร้านไม่ได้จด = แอดมินปิดสถานะแล้ว → ส่งคำขอใหม่ได้
        return $latest === null || $latest->status === StoreVatRequest::STATUS_APPROVED
            ? ['status' => 'none', 'request' => null]
            : ['status' => $latest->status, 'request' => $latest];
    }

    /**
     * ร้านแก้สถานะ VAT / เลขผู้เสียภาษีเองได้ไหม (ใช้ทั้งเว็บและแอป) — null = ผ่าน
     *
     * ส่งค่าเดิมกลับมา (ฟอร์มหรือแอปรุ่นเก่า) ไม่ถือว่าแก้
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function sellerEditErrors(VendorStore $store, array $data): array
    {
        $registered = (bool) $store->vat_registered;
        $errors = [];

        if (array_key_exists('vat_registered', $data) && (bool) $data['vat_registered'] !== $registered) {
            $errors['vat_registered'] = $registered ? self::LOCKED_MESSAGE : self::REQUEST_FIRST_MESSAGE;
        }
        if ($registered && array_key_exists('tax_id', $data)
            && ThaiTaxId::normalize((string) $data['tax_id']) !== ThaiTaxId::normalize($store->tax_id)) {
            $errors['tax_id'] = self::LOCKED_MESSAGE;
        }

        return $errors;
    }

    /**
     * ร้านส่งคำขอ
     *
     * @throws Exception ข้อความภาษาไทยพร้อมแสดงร้าน
     */
    public function submit(VendorStore $store, User $seller, string $taxId, string $registeredName, UploadedFile $document): StoreVatRequest
    {
        $taxId = ThaiTaxId::normalize($taxId);
        if (! ThaiTaxId::isValid($taxId)) {
            throw new Exception(ThaiTaxId::INVALID_MESSAGE);
        }
        $this->assertCanSubmit($store, $taxId);

        $path = $this->storeDocument((int) $seller->id, $document);

        try {
            return DB::transaction(function () use ($store, $seller, $taxId, $registeredName, $path) {
                // ล็อกแถวร้าน กันกดส่งซ้ำพร้อมกันได้คำขอสองใบ
                $locked = VendorStore::whereKey($store->id)->lockForUpdate()->firstOrFail();
                $this->assertCanSubmit($locked, $taxId);

                return StoreVatRequest::create([
                    'store_id' => $locked->id,
                    'user_id' => $seller->id,
                    'tax_id' => $taxId,
                    'registered_name' => trim($registeredName),
                    'document_path' => $path,
                    'status' => StoreVatRequest::STATUS_PENDING,
                ]);
            });
        } catch (\Throwable $e) {
            $this->documents->delete($path);

            throw $e;
        }
    }

    /**
     * แอดมินอนุมัติ → เปิด VAT + ล็อกเลขผู้เสียภาษี (มีผลกับออเดอร์หลังจากนี้เท่านั้น)
     *
     * @throws Exception ข้อความภาษาไทยพร้อมแสดงแอดมิน
     */
    public function approve(StoreVatRequest $request, User $admin, ?string $ip = null): StoreVatRequest
    {
        $approved = DB::transaction(function () use ($request, $admin, $ip) {
            $locked = $this->lockPending($request, $admin);
            $store = VendorStore::whereKey($locked->store_id)->lockForUpdate()->first();
            if (! $store) {
                throw new Exception('ไม่พบร้านของคำขอนี้ หรือร้านถูกลบแล้ว');
            }
            if ($this->registeredElsewhere($locked->tax_id, (int) $store->user_id)) {
                throw new Exception('เลขผู้เสียภาษีนี้เปิด VAT อยู่กับร้านของเจ้าของคนอื่นแล้ว อนุมัติไม่ได้');
            }

            $old = ['vat_registered' => (bool) $store->vat_registered, 'tax_id' => $store->tax_id];
            $store->update(['vat_registered' => true, 'tax_id' => $locked->tax_id]);
            $locked->update(['status' => StoreVatRequest::STATUS_APPROVED, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);

            // ประวัติอยู่ใน transaction เดียวกัน: เปิด VAT โดยไม่มีหลักฐานว่าใครอนุมัติไม่ได้
            AccountingActivityLog::create([
                'user_id' => $admin->id,
                'loggable_type' => VendorStore::class,
                'loggable_id' => $store->id,
                'action' => 'store.vat_registered_changed',
                'description' => 'อนุมัติคำขอจดทะเบียน VAT #'.$locked->id.' (เทียบทะเบียนกรมสรรพากรแล้ว)',
                'old_values' => $old,
                'new_values' => ['vat_registered' => true, 'tax_id' => $locked->tax_id, 'registered_name' => $locked->registered_name],
                'ip_address' => $ip,
            ]);

            return $locked;
        });

        $this->notifySeller($approved, 'ยืนยันร้านจดทะเบียน VAT แล้ว', 'ออเดอร์ใหม่หลังจากนี้คิดราคาแบบร้านจด VAT และไม่หัก 3% ตอนถอน · เงินจากออเดอร์ก่อนหน้านี้ยังหักตามเดิม');

        return $approved;
    }

    /**
     * แอดมินไม่อนุมัติ (ร้านเห็นเหตุผลและส่งใหม่ได้)
     *
     * @throws Exception ข้อความภาษาไทยพร้อมแสดงแอดมิน
     */
    public function reject(StoreVatRequest $request, User $admin, string $reason): StoreVatRequest
    {
        $rejected = DB::transaction(function () use ($request, $admin, $reason) {
            $locked = $this->lockPending($request, $admin);
            $locked->update([
                'status' => StoreVatRequest::STATUS_REJECTED,
                'reject_reason' => mb_substr(trim($reason), 0, 500),
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ]);

            return $locked;
        });

        $this->notifySeller($rejected, 'คำขอจดทะเบียน VAT ไม่ผ่าน', $rejected->reject_reason.' — แก้ไขแล้วส่งคำขอใหม่ได้ที่หน้าตั้งค่าร้าน');

        return $rejected;
    }

    /**
     * ร้านของเจ้าของคนอื่นที่ใช้เลขเดียวกัน (ทั้งที่จดแล้ว และแค่กรอกเลขไว้) — ให้แอดมินเห็นก่อนตัดสิน
     *
     * @return Collection<int, VendorStore>
     */
    public function sameTaxIdStores(StoreVatRequest $request): Collection
    {
        return $this->storesWithTaxId($request->tax_id)
            ->where('user_id', '!=', $request->user_id)
            ->limit(5)
            ->get(['id', 'store_name', 'vat_registered', 'user_id']);
    }

    /**
     * ส่งรูป ภ.พ.20 — ผู้เรียกต้องตรวจสิทธิ์ก่อนเสมอ
     */
    public function documentResponse(StoreVatRequest $request): Response
    {
        $path = $request->document_path;
        if (! $this->documents->isPrivatePath($path) || ! Storage::disk(KycDocumentStorage::DISK)->exists($path)) {
            abort(404);
        }

        return Storage::disk(KycDocumentStorage::DISK)->response($path, 'vat-'.$request->id.'.'.(pathinfo($path, PATHINFO_EXTENSION) ?: 'jpg'), [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ], 'inline');
    }

    /**
     * @throws Exception
     */
    private function assertCanSubmit(VendorStore $store, string $taxId): void
    {
        if ($store->vat_registered) {
            throw new Exception('ร้านนี้ยืนยันการจดทะเบียน VAT แล้ว');
        }
        if (StoreVatRequest::where('store_id', $store->id)->pending()->exists()) {
            throw new Exception('มีคำขอที่รอแอดมินตรวจอยู่แล้ว');
        }
        if ($this->registeredElsewhere($taxId, (int) $store->user_id)) {
            throw new Exception('เลขผู้เสียภาษีนี้ถูกใช้กับร้านอื่นแล้ว กรุณาตรวจเลขอีกครั้งหรือติดต่อทีมงาน');
        }
    }

    private function registeredElsewhere(string $taxId, int $ownerId): bool
    {
        return $this->storesWithTaxId($taxId)->where('vat_registered', true)->where('user_id', '!=', $ownerId)->exists();
    }

    /** ร้านเก่าอาจเก็บเลขแบบมีขีด/เว้นวรรค */
    private function storesWithTaxId(string $taxId): \Illuminate\Database\Eloquent\Builder
    {
        return VendorStore::query()->whereRaw("REPLACE(REPLACE(tax_id, '-', ''), ' ', '') = ?", [$taxId]);
    }

    /**
     * @throws Exception
     */
    private function lockPending(StoreVatRequest $request, User $admin): StoreVatRequest
    {
        $locked = StoreVatRequest::whereKey($request->id)->lockForUpdate()->first();
        if (! $locked || $locked->status !== StoreVatRequest::STATUS_PENDING) {
            throw new Exception('คำขอนี้ถูกตรวจไปแล้ว');
        }
        if ((int) $locked->user_id === (int) $admin->id) {
            throw new Exception('ตรวจคำขอของร้านตัวเองไม่ได้ ให้แอดมินคนอื่นตรวจ');
        }

        return $locked;
    }

    /** แปลงเป็น WebP ชื่อสุ่ม (ล้าง EXIF/พิกัด) · แปลงไม่ได้ค่อยเก็บไฟล์เดิม */
    private function storeDocument(int $userId, UploadedFile $file): string
    {
        $directory = $this->documents->directoryFor($userId).'/'.self::SUBDIR;

        try {
            return (new WebPService)->convertAndStore($file, $directory, 85, true, KycDocumentStorage::DISK)['path'];
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::info('Store VAT document: webp conversion failed, storing original', ['error' => class_basename($e)]);
        }

        $path = $file->store($directory, KycDocumentStorage::DISK);
        if (! is_string($path) || $path === '') {
            throw new Exception('บันทึกรูป ภ.พ.20 ไม่สำเร็จ กรุณาลองใหม่อีกครั้ง');
        }

        return $path;
    }

    /** แจ้งในกล่องแจ้งเตือนเท่านั้น (ไม่ push LINE) — แจ้งไม่ได้ไม่ทำให้การตรวจล้ม */
    private function notifySeller(StoreVatRequest $request, string $title, string $message): void
    {
        try {
            if ($seller = $request->user()->first()) {
                app(NotificationService::class)->create($seller, 'shop', $title, $message, ['store_vat_request_id' => (int) $request->id], '/seller/store/settings#tax');
            }
        } catch (\Throwable $e) {
            Log::warning('Store VAT request: notify seller failed', ['request_id' => $request->id, 'error' => $e->getMessage()]);
        }
    }
}
