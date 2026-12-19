<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Support\Shop\StorefrontTemplates;
use Illuminate\Support\Facades\Storage;

/**
 * Store Layout Setting Model
 *
 * จัดการการตั้งค่า layout ของร้านค้าผู้เช่า (Seller Store)
 * รองรับ: สี, แบนเนอร์, สไลด์, sections, และ custom styles
 *
 * @property int $id
 * @property int $user_id
 * @property string $primary_color
 * @property string $secondary_color
 * @property string $accent_color
 * @property string $text_color
 * @property string $background_color
 * @property string|null $header_bg_color
 * @property string|null $footer_bg_color
 * @property string $header_style
 * @property string|null $header_image
 * @property int $header_height
 * @property bool $show_store_logo
 * @property bool $show_store_name
 * @property bool $show_store_description
 * @property bool $show_store_stats
 * @property bool $slider_enabled
 * @property array|null $slider_images
 * @property int $slider_autoplay_speed
 * @property bool $slider_show_arrows
 * @property bool $slider_show_dots
 * @property string $slider_effect
 * @property string $layout_style
 * @property string $product_card_style
 * @property int $products_per_row
 * @property string $sidebar_position
 * @property bool $show_sidebar
 * @property array|null $sections_order
 * @property array|null $sections_visibility
 * @property bool $show_featured_products
 * @property string $featured_title
 * @property int $featured_products_count
 * @property bool $show_categories
 * @property string $categories_title
 * @property string $categories_style
 * @property bool $show_promotion_banner
 * @property string|null $promotion_image
 * @property string|null $promotion_link
 * @property string|null $promotion_text
 * @property array|null $social_links
 * @property string|null $custom_css
 * @property string|null $custom_js
 * @property bool $show_footer
 * @property string|null $footer_content
 * @property bool $show_contact_info
 * @property bool $show_social_links
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string|null $meta_keywords
 * @property bool $is_published
 * @property \Carbon\Carbon|null $published_at
 * @property \Carbon\Carbon $created_at
 * @property \Carbon\Carbon $updated_at
 */
class StoreLayoutSetting extends Model
{
    /**
     * ชื่อตาราง
     *
     * @var string
     */
    protected $table = 'store_layout_settings';

    /**
     * Fields ที่สามารถ mass assign ได้
     *
     * @var array<string>
     */
    protected $fillable = [
        'user_id',
        // Theme Colors
        'primary_color',
        'secondary_color',
        'accent_color',
        'text_color',
        'background_color',
        'header_bg_color',
        'footer_bg_color',
        // Header Section
        'header_style',
        'header_image',
        'header_height',
        'show_store_logo',
        'show_store_name',
        'show_store_description',
        'show_store_stats',
        // Banner Slider
        'slider_enabled',
        'slider_images',
        'slider_autoplay_speed',
        'slider_show_arrows',
        'slider_show_dots',
        'slider_effect',
        // Layout Style
        'layout_style',
        'product_card_style',
        'products_per_row',
        'sidebar_position',
        'show_sidebar',
        // Sections
        'sections_order',
        'sections_visibility',
        // Featured Section
        'show_featured_products',
        'featured_title',
        'featured_products_count',
        // Categories Section
        'show_categories',
        'categories_title',
        'categories_style',
        // Promotions
        'show_promotion_banner',
        'promotion_image',
        'promotion_link',
        'promotion_text',
        // Social Links
        'social_links',
        // Custom CSS/JS
        'custom_css',
        'custom_js',
        // Footer
        'show_footer',
        'footer_content',
        'show_contact_info',
        'show_social_links',
        // SEO
        'meta_title',
        'meta_description',
        'meta_keywords',
        // Status
        'is_published',
        'published_at',
    ];

