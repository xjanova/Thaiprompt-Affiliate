<?php

namespace App\Services\AdminApp\Release;

use App\Services\AppDownloadService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * 📦 ที่เก็บไฟล์ติดตั้งของแอปไทยพร้อม แอดมิน (แยกจากแอปลูกค้าใน AppDownloadService)
 *
 * ไฟล์อยู่ที่ storage/app/public/admin-app/<ชื่อสุ่ม 40 ตัว>/ (disk public — deploy ไม่ลบ)
 *   - เว็บเสิร์ฟเป็นไฟล์นิ่ง: ได้ขนาดไฟล์ครบ โหลดต่อได้ ไม่กิน PHP worker
 *   - ชื่อโฟลเดอร์เดาไม่ได้ และบอกเฉพาะแอดมินที่ล็อกอินแล้ว (GET /api/admin/app/update · หน้าจับคู่แอป)
 * release.json เขียนเป็นอย่างสุดท้ายแบบ temp + rename → รุ่นที่ยังมาไม่ครบไม่มีใครเห็น
 *
 * ขั้นส่งไฟล์: stage() ทีละสถาปัตยกรรม (พักใน disk local) → publish() เมื่อครบ
 *
 * เว็บไปดึงไฟล์จาก GitHub เอง ไม่รับไฟล์ที่ส่งเข้ามา: เครื่องของ GitHub อยู่ต่างประเทศ ส่งผ่าน Cloudflare เข้ามา
 * ได้แค่ ~120 KB/วินาที แล้วสายหลุดก่อนครบ (0.5.1 เมื่อ 2026-12-27) · ดึงเองได้ > 5 MB/วินาที
 */
class AdminAppReleaseStore
{
    public const DIR = 'admin-app';

    private const STAGING = 'admin-app-staging';

    private const MANIFEST = 'release.json';

    /** ไม่มี universal: versionCode ต่ำกว่าไฟล์แยก จึงลงทับไม่ได้อยู่แล้ว */
    public const ABIS = ['arm64-v8a', 'armeabi-v7a', 'x86_64'];

    /** ต้องมีเสมอ — มือถือแอดมินทุกเครื่องใช้ตัวนี้ */
    public const REQUIRED_ABI = 'arm64-v8a';

    private const MIN_BYTES = 1_000_000;

    private const MAX_BYTES = 120_000_000;

    /** ลองได้ 2 รอบ — รวมแล้วต้องจบก่อน Cloudflare ตัดที่ 100 วินาที */
    private const DOWNLOAD_SECONDS = 40;

    /**
     * รุ่นล่าสุดที่เปิดให้โหลด (null = ยังไม่เคยส่งรุ่นไหนขึ้นมา)
     *
     * @return array{version:string,build:int,published_at:string,notes:array<int,string>,files:array<int,array{abi:string,name:string,size:int,sha256:string,url:string}>}|null
     */
    public function latest(): ?array
    {
        $r = $this->releases()[0] ?? null;
        if ($r === null) {
            return null;
        }
        $base = rtrim((string) config('app.url'), '/').'/storage/'.self::DIR.'/'.$r['dir'].'/';

        return [
            'version' => $r['version'],
            'build' => $r['build'],
            'published_at' => $r['published_at'],
            'notes' => $r['notes'],
            'files' => array_map(fn (array $f) => $f + ['url' => $base.$f['name']], $r['files']),
        ];
    }

    /**
     * ดึงไฟล์ของสถาปัตยกรรมหนึ่งจาก GitHub มาพักไว้ก่อน (ยังไม่มีใครเห็น) — สั่งซ้ำได้ ทับของเดิม
     *
     * @param  string  $url  ลิงก์ชั่วคราวของไฟล์ใน GitHub Release (มีลายเซ็นในตัว — ห้ามเขียนลง log)
     *
     * @throws RuntimeException ดึงไม่ได้ ไฟล์ไม่ครบ ไม่ใช่ APK หรือเป็นของสถาปัตยกรรมอื่น
     */
    public function stage(int $build, string $abi, string $url, string $sha256): int
    {
        $this->refuseOlder($build);
        $this->assertGithubFile($url);
        $dir = $this->stagingDir($build);
        File::ensureDirectoryExists($dir);
        $tmp = $dir.'/'.$abi.'.'.Str::lower(Str::random(8)).'.part';

        try {
            $size = $this->download($url, $tmp, $sha256);
            $this->assertApk($tmp, $abi);
            if (! @rename($tmp, $dir.'/'.$abi.'.apk')) {
                throw new RuntimeException('เก็บไฟล์ไม่สำเร็จ');
            }

            return $size;
        } finally {
            @unlink($tmp);
        }
    }

