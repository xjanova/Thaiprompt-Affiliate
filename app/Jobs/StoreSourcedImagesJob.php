<?php

namespace App\Jobs;

use App\Models\Product;
use App\Services\ImageUploadService;
use App\Services\Sourcing\SourcingPlatforms;
use App\Support\SourcingSettings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * เก็บรูปสินค้าจากต้นทางไว้ที่เว็บเรา (รูปหลัก หรือทุกรูป ตามที่ตั้งไว้) — โหลดไม่ได้ = ใช้ลิงก์เดิมต่อ
 */
class StoreSourcedImagesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    private const MAX_BYTES = 8 * 1024 * 1024;

    public function __construct(public int $productId, public string $platform) {}

    public function handle(ImageUploadService $uploads): void
    {
        $product = Product::find($this->productId);
        $mode = SourcingSettings::get('image_mode');
        if (! $product || $mode === 'link') {
            return;
        }

        if ($path = $this->store($uploads, $product->getRawOriginal('main_image_url'))) {
            $product->forceFill(['main_image_url' => $path])->saveQuietly();
        }
        foreach ($mode === 'all' ? $product->images()->get() : [] as $image) {
            if ($path = $this->store($uploads, $image->getRawOriginal('image_url'))) {
                $image->forceFill(['image_url' => $path])->saveQuietly();
            }
        }
    }

    private function store(ImageUploadService $uploads, ?string $url): ?string
    {
        // ตรวจโดเมนซ้ำก่อนโหลด และไม่ตาม redirect: เซิร์ฟเวอร์ต้องไม่ถูกหลอกให้เปิดที่อยู่อื่น
        $url = SourcingPlatforms::get($this->platform)->imageUrl($url);
        if ($url === null) {
            return null;
        }
        try {
            $response = Http::timeout(20)->withOptions(['allow_redirects' => false])->get($url);
            $body = $response->body();
            if (! $response->successful() || $body === '' || strlen($body) > self::MAX_BYTES) {
                return null;
            }

            return $uploads->uploadFromContent($body, 'products/official', 1200);
        } catch (\Throwable $e) {
            Log::info('Sourcing: เก็บรูปไม่สำเร็จ ใช้ลิงก์เดิม', ['product_id' => $this->productId, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