    /**
     * Attribute casting
     *
     * @var array<string, string>
     */
    protected $casts = [
        // Booleans
        'show_store_logo' => 'boolean',
        'show_store_name' => 'boolean',
        'show_store_description' => 'boolean',
        'show_store_stats' => 'boolean',
        'slider_enabled' => 'boolean',
        'slider_show_arrows' => 'boolean',
        'slider_show_dots' => 'boolean',
        'show_sidebar' => 'boolean',
        'show_featured_products' => 'boolean',
        'show_categories' => 'boolean',
        'show_promotion_banner' => 'boolean',
        'show_footer' => 'boolean',
        'show_contact_info' => 'boolean',
        'show_social_links' => 'boolean',
        'is_published' => 'boolean',
        // Integers
        'header_height' => 'integer',
        'slider_autoplay_speed' => 'integer',
        'products_per_row' => 'integer',
        'featured_products_count' => 'integer',
        // JSON
        'slider_images' => 'array',
        'sections_order' => 'array',
        'sections_visibility' => 'array',
        'social_links' => 'array',
        // Dates
        'published_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Default values สำหรับ attributes
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'primary_color' => '#6366f1',
        'secondary_color' => '#8b5cf6',
        'accent_color' => '#ec4899',
        'text_color' => '#1f2937',
        'background_color' => '#ffffff',
        'header_style' => 'gradient',
        'header_height' => 200,
        'show_store_logo' => true,
        'show_store_name' => true,
        'show_store_description' => true,
        'show_store_stats' => true,
        'slider_enabled' => false,
        'slider_autoplay_speed' => 5000,
        'slider_show_arrows' => true,
        'slider_show_dots' => true,
        'slider_effect' => 'slide',
        'layout_style' => StorefrontTemplates::DEFAULT,
        'product_card_style' => 'default',
        'products_per_row' => 4,
        'sidebar_position' => 'left',
        'show_sidebar' => true,
        'show_featured_products' => true,
        'featured_title' => 'สินค้าแนะนำ',
        'featured_products_count' => 8,
        'show_categories' => true,
        'categories_title' => 'หมวดหมู่สินค้า',
        'categories_style' => 'grid',
        'show_promotion_banner' => false,
        'show_footer' => true,
        'show_contact_info' => true,
        'show_social_links' => true,
        'is_published' => false,
    ];

    // ==========================================
    // RELATIONSHIPS
    // ==========================================

    /**
     * ความสัมพันธ์กับ User (เจ้าของร้าน)
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // ==========================================
    // ACCESSORS
    // ==========================================

    /**
     * ดึง URL ของ header image
     */
    public function getHeaderImageUrlAttribute(): ?string
    {
        if (! $this->header_image) {
            return null;
        }

        if (str_starts_with($this->header_image, 'http')) {
            return $this->header_image;
        }

        return Storage::url($this->header_image);
    }

    /**
     * ดึง URL ของ promotion image
     */
    public function getPromotionImageUrlAttribute(): ?string
    {
        if (! $this->promotion_image) {
            return null;
        }

        if (str_starts_with($this->promotion_image, 'http')) {
            return $this->promotion_image;
        }

        return Storage::url($this->promotion_image);
    }

    /**
     * ดึง slider images พร้อม URLs
     */
    public function getSliderImagesWithUrlsAttribute(): array
    {
        if (! $this->slider_images || ! is_array($this->slider_images)) {
            return [];
        }

        return collect($this->slider_images)->map(function ($slide) {
            if (isset($slide['image']) && ! str_starts_with($slide['image'], 'http')) {
                $slide['image_url'] = Storage::url($slide['image']);
            } else {
                $slide['image_url'] = $slide['image'] ?? null;
            }

            return $slide;
        })->toArray();
    }

    /**
     * ดึง CSS variables สำหรับ inline styles
     */
    public function getCssVariablesAttribute(): string
    {
        return "
            --store-primary: {$this->primary_color};
            --store-secondary: {$this->secondary_color};
            --store-accent: {$this->accent_color};
            --store-text: {$this->text_color};
            --store-bg: {$this->background_color};
        ";
    }

