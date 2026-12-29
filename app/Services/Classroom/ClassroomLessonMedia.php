<?php

namespace App\Services\Classroom;

/**
 * 🖼️ ภาพประกอบในเนื้อหา + กล่องพรอมต์ที่คัดลอกได้ ของบทความห้องเรียน
 *
 * บทเรียนเก็บเป็น Markdown (HTML ดิบถูก escape เสมอ) จึงใช้เครื่องหมายสองแบบนี้แทน:
 *
 * - `![คำบรรยาย](shot:ai-video/home)` → ภาพ public/images/classroom/ai-video/home.webp พร้อมคำบรรยายใต้ภาพ
 *   ไม่มีไฟล์ = ไม่แสดงอะไรเลย (ไม่มีกรอบภาพเสีย)
 * - กล่องโค้ดชนิด `prompt` → กล่องพรอมต์มีปุ่มคัดลอก · `{สินค้า=กระปุกน้ำพริก}` ในกล่องกลายเป็นช่องให้ผู้เรียนเติมคำของตัวเอง
 *   (ไม่เติม = ใช้คำเดิม ซึ่งเป็นพรอมต์ที่ลองจริงแล้ว)
 *
 * แอปแสดง content_html ใน WebView ที่ไม่มี CSS/JS ของเว็บ → forApp() แนบไฟล์ชุดเดียวกันไปกับเนื้อหา แอปรุ่นเดิมจึงใช้ได้โดยไม่ต้องอัปเดต
 */
class ClassroomLessonMedia
{
    private const DIR = 'images/classroom/';

    public const CSS = 'theme-nova/member/classroom-lesson-media.css';

    public const JS = 'theme-nova/member/classroom-lesson-media.js';

    /** ภาพกว้างกว่านี้เท่าของความสูง = ภาพหลายเฟรมเรียงกัน จอเล็กให้เลื่อนข้างดูแทนการย่อจนมองไม่เห็น */
    private const WIDE_RATIO = 1.9;

    /**
     * ก่อนแปลง Markdown: เปลี่ยน shot: เป็น URL จริงของภาพ
     */
    public function fill(string $markdown): string
    {
        if (! str_contains($markdown, '](shot:')) {
            return $markdown;
        }

        return (string) preg_replace_callback(
            '/!\[([^\]\n]*)\]\(shot:([a-z0-9-]+(?:\/[a-z0-9-]+)*)\)/',
            function (array $m): string {
                $file = self::DIR.$m[2].'.webp';

                return is_file(public_path($file)) ? '!['.$m[1].']('.asset($file).')' : '';
            },
            $markdown
        );
    }

    /**
     * หลังแปลง Markdown: ใส่กรอบภาพ ขนาดจริง (กันหน้ากระโดดตอนโหลด) คำบรรยาย และกล่องพรอมต์
     *
     * @param  string  $html  ผลจาก Str::markdown (ข้อความผู้เขียนถูก escape มาแล้ว)
     */
    public function dress(string $html): string
    {
        $base = asset(self::DIR);
        if (str_contains($html, '<img src="'.$base)) {
            $html = (string) preg_replace_callback(
                '~<p><img src="'.preg_quote($base, '~').'/?([a-z0-9/-]+)\.webp" alt="([^"]*)" /></p>~',
                fn (array $m): string => $this->figure($m[1], $m[2]),
                $html
            );
        }

        if (str_contains($html, 'class="language-prompt"')) {
            $html = (string) preg_replace_callback(
                '~<pre><code class="language-prompt">(.*?)</code></pre>~s',
                fn (array $m): string => $this->promptBox(trim($m[1])),
                $html
            );
        }

        return $html;
    }

    /**
     * เนื้อหาสำหรับแอป: แนบ CSS + สคริปต์ของกล่องพรอมต์ไปด้วย (มีเฉพาะบทที่ใช้)
     */
    public function forApp(string $html): string
    {
        if (! str_contains($html, 'class="nvm-cr-shot') && ! str_contains($html, 'class="nvm-cr-prompt"')) {
            return $html;
        }

        return $html."\n<style>".file_get_contents(public_path(self::CSS))."</style>\n<script>".file_get_contents(public_path(self::JS)).'</script>';
    }

    private function figure(string $name, string $caption): string
    {
        $path = public_path(self::DIR.$name.'.webp');
        $size = is_file($path) ? @getimagesize($path) : false;
        if ($size === false) {
            return '';
        }

        [$width, $height] = $size;
        // เวลาแก้ไฟล์ต่อท้าย — ถ่ายหน้าจอใหม่แล้วผู้เรียนเห็นภาพใหม่ทันที
        $url = asset(self::DIR.$name.'.webp').'?v='.filemtime($path);
        $shape = $width > $height * self::WIDE_RATIO ? ' is-wide' : ($height > $width ? ' is-tall' : '');

        return '<figure class="nvm-cr-shot'.$shape.'"><a href="'.$url.'" target="_blank" rel="noopener" aria-label="เปิดภาพขนาดเต็ม">'
            .'<img src="'.$url.'" alt="'.$caption.'" width="'.$width.'" height="'.$height.'" loading="lazy" decoding="async"></a>'
            .($caption !== '' ? '<figcaption>'.$caption.'</figcaption>' : '').'</figure>';
    }

    /**
     * @param  string  $text  ข้อความพรอมต์ที่ escape แล้ว
     */
    private function promptBox(string $text): string
    {
        $slots = [];
        $code = (string) preg_replace_callback(
            '/\{([^={}\n]{1,40})=([^{}\n]{1,300})\}/u',
            function (array $m) use (&$slots): string {
                $slots[$m[1]] ??= $m[2];

                return '<span data-slot="'.$m[1].'" data-default="'.$m[2].'">'.$m[2].'</span>';
            },
            $text
        );

        $fields = '';
        foreach ($slots as $label => $default) {
            $fields .= '<label><span>'.$label.'</span><input type="text" maxlength="200" autocomplete="off" data-slot-input="'.$label.'" placeholder="'.$default.'"></label>';
        }

        return '<div class="nvm-cr-prompt"><div class="nvm-cr-prompt__h"><b>พรอมต์</b><button type="button" data-copy>คัดลอก</button></div>'
            .($fields !== '' ? '<div class="nvm-cr-prompt__f"><p>เปลี่ยนเป็นงานของคุณ (เว้นว่างได้)</p>'.$fields.'</div>' : '')
            .'<pre><code>'.$code.'</code></pre></div>';
    }
}
