<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    // 🗑️ (2026-09-25) SoftDeletes — ห้ามลบผู้ใช้ถาวร (FK ของออเดอร์/wallet/ledger/งานไรเดอร์
    //    ตั้ง ON DELETE CASCADE ไว้ ลบถาวร 1 คน = ประวัติการเงินของคู่ค้าหายตาม)
    //    การลบบัญชีทุกทางต้องผ่าน App\Services\AccountDeletionService (ปกปิด PII แล้วค่อย soft delete)
    //    งานล้างข้อมูลทดสอบ/รีเซ็ตระบบที่ตั้งใจลบถาวรจริง ต้องเรียก forceDelete() เอง
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /** บทบาทที่ถือว่าเป็นทีมงาน (ใช้ผ่าน isStaffAccount) */
    public const STAFF_ROLES = ['admin', 'super_admin', 'moderator'];

    /**
     * ฟิลด์ที่อนุญาตให้ mass assignment (ปลอดภัย)
     *
     * ⚠️ หมายเหตุ: ลบ sensitive fields ออกแล้วเพื่อป้องกัน privilege escalation
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'member_number',
        'profile_picture',
        // Referral system fields (Mobile App Registration)
        'referral_code',
        'sponsor_id',
        // ✅ ลบ 'role', 'role_id', 'is_super_admin', 'is_hotel_admin' ออกแล้ว
        'managed_hotel_id',
        // ✅ ลบ 'blocked_at' ออกแล้ว
        'current_rank_id',
        'rank_points',
        'rank_updated_at',
        // ✅ ลบ 'permissions' ออกแล้ว
        'preferred_language',
        'menu_theme_preference',
        'theme_settings',
        'arrow_x_mode',
        'game_preferences',
        // LINE OA fields
        'line_user_id',
        'line_display_name',
        'line_picture_url',
        'line_access_token',
        'line_linked_at',
        'line_verified',
        // Facebook OAuth fields
        'facebook_user_id',
        'facebook_psid',
        'facebook_email',
        'facebook_name',
        'facebook_picture_url',
        'facebook_verified',
        'facebook_linked_at',
        // Google OAuth fields (เข้าสู่ระบบด้วย Google)
        'google_id',
        'google_avatar',
        // Contact fields
        'phone',
        'phone_verified',
        'phone_verified_at',
        // Address fields
        'address',
        'city',
        'state',
        'postal_code',
        'country',
        // Profile/Bio fields (Mobile App)
        'bio',
        'bank_name',
        'bank_account',
        'bank_account_name',
        // Additional profile
        'date_of_birth',
        'gender',
        // ✅ ลบ 'kyc_status', 'kyc_verified_at' ออกแล้ว
        // Thai ID Card fields
        'id_card_number',
        'thai_first_name',
        'thai_last_name',
        'english_first_name',
        'english_last_name',
        'id_card_birth_date',
        'id_card_religion',
        'id_card_address',
        'id_card_issue_date',
        'id_card_expiry_date',
    ];

    /**
     * ฟิลด์ที่ป้องกันไม่ให้ mass assignment (Sensitive Fields)
     *
     * ⚠️ SECURITY: ฟิลด์เหล่านี้ต้องแก้ไขผ่านการตรวจสอบสิทธิ์เท่านั้น
     *
     * @var array<int, string>
     */
    protected $guarded = [
        'role',              // ป้องกัน role manipulation
        'role_id',           // ป้องกัน role manipulation
        'is_super_admin',    // ป้องกัน privilege escalation
        'is_hotel_admin',    // ป้องกัน privilege escalation
        'blocked_at',        // เฉพาะ admin เท่านั้น
        'blocked_reason',    // เฉพาะ admin เท่านั้น
        'blocked_by',        // เฉพาะ admin เท่านั้น
        'permissions',       // ป้องกัน permission bypass
        'kyc_status',        // เฉพาะ admin/system เท่านั้น
        'kyc_verified_at',   // เฉพาะ admin/system เท่านั้น
    ];

    /**
     * ฟิลด์ที่ซ่อนไม่ให้แสดงใน API response (Sensitive Data)
     *
     * ⚠️ SECURITY: เพิ่มฟิลด์ sensitive เพื่อป้องกัน data exposure
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'line_access_token',
        // ✅ เพิ่ม sensitive fields
        'permissions',           // ข้อมูลสิทธิ์ภายใน
        'id_card_number',        // เลขบัตรประชาชน (PII)
        'kyc_verified_at',       // ข้อมูล KYC ภายใน
        'blocked_at',            // ข้อมูล moderation ภายใน
        'blocked_reason',        // ข้อมูล moderation ภายใน
        'blocked_by',            // ข้อมูล moderation ภายใน
        'password_is_random',    // บอกใบ้ว่าบัญชีไหนยังไม่ตั้งรหัสผ่าน
        'profile_photo_private_path', // ไรเดอร์รอบ 2: path รูปถ่ายสดบน private disk (คนอื่นเห็นได้แค่ผ่าน ProfilePhotoService::urlFor)
    ];

    /**
     * Accessors ที่ต้องการรวมใน JSON/Array output
     *
     * ⭐ สำคัญ: avatar ต้องอยู่ใน appends เพื่อให้ Mobile App ได้รับข้อมูล
     *
     * @var array<int, string>
     */
    protected $appends = [
        'avatar',                // สำหรับ Mobile App compatibility
        'profile_picture_url',   // URL เต็มของรูปโปรไฟล์
    ];

    /**
     * Avatar accessor สำหรับ Mobile App compatibility
     * เป็น alias ของ profile_picture เพื่อให้ใช้งานกับ Mobile App ได้
     */
    public function getAvatarAttribute(): ?string
    {
        return $this->profile_picture;
    }

    /**
     * Avatar mutator สำหรับ Mobile App compatibility
     * เมื่อ set avatar จะ save ไปที่ profile_picture
     */
    public function setAvatarAttribute(?string $value): void
    {
        $this->attributes['profile_picture'] = $value;
    }

    /**
     * Get profile picture URL or default avatar
     * Priority: Uploaded picture > LINE picture > Default avatar
     */
    public function getProfilePictureUrlAttribute(): string
    {
        // Priority 1: รูปที่อัปโหลดเอง (พร้อม cache busting)
        // 🐛 (2026-10-31) เดิมเช็ค LINE ก่อน → สมาชิกที่ผูก LINE อัปโหลดรูปใหม่แล้วรูปไม่เปลี่ยน
        if ($this->profile_picture) {
            $path = $this->profile_picture;

            // บางบัญชีเก็บ URL เต็มไว้ใน profile_picture (สมัครด้วย LINE / Google / Facebook)
            // ไม่ใช่รูปที่อัปโหลดเอง → ใช้รูป LINE ล่าสุดก่อน (profile_picture เป็นสำเนารูป LINE ตอนสมัคร
            // ซึ่งไม่ถูกอัปเดตตอนล็อกอินครั้งหลัง) ถ้าไม่มีรูป LINE ค่อยใช้ URL ที่เก็บไว้ (Google / Facebook)
            if (preg_match('#^https?://#i', $path)) {
                return $this->line_picture_url ?: $path;
            }

            // Check if file exists
            if (file_exists(public_path($path))) {
                // Add cache busting using file modification time
                $timestamp = filemtime(public_path($path));

                return asset($path).'?v='.$timestamp;
            }

            // If path doesn't work, try with storage prefix
            $storagePath = 'storage/'.$path;
            if (file_exists(public_path($storagePath))) {
                $timestamp = filemtime(public_path($storagePath));

                return asset($storagePath).'?v='.$timestamp;
            }
        }

        // Priority 2: รูปจาก LINE
        if ($this->line_picture_url) {
            return $this->line_picture_url;
        }

        // Priority 3: Return default avatar based on first letter of name
        // 🔧 (2026-09-21) ตัดตามตัวอักษร ไม่ใช่ไบต์ — substr() เดิมได้ไบต์แรกของอักษรไทย (UTF-8 ขาดครึ่ง)
        //   → ผู้ใช้ชื่อไทยที่ไม่มีรูป แปลงเป็น JSON ไม่ได้ ("Malformed UTF-8") เช่น POS สร้างลูกค้าได้ 500
        $initial = mb_strtoupper(mb_substr(trim((string) $this->name), 0, 1)) ?: 'U';

        return 'https://ui-avatars.com/api/?name='.rawurlencode($initial).'&background=random&color=fff&size=200';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'profile_photo_taken_at' => 'datetime',  // ไรเดอร์รอบ 2
            'email_verified_at' => 'datetime',
            'email_added_at' => 'datetime',
            'blocked_at' => 'datetime',
            'blocked_by' => 'integer',
            'pdpa_deleted_at' => 'datetime',
            'password' => 'hashed',
            'password_is_random' => 'boolean',
            'is_super_admin' => 'boolean',
            'is_hotel_admin' => 'boolean',
            'permissions' => 'array',
            'theme_settings' => 'array',
            'game_preferences' => 'array',
            'rank_updated_at' => 'datetime',
            'line_linked_at' => 'datetime',
            'line_verified' => 'boolean',
            'bot_provisioned' => 'boolean',
            'facebook_linked_at' => 'datetime',
            'facebook_verified' => 'boolean',
            'phone_verified' => 'boolean',
            'phone_verified_at' => 'datetime',
            'date_of_birth' => 'date',
            'kyc_verified_at' => 'datetime',
            'id_card_birth_date' => 'date',
            'id_card_issue_date' => 'date',
            'id_card_expiry_date' => 'date',
        ];
    }

    /**
     * Check if user is super admin
     */
    public function isSuperAdmin(): bool
    {
        return $this->is_super_admin === true;
    }

    /**
     * บัญชีทีมงาน (ธง super admin หรือบทบาท admin / super_admin / moderator)
     *
     * นิยามเดียวของทั้งระบบ: แก้ไข ลบ ระงับบัญชีกลุ่มนี้ได้เฉพาะ super admin (UserPolicy, UserSuspensionService)
     * ดูทั้งคอลัมน์ role และบทบาทจาก role_id เพราะผู้ใช้เก่าบางรายสองค่านี้ไม่ตรงกัน และ hasRole() เชื่อ role_id ก่อน
     */
    public function isStaffAccount(): bool
    {
        return $this->is_super_admin
            || in_array($this->role, self::STAFF_ROLES, true)
            || in_array($this->roleModel?->name, self::STAFF_ROLES, true);
    }

    /**
     * Get the role associated with the user
     */
    public function roleModel()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * Get the managed hotel (for hotel admins)
     */
    public function managedHotel()
    {
        return $this->belongsTo(Hotel::class, 'managed_hotel_id');
    }

    /**
     * Check if user is hotel admin
     */
    public function isHotelAdmin(): bool
    {
        return $this->is_hotel_admin === true && $this->managed_hotel_id !== null;
    }

    /**
     * บัญชีถูกแอดมินระงับการใช้งานอยู่หรือไม่ (users.blocked_at)
     *
     * เช็คที่: เว็บล็อกอิน, API ล็อกอิน และ middleware EnsureAccountActive ทุก request
     */
    public function isSuspended(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * ระงับบัญชี + เพิกถอน API token ทั้งหมด (แอปจะถูกเด้งออกทันทีใน request ถัดไป)
     *
     * blocked_* อยู่ใน $guarded จึงต้องตั้งผ่าน forceFill เท่านั้น
     *
     * @param  User|null  $admin  แอดมินที่สั่งระงับ
     * @param  string|null  $reason  เหตุผล (สำหรับทีมงาน)
     */
    public function suspend(?User $admin = null, ?string $reason = null): void
    {
        $attributes = ['blocked_at' => now()];

        // คอลัมน์ใหม่ (migration 2026_09_25_160000) — กันช่วง deploy ก่อน migrate เสร็จ
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'blocked_reason')) {
            $attributes['blocked_reason'] = $reason !== null ? mb_substr(trim($reason), 0, 500) : null;
            $attributes['blocked_by'] = $admin?->id;
        }

        $this->forceFill($attributes)->save();

        // เพิกถอน token ของแอปทั้งหมด (Sanctum)
        $this->tokens()->delete();

        // ผู้ใช้ที่เป็นไรเดอร์: ปิดรับงาน + คืนงานที่ยังไม่รับของเข้าคิว / แจ้งแอดมินถ้าถือของอยู่
        // (ไม่งั้นงานค้างกับไรเดอร์ที่ใช้แอปไม่ได้แล้ว ผู้ซื้อรอไม่มีกำหนด)
        $this->releaseRiderWorkAfterSuspension();
    }

    /**
     * จัดการงานไรเดอร์ของบัญชีที่เพิ่งถูกระงับ (ล้มเหลวต้องไม่ทำให้การระงับบัญชีล้ม)
     */
    protected function releaseRiderWorkAfterSuspension(): void
    {
        try {
            $rider = Rider::where('user_id', $this->id)->first();
            if (! $rider) {
                return;
            }

            if ($rider->availability === 'online') {
                $rider->forceFill(['availability' => 'offline'])->save();
            }

            app(\App\Services\RiderJobService::class)->handleRiderSuspended($rider);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('User suspend: release rider jobs failed', [
                'user_id' => $this->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * ยกเลิกการระงับบัญชี
     */
    public function unsuspend(): void
    {
        $attributes = ['blocked_at' => null];

        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'blocked_reason')) {
            $attributes['blocked_reason'] = null;
            $attributes['blocked_by'] = null;
        }

        $this->forceFill($attributes)->save();
    }

    /**
     * บัญชีนี้ถูกลบ/ปกปิดข้อมูลตาม PDPA แล้วหรือยัง
     */
    public function isAnonymized(): bool
    {
        return $this->pdpa_deleted_at !== null;
    }

    /**
     * หา user จาก Messenger PSID (Page-Scoped ID)
     *
     * สัญญาเดียวที่ใช้ร่วมกันระหว่างฝั่งบอท (FortuneAffiliateService)
     * และฝั่ง FB OAuth (FacebookLoginController) — แก้สูตรที่นี่ที่เดียว
     *
     * ลำดับ: คอลัมน์ facebook_psid ก่อน (backfill แล้วใน migration)
     * → 🪪 (2026-11-03) ตาราง PSID สำรอง fortune_messenger_psids (PSID ของเพจสาขาอื่นของคนเดิม)
     * → fallback อีเมล fb_{PSID}@thaiprompt.local เผื่อแถวช่วงคาบเกี่ยว deploy
     * เฉพาะแถวที่ไม่เคยผูก OAuth เพราะบัญชีที่ OAuth สร้างใช้สูตรอีเมลเดียวกัน
     * แต่ข้างในเป็น ASID (คนละ ID space) — กัน match ข้ามคน
     */
    public static function findByMessengerPsid(string $psid): ?self
    {
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'facebook_psid')) {
            $user = static::where('facebook_psid', $psid)->first();
            if ($user) {
                return $user;
            }
        }

        // PSID สำรอง (ลูกค้าคนเดิมทักจากเพจสาขาอื่น) — คนเดียว = บัญชีเดียว ข้ามสาขา
        $aliasOwnerId = \App\Models\FortuneMessengerPsid::ownerIdOf($psid);
        if ($aliasOwnerId !== null) {
            $user = static::find($aliasOwnerId);
            if ($user) {
                return $user;
            }
        }

        return static::botAccountsByLocalEmail('fb_'.$psid.'@thaiprompt.local')
            ->whereNull('facebook_user_id')
            ->first();
    }

    /**
     * 🔒 (2026-09-21) หาบัญชีที่ระบบสร้างให้ลูกค้าบอท จากอีเมลสังเคราะห์ (fb_/line_/tg_…@thaiprompt.local)
     *
     * เชื่ออีเมลอย่างเดียวไม่ได้: อีเมลรูปแบบนี้เดาได้ — ต้องเป็นบัญชีที่มีป้าย bot_provisioned
     *   (ตั้งโดย createBotProvisioned เท่านั้น) ไม่งั้นใครจองอีเมลไว้ก่อนจะยึดบัญชีลูกค้าจริงได้
     */
    public static function findBotAccountByLocalEmail(string $email): ?self
    {
        return static::botAccountsByLocalEmail($email)->first();
    }

    /** query ของ findBotAccountByLocalEmail — ให้ผู้เรียกเติมเงื่อนไขเพิ่มได้ */
    public static function botAccountsByLocalEmail(string $email): \Illuminate\Database\Eloquent\Builder
    {
        $query = static::where('email', $email);

        // ช่วง deploy ก่อน migrate เสร็จ ยังไม่มีคอลัมน์ → ใช้พฤติกรรมเดิมชั่วคราว
        //   (บัญชีที่สร้างช่วงนั้นได้ป้ายจาก backfill ของ migration ที่รันตามมา)
        if (static::hasBotProvisionedColumn()) {
            $query->where('bot_provisioned', true);
        }

        return $query;
    }

    /**
     * 🔒 สร้างบัญชีให้ลูกค้าบอท (FB/LINE/Telegram) พร้อมป้าย bot_provisioned — ทางเดียวที่ตั้งป้ายนี้
     *
     * ป้ายไม่อยู่ใน $fillable โดยตั้งใจ: ฟอร์ม/API ที่ส่ง request ทั้งก้อนเข้า fill() ต้องตั้งป้ายนี้ไม่ได้
     */
    public static function createBotProvisioned(array $attributes): self
    {
        // อีเมลสังเคราะห์ถูกบัญชีอื่นถือไว้แล้ว (บัญชีบอทตัวจริงถูกหาเจอก่อนมาถึงที่นี่เสมอ —
        //   เหลือแต่บัญชีที่ไม่ใช่บอท) → ห้ามผูกลูกค้ากับบัญชีนั้น และห้ามล้มการสมัคร: ใช้อีเมลสำรอง
        //   (ลูกค้าถูกหาเจอครั้งหน้าผ่าน facebook_psid / line_user_id / บิลที่ผูกไว้)
        $email = $attributes['email'] ?? null;
        if (is_string($email) && str_contains($email, '@') && static::query()->where('email', $email)->exists()) {
            [$local, $domain] = explode('@', $email, 2);
            $attributes['email'] = $local.'.'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(8)).'@'.$domain;

            \Illuminate\Support\Facades\Log::warning('🔒 อีเมลสังเคราะห์ของลูกค้าบอทถูกบัญชีอื่นถือไว้ — สร้างบัญชีด้วยอีเมลสำรอง', [
                'reserved_email_holder_id' => static::query()->where('email', $email)->value('id'),
                'fallback_email' => $attributes['email'],
            ]);
        }

        $user = new static;
        $user->fill($attributes);
        if (static::hasBotProvisionedColumn()) {
            $user->forceFill(['bot_provisioned' => true]);
        }
        $user->save();

        return $user;
    }

    /** คอลัมน์ bot_provisioned มีแล้วหรือยัง — จำเฉพาะ "มีแล้ว" (ยังไม่มีเช็คใหม่ทุกครั้ง จนกว่า migrate เสร็จ) */
    public static function hasBotProvisionedColumn(): bool
    {
        static $has = false;

        return $has = $has || \Illuminate\Support\Facades\Schema::hasColumn('users', 'bot_provisioned');
    }

    /**
     * Get the wallet associated with the user
     */
    public function wallet()
    {
        return $this->hasOne(Wallet::class)->where('type', Wallet::TYPE_PERSONAL);
    }

    /**
     * กระเป๋าร้านตลาดไทยพร้อม (มีเมื่อร้านเริ่มมีเงินเข้า/ออก — สร้างผ่าน WalletService::getOrCreateMarketWallet)
     */
    public function marketWallet()
    {
        return $this->hasOne(Wallet::class)->where('type', Wallet::TYPE_MARKET);
    }

    /** กระเป๋าร้าน e-commerce */
    public function shopWallet()
    {
        return $this->hasOne(Wallet::class)->where('type', Wallet::TYPE_SHOP);
    }

    /**
     * กระเป๋าไรเดอร์ (มีเมื่อเริ่มมีเงินเข้า/ออก — สร้างผ่าน WalletService::getOrCreateRiderWallet)
     */
    public function riderWallet()
    {
        return $this->hasOne(Wallet::class)->where('type', Wallet::TYPE_RIDER);
    }

    /**
     * คอมมิชชั่นดูดวงที่ได้รับ (แยกจาก MLM commissions)
     */
    public function fortuneCommissions()
    {
        return $this->hasMany(FortuneCommission::class, 'user_id');
    }

    /**
     * Get all wallet transactions for the user
     */
    public function walletTransactions()
    {
        return $this->hasMany(WalletTransaction::class);
    }

    /**
     * Get all withdrawal requests for the user
     */
    public function withdrawalRequests()
    {
        return $this->hasMany(WithdrawalRequest::class);
    }

    /**
     * คำสั่งซื้อทั้งหมดของผู้ใช้
     */
    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /**
     * รายการขายหน้าร้านที่ผู้ใช้เป็นลูกค้า
     */
    public function posTransactions()
    {
        return $this->hasMany(PosTransaction::class, 'customer_id');
    }

    /**
     * Get all payment methods for the user
     */
    public function paymentMethods()
    {
        return $this->hasMany(PaymentMethod::class);
    }

    /**
     * Get default payment method
     */
    public function defaultPaymentMethod()
    {
        return $this->hasOne(PaymentMethod::class)->where('is_default', true);
    }

    /**
     * Cryptocurrency Wallet Relationships
     */

    /**
     * Get all crypto wallets for the user
     */
    public function cryptoWallets()
    {
        return $this->hasMany(CryptoWallet::class);
    }

    /**
     * Get default crypto wallet
     */
    public function defaultCryptoWallet()
    {
        return $this->hasOne(CryptoWallet::class)->where('is_default', true);
    }

    /**
     * Get all crypto addresses across all wallets
     */
    public function cryptoAddresses()
    {
        return $this->hasManyThrough(CryptoAddress::class, CryptoWallet::class);
    }

    /**
     * Get all crypto transactions
     */
    public function cryptoTransactions()
    {
        return $this->hasMany(CryptoTransaction::class);
    }

    /**
     * Get all crypto exchange transactions
     */
    public function cryptoExchangeTransactions()
    {
        return $this->hasMany(CryptoExchangeTransaction::class);
    }

    /**
     * Get all crypto withdrawal requests
     */
    public function cryptoWithdrawalRequests()
    {
        return $this->hasMany(CryptoWithdrawalRequest::class);
    }

    /**
     * Get all crypto deposit addresses
     */
    public function cryptoDepositAddresses()
    {
        return $this->hasMany(CryptoDepositAddress::class);
    }

    /**
     * TPIX Token System Relationships
     */

    /**
     * Get all tokens created by the user
     */
    public function createdTokens()
    {
        return $this->hasMany(TPIXToken::class, 'creator_id');
    }

    /**
     * Get all token balances for the user
     */
    public function tokenBalances()
    {
        return $this->hasMany(TPIXTokenBalance::class);
    }

    /**
     * Get all token transfers (sent and received)
     */
    public function tokenTransfers()
    {
        return $this->hasMany(TPIXTokenTransfer::class, 'user_id');
    }

    /**
     * Get all stakes made by the user
     */
    public function stakes()
    {
        return $this->hasMany(TPIXStake::class);
    }

    /**
     * Get all referral codes used by the user
     */
    public function referralUses()
    {
        return $this->hasMany(TPIXReferralUse::class);
    }

    /**
     * Get all referral rewards earned
     */
    public function referralRewards()
    {
        return $this->hasMany(TPIXReferralReward::class);
    }

    /**
     * TPIX DEX Relationships
     */

    /**
     * Get all swaps made by the user
     */
    public function swaps()
    {
        return $this->hasMany(TPIXSwap::class);
    }

    /**
     * Get all liquidity positions of the user
     */
    public function liquidityPositions()
    {
        return $this->hasMany(TPIXLiquidityPosition::class);
    }

    /**
     * Get active liquidity positions only
     */
    public function activeLiquidityPositions()
    {
        return $this->hasMany(TPIXLiquidityPosition::class)->where('status', 'active');
    }

    /**
     * Get all notifications for the user
     */
    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    /**
     * Get two-factor authentication settings for the user
     */
    public function twoFactorSettings()
    {
        return $this->hasOne(TwoFactorUserSetting::class);
    }

    /**
     * Get KYC verification records
     */
    public function kycVerifications()
    {
        return $this->hasMany(KycVerification::class);
    }

    /**
     * Get the latest KYC verification
     */
    public function latestKycVerification()
    {
        return $this->hasOne(KycVerification::class)->latestOfMany();
    }

    /**
     * 🎓 ใบรับรอง "ผ่านการอบรม" ของห้องเรียน (สูงสุด 1 ใบต่อบทบาท seller/rider/buyer)
     *
     * eager-load ไว้ก่อน (with('classroomCertifications')) แล้ว TrainingBadge::for() จะไม่ยิง query เพิ่ม
     */
    public function classroomCertifications()
    {
        return $this->hasMany(ClassroomCertification::class);
    }

    /**
     * ส่งอีเมลลิงก์ตั้งรหัสผ่านใหม่เป็นภาษาไทย (ลืมรหัสผ่าน — ข้อ 13, 2026-12-19)
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new \App\Notifications\ResetPasswordThai($token));
    }

    /**
     * Check if user has KYC verified
     *
     * ตรวจสอบจาก kyc_status หรือ KycVerification record
     */
    public function isKycVerified(): bool
    {
        // ตรวจสอบ kyc_status ก่อน
        if ($this->kyc_status === 'approved') {
            return true;
        }

        // ถ้า kyc_status ยังไม่ถูก sync ให้ตรวจสอบจาก KycVerification record
        $latestKyc = $this->latestKycVerification;

        return $latestKyc && $latestKyc->status === 'approved';
    }

    /**
     * Check if user has KYC pending
     *
     * ตรวจสอบจาก kyc_status หรือ KycVerification record
     */
    public function isKycPending(): bool
    {
        // ตรวจสอบ kyc_status ก่อน
        if ($this->kyc_status === 'pending') {
            return true;
        }

        // ถ้า kyc_status ยังไม่ถูก sync ให้ตรวจสอบจาก KycVerification record
        $latestKyc = $this->latestKycVerification;

        return $latestKyc && $latestKyc->status === 'pending';
    }

    /**
     * Get unread notifications count
     */
    public function getUnreadNotificationsCountAttribute(): int
    {
        // ไม่นับรายการที่เก็บถาวรแล้ว (หน้ารายการก็ซ่อนไว้ ตัวเลขกระดิ่งจะได้ตรงกัน)
        return $this->notifications()->unread()->active()->notExpired()->count();
    }

    /**
     * Get the current rank
     */
    public function currentRank()
    {
        return $this->belongsTo(Rank::class, 'current_rank_id');
    }

    /**
     * Get all rank promotions
     */
    public function rankPromotions()
    {
        return $this->hasMany(RankPromotion::class);
    }

    /**
     * Get active rank promotions
     */
    public function activeRankPromotions()
    {
        return $this->rankPromotions()->where('status', 'active');
    }

    /**
     * Get rank progress records
     */
    public function rankProgress()
    {
        return $this->hasMany(UserRankProgress::class);
    }

    /**
     * Get progress for next rank
     */
    public function getNextRankProgressAttribute()
    {
        if (! $this->currentRank) {
            // Get default rank
            $defaultRank = Rank::where('is_default', true)->first();
            if ($defaultRank) {
                return $this->rankProgress()->where('target_rank_id', $defaultRank->id)->first();
            }

            return null;
        }

        $nextRank = $this->currentRank->next_rank;
        if (! $nextRank) {
            return null;
        }

        return $this->rankProgress()->where('target_rank_id', $nextRank->id)->first();
    }

    /**
     * Check if user has specific permission
     */
    public function hasPermission(string $permission): bool
    {
        // Super admin has all permissions
        if ($this->isSuperAdmin()) {
            return true;
        }

        // Check role-based permissions (new system)
        if ($this->roleModel && $this->roleModel->hasPermission($permission)) {
            return true;
        }

        // Fallback to old permissions array for backward compatibility
        $permissions = $this->permissions ?? [];

        return in_array($permission, $permissions);
    }

    /**
     * Check if user has any of the given permissions
     */
    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $permission) {
            if ($this->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Grant permission to user
     */
    public function grantPermission(string $permission): void
    {
        $permissions = $this->permissions ?? [];
        if (! in_array($permission, $permissions)) {
            $permissions[] = $permission;
            $this->permissions = $permissions;
            $this->save();
        }
    }

    /**
     * Revoke permission from user
     */
    public function revokePermission(string $permission): void
    {
        $permissions = $this->permissions ?? [];
        $permissions = array_filter($permissions, fn ($p) => $p !== $permission);
        $this->permissions = array_values($permissions);
        $this->save();
    }

    /**
     * Get all available permissions
     */
    public static function availablePermissions(): array
    {
        return [
            'view_dashboard',
            'manage_users',
            'view_reports',
            'manage_settings',
            'manage_branding',
            'manage_permissions',
            'manage_wallets',
            'approve_withdrawals',
            'view_all_wallets',
            'manage_wallet_settings',
            'manage_ranks',
            'approve_rank_promotions',
            'view_rank_analytics',
            'view_kyc_verifications',
            'approve_kyc',
            'manage_kyc',
            'manage_crypto_wallets',
            'approve_crypto_withdrawals',
            'view_all_crypto_wallets',
            'manage_crypto_settings',
            'manage_crypto_currencies',
            // สิทธิ์ที่โค้ดตรวจจริงแต่เดิมไม่มีให้ติ๊ก (ดู App\Support\AdminPermissionCatalog)
            'manage_payment_gateways',
            'manage_ai_bots',
            'manage_ai_providers',
            'manage_api_keys',
        ];
    }

    /**
     * สิทธิ์ทั้งหมดของผู้ใช้ = จากบทบาท (role_id) รวมกับที่ให้รายคน — แหล่งเดียวกับ hasPermission()
     */
    public function getAllPermissions(): array
    {
        if ($this->isSuperAdmin()) {
            return static::availablePermissions();
        }

        return array_values(array_unique(array_merge(
            $this->roleModel?->getPermissionNames() ?? [],
            $this->permissions ?? []
        )));
    }

    /**
     * Get the display name of the user's role
     */
    public function getRoleDisplayName(): string
    {
        if ($this->roleModel) {
            return $this->roleModel->display_name;
        }

        // Fallback to old role field
        return match ($this->role) {
            'user' => 'ผู้ใช้ทั่วไป',
            'seller' => 'ผู้ขาย',
            'admin' => 'ผู้ดูแลระบบ',
            'super_admin' => 'ผู้ดูแลระบบสูงสุด',
            'affiliate' => 'นักขาย (บทบาทเดิม)',
            'provider' => 'ผู้ให้บริการ (บทบาทเดิม)',
            'manager' => 'ผู้จัดการ (บทบาทเดิม)',
            'instructor' => 'ผู้สอน (บทบาทเดิม)',
            'moderator' => 'ผู้ดูแล',
            default => (string) $this->role,
        };
    }

    /**
     * Check if user has a specific role or one of multiple roles
     *
     * @param  string|array  $roles  Role name(s) to check
     */
    public function hasRole($roles): bool
    {
        // Super admin has all roles
        if ($this->isSuperAdmin()) {
            return true;
        }

        // Convert single role to array for consistent handling
        $roles = is_array($roles) ? $roles : [$roles];

        // Check against roleModel name (new system)
        if ($this->roleModel) {
            return in_array(strtolower($this->roleModel->name), array_map('strtolower', $roles));
        }

        // Fallback to old role field
        return in_array(strtolower($this->role), array_map('strtolower', $roles));
    }

    /**
     * Add rank points
     */
    public function addRankPoints(int $points): void
    {
        $this->rank_points += $points;
        $this->save();
    }

    /**
     * Check if eligible for next rank
     */
    public function checkRankEligibility(): ?array
    {
        if (! $this->currentRank) {
            return null;
        }

        $nextRank = $this->currentRank->next_rank;
        if (! $nextRank) {
            return null;
        }

        return $nextRank->checkUserEligibility($this);
    }

    /**
     * Get all AI bot profiles owned by this user
     */
    public function ownedBots()
    {
        return $this->hasMany(\App\Models\AiBotProfile::class, 'owner_id');
    }

    /**
     * Get all bot rentals where user is the owner (bot creator)
     *
     * ดึงรายการเช่าบอททั้งหมดที่ user เป็นเจ้าของบอท
     * ผ่าน AiBotProfile (User -> AiBotProfile -> AiBotRental)
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasManyThrough
     */
    public function ownedBotRentals()
    {
        return $this->hasManyThrough(
            \App\Models\AiBotRental::class,
            \App\Models\AiBotProfile::class,
            'owner_id',       // Foreign key on ai_bot_profiles (links to users.id)
            'bot_profile_id', // Foreign key on ai_bot_rentals (links to ai_bot_profiles.id)
            'id',             // Local key on users
            'id'              // Local key on ai_bot_profiles
        );
    }

    /**
     * Get all bot rentals where user is the renter
     *
     * ดึงรายการเช่าบอททั้งหมดที่ user เป็นผู้เช่า
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function rentedBots()
    {
        return $this->hasMany(\App\Models\AiBotRental::class, 'renter_id');
    }

    /**
     * Get all bot owner earnings for this user
     *
     * ดึงรายการรายได้จากการให้เช่าบอททั้งหมด
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function botOwnerEarnings()
    {
        return $this->hasMany(\App\Models\OwnerEarning::class, 'owner_id');
    }

    /**
     * MLM Relationships
     */

    /**
     * Get all MLM memberships for this user
     */
    public function mlmMembers()
    {
        return $this->hasMany(\App\Models\MlmMember::class);
    }

    /**
     * Get the first (primary) MLM member for this user
     *
     * ดึง MLM Member หลักของ user (โดยปกติจะมีแค่ 1 รายการ)
     * ใช้สำหรับ LINE signup flow และระบบต่างๆ ที่ต้องการดึง member เดียว
     */
    public function mlmMember()
    {
        return $this->hasOne(\App\Models\MlmMember::class)->latest();
    }

    /**
     * Get all MLM commissions for this user
     */
    public function mlmCommissions()
    {
        return $this->hasMany(\App\Models\MlmCommission::class);
    }

    /**
     * Get all marketplace commissions for this user
     *
     * คอมมิชชั่นจาก Marketplace
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function marketplaceCommissions()
    {
        return $this->hasMany(\App\Models\MarketplaceCommission::class);
    }

    /**
     * Get active MLM membership for a specific plan
     */
    public function getMlmMember($planId)
    {
        return $this->mlmMembers()
            ->where('mlm_plan_id', $planId)
            ->where('status', 'active')
            ->first();
    }

    /**
     * Hotel Booking Relationships
     */

    /**
     * Get user's hotel bookings
     */
    public function hotelBookings()
    {
        return $this->hasMany(\App\Models\HotelBooking::class);
    }

    /**
     * Get user's hotel reviews
     */
    public function hotelReviews()
    {
        return $this->hasMany(\App\Models\HotelReview::class);
    }

    /**
     * Get hotels owned by this user (if hotel owner)
     */
    public function ownedHotels()
    {
        return $this->hasMany(\App\Models\Hotel::class, 'owner_id');
    }

    /**
     * Get upcoming hotel bookings
     */
    public function upcomingHotelBookings()
    {
        return $this->hotelBookings()
            ->whereIn('status', ['confirmed', 'pending'])
            ->where('check_in_date', '>=', now())
            ->orderBy('check_in_date', 'asc');
    }

    /**
     * Get past hotel bookings
     */
    public function pastHotelBookings()
    {
        return $this->hotelBookings()
            ->whereIn('status', ['completed', 'checked_out'])
            ->where('check_out_date', '<', now())
            ->orderBy('check_out_date', 'desc');
    }

    /**
     * Video Reward System Relationships
     */

    /**
     * Get user's video level
     */
    public function videoLevel()
    {
        return $this->hasOne(\App\Models\UserVideoLevel::class);
    }

    /**
     * Get user's video coin balance
     */
    public function videoCoin()
    {
        return $this->hasOne(\App\Models\VideoCoin::class);
    }

    /**
     * Get user's video watches
     */
    public function videoWatches()
    {
        return $this->hasMany(\App\Models\UserVideoWatch::class);
    }

    /**
     * Get user's watch sessions
     */
    public function videoWatchSessions()
    {
        return $this->hasMany(\App\Models\VideoWatchSession::class);
    }

    /**
     * Get user's quest progress
     */
    public function questProgress()
    {
        return $this->hasMany(\App\Models\UserQuestProgress::class);
    }

    /**
     * Get user's daily streak
     */
    public function dailyStreak()
    {
        return $this->hasOne(\App\Models\UserDailyStreak::class);
    }

    /**
     * Get coin exchange requests
     */
    public function coinExchangeRequests()
    {
        return $this->hasMany(\App\Models\CoinExchangeRequest::class);
    }

    /**
     * Get users referred by this user (video system)
     */
    public function videoReferrals()
    {
        return $this->hasMany(User::class, 'video_referred_by');
    }

    /**
     * Get user who referred this user (video system)
     */
    public function videoReferrer()
    {
        return $this->belongsTo(User::class, 'video_referred_by');
    }

    /**
     * Get referral rewards given to this user
     */
    public function videoReferralRewards()
    {
        return $this->hasMany(\App\Models\VideoReferralReward::class, 'referrer_id');
    }

    /**
     * Service Booking System Relationships
     * ระบบจองบริการ
     */

    /**
     * Get user's service provider profile (ถ้าเป็นผู้ให้บริการ)
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function serviceProvider()
    {
        return $this->hasOne(\App\Models\ServiceProvider::class, 'user_id');
    }

    /**
     * Get user's service bookings (ในฐานะลูกค้า)
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function serviceBookings()
    {
        return $this->hasMany(\App\Models\ServiceBooking::class, 'customer_id');
    }

    /**
     * ตรวจสอบว่า user เป็น service provider ที่อนุมัติแล้วหรือไม่
     */
    public function isApprovedProvider(): bool
    {
        // ⚠️ คอลัมน์ status คือว่าง/ติดงาน/ปิดรับงาน — ผลการตรวจใบสมัครอยู่ที่ verification_status
        return $this->serviceProvider?->verification_status === 'approved';
    }

    /**
     * Scopes
     */

    /**
     * Scope to filter users by role
     */
    public function scopeRole($query, $role)
    {
        return $query->where('role', $role);
    }

    /**
     * Scope to filter super admins
     */
    public function scopeSuperAdmin($query)
    {
        return $query->where('is_super_admin', true);
    }

    /**
     * Scope to filter verified users
     */
    public function scopeVerified($query)
    {
        return $query->whereNotNull('email_verified_at');
    }

    /**
     * Generate a unique member number
     */
    public static function generateMemberNumber(): string
    {
        $prefix = config('member.prefix', 'MEM');
        $startingNumber = config('member.starting_number', 1);
        $padding = config('member.padding', 5);

        // ดึงเลขสมาชิกล่าสุด — รวมบัญชีที่ถูก soft-delete ด้วย (เลขยังจองอยู่ใน unique index)
        // 🐛 Fix 2026-12-17: เดิมมองไม่เห็นแถวที่ลบแล้ว → บัญชีที่ถูกลบถือ MEM01410 ไว้
        // ทุกการสมัครใหม่ได้เลขเดิมแล้วชน users_member_number_unique → สมัครไม่ผ่าน สายงานไม่ต่อ
        $lastUser = static::withTrashed()
            ->whereNotNull('member_number')
            ->orderBy('id', 'desc')
            ->first();

        if ($lastUser && $lastUser->member_number) {
            // Extract number from last member number
            $lastNumber = (int) preg_replace('/\D/', '', $lastUser->member_number);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = $startingNumber;
        }

        // Generate member number with padding
        $memberNumber = $prefix.str_pad($nextNumber, $padding, '0', STR_PAD_LEFT);

        // กันซ้ำ — เช็ครวมแถวที่ถูกลบด้วย ให้ตรงกับ unique index จริงใน DB
        while (static::withTrashed()->where('member_number', $memberNumber)->exists()) {
            $nextNumber++;
            $memberNumber = $prefix.str_pad($nextNumber, $padding, '0', STR_PAD_LEFT);
        }

        return $memberNumber;
    }

    /**
     * Boot method to auto-generate member number
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($user) {
            if (config('member.auto_generate', true) && empty($user->member_number)) {
                $user->member_number = static::generateMemberNumber();
            }

            // ⚠️ LOCK THEME TO ARROW-X ONLY
            // บังคับให้ theme เป็น arrow-x เสมอ
            $user->menu_theme_preference = 'arrow-x';

            // 🔑 สมัครผ่าน LINE ด้วยอีเมลที่ระบบตั้งให้ = รหัสผ่านก็เป็นค่าสุ่มที่เจ้าของไม่รู้
            if ($user->line_user_id && ! $user->isDirty('password_is_random') && ! \App\Support\AccountEmail::isDeliverable($user->email)) {
                $user->password_is_random = true;
            }
        });

        static::saving(function ($user) {
            // ⚠️ LOCK THEME TO ARROW-X ONLY
            // ป้องกันการเปลี่ยน theme เป็นอย่างอื่น
            if ($user->isDirty('menu_theme_preference') && $user->menu_theme_preference !== 'arrow-x') {
                $user->menu_theme_preference = 'arrow-x';
            }

            // 🔑 รหัสผ่านถูกเปลี่ยนไม่ว่าทางไหน (ลืมรหัสผ่าน, แอดมินตั้งให้, เปลี่ยนเอง) = มีคนรู้รหัสแล้ว ครั้งต่อไปต้องกรอกรหัสเดิม
            if ($user->exists && $user->password_is_random && $user->isDirty('password') && ! $user->isDirty('password_is_random')) {
                $user->password_is_random = false;
            }
        });

        // 🎁 (2026-12-23) เจ้าของร้าน e-commerce ยืนยันตัวตนผ่าน (kyc_status → approved ทุกทางที่อนุมัติ) → ร้านที่อนุมัติไว้ก่อนแล้ว
        //    เริ่มนับเดือนฟรีค่า GP ตอนนี้ · ทำหลัง commit ไม่ล็อกแถวซ้อนกับการอนุมัติ (ร้านตลาดไทยพร้อมไม่ต้องยืนยันตัวตน เริ่มนับตอนร้านขายได้)
        static::updated(function ($user) {
            if ($user->wasChanged('kyc_status') && $user->kyc_status === 'approved') {
                \Illuminate\Support\Facades\DB::afterCommit(
                    fn () => app(\App\Services\Pricing\NewShopGpFree::class)->grantStoresOf($user)
                );
            }
        });

        // ลบข้อมูล KYC และรูปภาพเมื่อผู้ใช้ถูกลบ (Privacy Protection)
        static::deleting(function ($user) {
            // ลบ KYC verifications ทั้งหมดของ user
            // Observer จะจัดการลบรูปภาพโดยอัตโนมัติ
            if ($user->kycVerifications()->exists()) {
                $user->kycVerifications()->each(function ($kycVerification) {
                    $kycVerification->delete();
                });

                \Log::info('Deleted KYC verifications for user deletion', [
                    'user_id' => $user->id,
                    'user_email' => $user->email,
                ]);
            }
        });
    }

    /**
     * Mutator สำหรับ menu_theme_preference
     *
     * ⚠️ LOCK THEME TO ARROW-X ONLY
     * บังคับให้ค่าเป็น 'arrow-x' เสมอ ไม่ว่าจะพยายามตั้งเป็นอะไร
     *
     * @param  string  $value
     */
    public function setMenuThemePreferenceAttribute($value): void
    {
        // ⚠️ CRITICAL: ห้ามเปลี่ยนค่านี้!
        // บังคับให้เป็น arrow-x เท่านั้น
        // ไม่ยอมรับค่าอื่นเด็ดขาด
        $this->attributes['menu_theme_preference'] = 'arrow-x';

        // Log warning ถ้ามีการพยายามเปลี่ยนเป็นค่าอื่น
        if ($value !== 'arrow-x') {
            \Log::warning('Attempted to set menu_theme_preference to non-arrow-x value', [
                'user_id' => $this->id ?? 'new',
                'attempted_value' => $value,
                'forced_value' => 'arrow-x',
                'trace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5),
            ]);
        }
    }
}