    /**
     * ดึง grid classes ตามจำนวนสินค้าต่อแถว
     */
    public function getProductGridClassesAttribute(): string
    {
        return match ($this->products_per_row) {
            2 => 'grid-cols-1 sm:grid-cols-2',
            3 => 'grid-cols-1 sm:grid-cols-2 md:grid-cols-3',
            4 => 'grid-cols-2 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4',
            5 => 'grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5',
            6 => 'grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6',
            default => 'grid-cols-2 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4',
        };
    }

    // ==========================================
    // SCOPES
    // ==========================================

    /**
     * Scope: เฉพาะที่เผยแพร่แล้ว
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    /**
     * Scope: ตาม user_id
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeForUser($query, int $userId)
    {
        return $query->where('user_id', $userId);
    }

    // ==========================================
    // STATIC METHODS
    // ==========================================

    /**
     * ดึงหรือสร้าง settings สำหรับ user
     *
     * ถ้าสร้างใหม่ จะ inherit สีจาก VendorStore อัตโนมัติ
     */
    public static function getOrCreateForUser(int $userId): static
    {
        $existing = static::where('user_id', $userId)->first();

        if ($existing) {
            return $existing;
        }

        // สร้างใหม่ — inherit สีจาก VendorStore ถ้ามี
        $defaults = ['is_published' => false];
        $store = VendorStore::where('user_id', $userId)->first();

        if ($store) {
            if ($store->primary_color) {
                $defaults['primary_color'] = $store->primary_color;
            }
            if ($store->secondary_color) {
                $defaults['secondary_color'] = $store->secondary_color;
            }
        }

        return static::create(array_merge(['user_id' => $userId], $defaults));
    }

    /**
     * ดึง settings สำหรับ user (ไม่ว่าจะ publish หรือยัง)
     */
    public static function getForUser(int $userId): ?static
    {
        return static::forUser($userId)->first();
    }

    /**
     * ดึง settings ที่เผยแพร่แล้วสำหรับ user
     */
    public static function getPublishedForUser(int $userId): ?static
    {
        return static::forUser($userId)->published()->first();
    }

    /**
     * ดึง default sections order (ชุดเดียวกับ StorefrontTemplates — มีคูปองร้านและรีวิวร้านด้วย)
     */
    public static function getDefaultSectionsOrder(): array
    {
        return StorefrontTemplates::defaultOrder();
    }

    /**
     * ดึง default sections visibility
     */
    public static function getDefaultSectionsVisibility(): array
    {
        return StorefrontTemplates::defaultVisibility();
    }

    /**
     * ดึงเทมเพลตหน้าร้านที่เลือกได้ (V5: Royal Night / Fresh Cream / Gallery Minimal)
     *
     * @return array<string, array{name: string, description: string, icon: string}>
     */
    public static function getLayoutStyles(): array
    {
        return collect(StorefrontTemplates::all())
            ->map(fn (array $t) => [
                'name' => $t['name'],
                'description' => $t['description'],
                'icon' => $t['icon'],
            ])
            ->all();
    }

    /**
     * นิยามเทมเพลต (ดู StorefrontTemplates::all())
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getLayoutPresets(): array
    {
        return StorefrontTemplates::all();
    }

    /**
     * คีย์เทมเพลตที่ใช้แสดงผลจริง (ค่ารุ่นเก่าถูกแปลงเป็นเทมเพลตใหม่ที่ใกล้เคียง)
     */
    public function getTemplateKeyAttribute(): string
    {
        return StorefrontTemplates::resolve($this->layout_style);
    }