    /**
     * เปิดให้โหลดรุ่นนี้ — ทุกไฟล์ในรายการต้องส่งมาครบและ hash ตรง
     *
     * @param  array<string, string>  $files  [abi => sha256]
     * @param  array<int, string>  $notes  มีอะไรใหม่
     *
     * @throws RuntimeException
     */
    public function publish(int $build, string $version, array $files, array $notes): array
    {
        $this->refuseOlder($build);
        if (! isset($files[self::REQUIRED_ABI])) {
            throw new RuntimeException('ต้องมีไฟล์ '.self::REQUIRED_ABI);
        }
        $staging = $this->stagingDir($build);
        foreach ($files as $abi => $sha) {
            if (! is_file("$staging/$abi.apk") || ! hash_equals(strtolower($sha), (string) hash_file('sha256', "$staging/$abi.apk"))) {
                throw new RuntimeException("ไฟล์ $abi ยังส่งมาไม่ครบ");
            }
        }

        $token = Str::lower(Str::random(40));
        $dir = $this->root().'/'.$token;
        File::ensureDirectoryExists($dir);
        $list = [];
        foreach (self::ABIS as $abi) {
            if (! isset($files[$abi])) {
                continue;
            }
            // ไม่ใช้ + ในชื่อไฟล์ — บางตัวกลางแปลเป็นช่องว่าง
            $name = "thaipromptadmin-$version-$build-$abi.apk";
            if (! @rename("$staging/$abi.apk", "$dir/$name")) {
                File::deleteDirectory($dir);
                throw new RuntimeException('ย้ายไฟล์เข้าที่ไม่สำเร็จ');
            }
            @chmod("$dir/$name", 0644);
            $list[] = ['abi' => $abi, 'name' => $name, 'size' => (int) filesize("$dir/$name"), 'sha256' => strtolower($files[$abi])];
        }

        $json = json_encode([
            'version' => $version,
            'build' => $build,
            'published_at' => now()->toIso8601String(),
            'notes' => AppDownloadService::cleanNotes($notes),
            'files' => $list,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (@file_put_contents("$dir/.part", $json) === false || ! @rename("$dir/.part", $dir.'/'.self::MANIFEST)) {
            File::deleteDirectory($dir);
            throw new RuntimeException('บันทึกข้อมูลรุ่นไม่สำเร็จ');
        }

        $this->tidy();

        return $this->latest() ?? throw new RuntimeException('อ่านรุ่นที่เพิ่งเปิดไม่ได้');
    }

    /**
     * ทุกรุ่นที่ครบ เรียงใหม่สุดก่อน (build เดิมส่งซ้ำ = ตัวที่ส่งหลังสุดชนะ)
     *
     * @return array<int, array<string, mixed>>
     */
    private function releases(): array
    {
        $out = [];
        foreach (glob($this->root().'/*/'.self::MANIFEST) ?: [] as $path) {
            $m = json_decode((string) @file_get_contents($path), true);
            $files = is_array($m) ? array_values(array_filter((array) ($m['files'] ?? []), fn ($f) => is_array($f)
                && in_array($f['abi'] ?? null, self::ABIS, true) && is_file(dirname($path).'/'.basename((string) ($f['name'] ?? ''))))) : [];
            if ($files === [] || (int) ($m['build'] ?? 0) <= 0) {
                continue;
            }
            $out[] = ['dir' => basename(dirname($path)), 'files' => $files, 'build' => (int) $m['build']]
                + ['version' => (string) $m['version'], 'published_at' => (string) $m['published_at'], 'notes' => AppDownloadService::cleanNotes($m['notes'] ?? [])];
        }
        usort($out, fn ($a, $b) => [$b['build'], $b['published_at']] <=> [$a['build'], $a['published_at']]);

        return $out;
    }

    /** เก็บรุ่นล่าสุดกับรุ่นก่อนหน้า (คนที่กำลังโหลดค้างอยู่ได้ไฟล์ครบ) ที่เหลือลบ */
    private function tidy(): void
    {
        $keep = array_column(array_slice($this->releases(), 0, 2), 'dir');
        foreach (File::directories($this->root()) as $dir) {
            if (! in_array(basename($dir), $keep, true)) {
                File::deleteDirectory($dir);
            }
        }
        File::deleteDirectory(Storage::disk('local')->path(self::STAGING));
    }

    /** Android ไม่ยอมลงรุ่นที่ต่ำกว่าอยู่แล้ว — กัน workflow เก่ารันซ้ำมาทับรุ่นใหม่ */
    private function refuseOlder(int $build): void
    {
        $latest = $this->releases()[0]['build'] ?? 0;
        if ($build < $latest) {
            throw new RuntimeException("มีรุ่นใหม่กว่าอยู่แล้ว (build $latest)");
        }
    }

    /** โหลดได้จากที่เก็บไฟล์ Release ของ GitHub ที่เดียว — กันถูกใช้ให้ยิงเข้าเครือข่ายภายใน */
    private function assertGithubFile(string $url): void
    {
        $host = preg_quote((string) config('services.admin_app_release.file_host'), '#');
        if (! preg_match('#^https://'.$host.'/[\x21-\x7e]+$#D', $url)) {
            throw new RuntimeException('ลิงก์ไฟล์ต้องมาจาก GitHub Release เท่านั้น');
        }
    }

    private function download(string $url, string $path, string $sha256): int
    {
        try {
            $res = Http::withoutRedirecting()->connectTimeout(10)->timeout(self::DOWNLOAD_SECONDS)->retry(2, 1000, throw: false)
                ->withOptions(['on_headers' => function ($r) {
                    if ((int) $r->getHeaderLine('Content-Length') > self::MAX_BYTES) {
                        throw new RuntimeException('ไฟล์ใหญ่เกินไป');
                    }
                }])->sink($path)->get($url);
        } catch (\Throwable $e) {
            // ข้อความเต็มมีลิงก์พร้อมลายเซ็น — ส่งต่อแค่ชนิดกับเลขข้อผิดพลาด
            preg_match('/cURL error \d+/', $e->getMessage(), $m);
            throw new RuntimeException('โหลดไฟล์จาก GitHub ไม่สำเร็จ ('.($m[0] ?? class_basename($e)).')');
        }
        if (! $res->successful()) {
            throw new RuntimeException('GitHub ไม่ให้ไฟล์ (HTTP '.$res->status().')');
        }

        clearstatcache(true, $path);
        $size = (int) @filesize($path);
        if ($size < self::MIN_BYTES || $size > self::MAX_BYTES) {
            throw new RuntimeException("ขนาดไฟล์ผิดปกติ ($size ไบต์)");
        }
        if (! hash_equals(strtolower($sha256), (string) hash_file('sha256', $path))) {
            throw new RuntimeException('ไฟล์มาไม่ครบ (hash ไม่ตรง)');
        }

        return $size;
    }

    /** เปิดเป็น zip ได้จริง มี manifest และมีโค้ดของสถาปัตยกรรมที่บอก (กันสลับไฟล์ → มือถือติดตั้งไม่ได้) */
    private function assertApk(string $path, string $abi): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('ไฟล์นี้ไม่ใช่ APK');
        }
        $ok = $zip->locateName('AndroidManifest.xml') !== false && $zip->locateName("lib/$abi/libapp.so") !== false;
        $zip->close();
        if (! $ok) {
            throw new RuntimeException("ไฟล์นี้ไม่ใช่แอปสำหรับ $abi");
        }
    }

    private function root(): string
    {
        $disk = Storage::disk('public');
        $disk->makeDirectory(self::DIR);

        return str_replace('\\', '/', $disk->path(self::DIR));
    }

    private function stagingDir(int $build): string
    {
        return str_replace('\\', '/', Storage::disk('local')->path(self::STAGING.'/'.$build));
    }
}