    /**
     * ใช้เทมเพลต — ตั้งค่าสีร้าน, รูปแบบหมวดหมู่, จำนวนสินค้าต่อแถว
     * ไม่เขียนทับ: รูปภาพ, ข้อความ, ลำดับ/การเปิดปิดส่วน, social links, SEO, custom code
     *
     * @param  string  $style  คีย์เทมเพลต (royal_night | fresh_cream | gallery_minimal)
     */
    public function applyPreset(string $style): bool
    {
        $templates = StorefrontTemplates::all();
        if (! isset($templates[$style])) {
            return false;
        }

        $template = $templates[$style];

        return $this->update([
            'layout_style' => $style,
            'primary_color' => $template['colors']['primary_color'],
            'secondary_color' => $template['colors']['secondary_color'],
            'accent_color' => $template['colors']['accent_color'],
            'categories_style' => $template['categories_style'],
            'products_per_row' => $template['products_per_row'],
        ]);
    }
    /**
     * ดึง Tailwind class strings ตาม layout_style
     *
     * ใช้ใน section partials เพื่อ render ตาม template ที่เลือก
     */
    public function getLayoutClassesAttribute(): array
    {
        return match ($this->layout_style) {
            'classic' => [
                'card' => 'bg-white dark:bg-gray-800 rounded-none shadow border border-gray-200 dark:border-gray-700 overflow-hidden transition-all duration-300',
                'card_hover' => 'hover:shadow-md',
                'section_spacing' => 'py-8',
                'heading' => 'text-2xl font-bold',
                'container' => 'container mx-auto px-4',
                'border_radius' => 'rounded-none',
                'header_text' => 'text-3xl md:text-4xl font-bold',
                'badge' => 'bg-green-600 px-3 py-1 rounded-sm text-sm',
                'button' => 'rounded-sm',
                'stats_bg' => 'bg-white/30 px-3 py-1.5 rounded-sm border border-white/30',
                'logo_size' => 'w-24 h-24 md:w-32 md:h-32',
                'logo_radius' => 'rounded-lg',
                'wave_divider' => false,
                'backdrop_blur' => '',
                'category_card' => 'bg-white dark:bg-gray-800 rounded-none p-4 text-center shadow border border-gray-200 dark:border-gray-700',
                'sidebar_card' => 'bg-white dark:bg-gray-800 rounded-none shadow border border-gray-200 dark:border-gray-700 overflow-hidden sticky top-4',
                'footer_style' => 'border-t-2 border-gray-300 dark:border-gray-600',
            ],
            'minimal' => [
                'card' => 'bg-white dark:bg-gray-800 rounded-lg border border-gray-100 dark:border-gray-800 overflow-hidden transition-all duration-300',
                'card_hover' => 'hover:shadow-sm hover:border-gray-200',
                'section_spacing' => 'py-12',
                'heading' => 'text-xl font-light tracking-wide uppercase',
                'container' => 'max-w-6xl mx-auto px-6',
                'border_radius' => 'rounded-lg',
                'header_text' => 'text-2xl md:text-3xl font-light tracking-wide',
                'badge' => 'bg-gray-800 px-3 py-1 rounded-full text-xs',
                'button' => 'rounded-full',
                'stats_bg' => 'bg-white/10 px-3 py-1.5 rounded-full border border-white/20',
                'logo_size' => 'w-20 h-20 md:w-24 md:h-24',
                'logo_radius' => 'rounded-full',
                'wave_divider' => false,
                'backdrop_blur' => '',
                'category_card' => 'bg-white dark:bg-gray-800 rounded-lg p-4 text-center border border-gray-100 dark:border-gray-800',
                'sidebar_card' => 'bg-white dark:bg-gray-800 rounded-lg border border-gray-100 dark:border-gray-800 overflow-hidden sticky top-4',
                'footer_style' => 'border-t border-gray-100 dark:border-gray-800',
            ],
            'bold' => [
                'card' => 'bg-white dark:bg-gray-800 rounded-2xl shadow-xl border-2 border-transparent overflow-hidden transition-all duration-300',
                'card_hover' => 'hover:shadow-2xl hover:-translate-y-2',
                'section_spacing' => 'py-10',
                'heading' => 'text-3xl md:text-4xl font-black',
                'container' => 'container mx-auto px-4',
                'border_radius' => 'rounded-2xl',
                'header_text' => 'text-4xl md:text-6xl font-black',
                'badge' => 'bg-yellow-500 text-black px-4 py-2 rounded-xl font-black text-sm',
                'button' => 'rounded-xl',
                'stats_bg' => 'bg-white/25 backdrop-blur-sm px-5 py-3 rounded-2xl border-2 border-white/40',
                'logo_size' => 'w-32 h-32 md:w-40 md:h-40',
                'logo_radius' => 'rounded-3xl',
                'wave_divider' => true,
                'backdrop_blur' => 'backdrop-blur-sm',
                'category_card' => 'bg-white dark:bg-gray-800 rounded-2xl p-5 text-center shadow-lg border-2 border-transparent hover:border-yellow-400',
                'sidebar_card' => 'bg-white dark:bg-gray-800 rounded-2xl shadow-xl border-2 border-gray-100 dark:border-gray-700 overflow-hidden sticky top-4',
                'footer_style' => 'border-t-4 border-gray-200 dark:border-gray-700',
            ],
            'lazada' => [
                'card' => 'bg-white dark:bg-gray-800 rounded-sm shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden transition-all duration-200',
                'card_hover' => 'hover:shadow-md hover:-translate-y-0.5',
                'section_spacing' => 'py-4',
                'heading' => 'text-xl md:text-2xl font-bold',
                'container' => 'max-w-[1200px] mx-auto px-3',
                'border_radius' => 'rounded-sm',
                'header_text' => 'text-2xl md:text-4xl font-bold',
                'badge' => 'bg-orange-500 px-3 py-1 rounded-sm text-xs font-bold',
                'button' => 'rounded-sm',
                'stats_bg' => 'bg-white/20 px-3 py-1.5 rounded-sm border border-white/30',
                'logo_size' => 'w-20 h-20 md:w-24 md:h-24',
                'logo_radius' => 'rounded-sm',
                'wave_divider' => false,
                'backdrop_blur' => '',
                'category_card' => 'bg-white dark:bg-gray-800 rounded-sm p-3 text-center shadow-sm border border-gray-100 dark:border-gray-700 hover:shadow-md',
                'sidebar_card' => 'bg-white dark:bg-gray-800 rounded-sm shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden sticky top-2',
                'footer_style' => 'bg-gray-800 text-gray-300',
            ],
            'shopee' => [
                'card' => 'bg-white dark:bg-gray-800 rounded border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden transition-all duration-200',
                'card_hover' => 'hover:shadow-lg hover:-translate-y-0.5 hover:border-orange-200',
                'section_spacing' => 'py-4',
                'heading' => 'text-xl md:text-2xl font-bold',
                'container' => 'max-w-[1200px] mx-auto px-3',
                'border_radius' => 'rounded',
                'header_text' => 'text-2xl md:text-4xl font-bold',
                'badge' => 'bg-red-600 px-3 py-1 rounded-sm text-xs font-bold',
                'button' => 'rounded',
                'stats_bg' => 'bg-white/20 px-3 py-1.5 rounded border border-white/30',
                'logo_size' => 'w-16 h-16 md:w-20 md:h-20',
                'logo_radius' => 'rounded-lg',
                'wave_divider' => false,
                'backdrop_blur' => '',
                'category_card' => 'bg-white dark:bg-gray-800 rounded p-3 text-center hover:shadow-md transition',
                'sidebar_card' => 'bg-white dark:bg-gray-800 rounded shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden sticky top-2',
                'footer_style' => 'bg-gray-900 text-gray-400',
            ],
            'aliexpress' => [
                'card' => 'bg-white dark:bg-gray-800 rounded shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden transition-all duration-200',
                'card_hover' => 'hover:shadow-md',
                'section_spacing' => 'py-3',
                'heading' => 'text-lg md:text-xl font-bold',
                'container' => 'max-w-[1400px] mx-auto px-2',
                'border_radius' => 'rounded',
                'header_text' => 'text-xl md:text-3xl font-bold',
                'badge' => 'bg-red-600 px-2 py-1 rounded-sm text-xs font-bold',
                'button' => 'rounded',
                'stats_bg' => 'bg-white/20 px-3 py-1 rounded border border-white/20',
                'logo_size' => 'w-14 h-14 md:w-20 md:h-20',
                'logo_radius' => 'rounded',
                'wave_divider' => false,
                'backdrop_blur' => '',
                'category_card' => 'bg-white dark:bg-gray-800 rounded p-2 text-center text-sm hover:shadow transition',
                'sidebar_card' => 'bg-white dark:bg-gray-800 rounded shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden sticky top-2',
                'footer_style' => 'bg-black text-gray-400',
            ],
            default => [ // modern
                'card' => 'bg-white/80 dark:bg-gray-800/80 backdrop-blur-lg rounded-xl shadow-lg overflow-hidden transition-all duration-300',
                'card_hover' => 'hover:shadow-xl hover:-translate-y-1',
                'section_spacing' => 'py-8',
                'heading' => 'text-2xl md:text-3xl font-bold',
                'container' => 'container mx-auto px-4',
                'border_radius' => 'rounded-xl',
                'header_text' => 'text-3xl md:text-5xl font-black tracking-tight drop-shadow-lg',
                'badge' => 'bg-emerald-500/80 backdrop-blur-lg px-4 py-2 rounded-full border border-white/30 text-sm',
                'button' => 'rounded-lg',
                'stats_bg' => 'bg-white/20 backdrop-blur-lg px-4 py-2 rounded-xl border border-white/30',
                'logo_size' => 'w-28 h-28 md:w-36 md:h-36',
                'logo_radius' => 'rounded-3xl',
                'wave_divider' => true,
                'backdrop_blur' => 'backdrop-blur-lg',
                'category_card' => 'bg-white/80 dark:bg-gray-800/80 backdrop-blur-lg rounded-xl p-4 text-center shadow-md border border-gray-100 dark:border-gray-700',
                'sidebar_card' => 'bg-white/80 dark:bg-gray-800/80 backdrop-blur-lg rounded-2xl shadow-lg border border-gray-100 dark:border-gray-700 overflow-hidden sticky top-4',
                'footer_style' => 'border-t border-gray-200 dark:border-gray-700',
            ],
        };
    }

    /**
     * ดึง header styles ที่รองรับ
     */
    public static function getHeaderStyles(): array
    {
        return [
            'gradient' => 'Gradient สีไล่ระดับ',
            'solid' => 'Solid สีเดียว',
            'image' => 'รูปภาพ Background',
            'transparent' => 'โปร่งใส',
        ];
    }

    /**
     * ดึง slider effects ที่รองรับ
     */
    public static function getSliderEffects(): array
    {
        return [
            'slide' => 'Slide เลื่อน',
            'fade' => 'Fade จางหาย',
            'cube' => 'Cube 3D',
        ];
    }

    // ==========================================
    // HELPER METHODS
    // ==========================================

    /**
     * เผยแพร่ layout
     */
    public function publish(): bool
    {
        $this->is_published = true;
        $this->published_at = now();

        return $this->save();
    }

    /**
     * ยกเลิกการเผยแพร่ layout
     */
    public function unpublish(): bool
    {
        $this->is_published = false;

        return $this->save();
    }

    /**
     * ตรวจสอบว่า section นี้แสดงหรือไม่
     */
    public function isSectionVisible(string $section): bool
    {
        return StorefrontTemplates::normalizeVisibility($this->sections_visibility)[$section] ?? true;
    }

    /**
     * ดึง sections ที่เรียงลำดับแล้ว
     */
    public function getOrderedSections(): array
    {
        $visibility = StorefrontTemplates::normalizeVisibility($this->sections_visibility);

        return collect(StorefrontTemplates::normalizeOrder($this->sections_order))
            ->filter(fn ($section) => $visibility[$section] ?? true)
            ->values()
            ->toArray();
    }
}
