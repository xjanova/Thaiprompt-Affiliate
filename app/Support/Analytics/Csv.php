<?php

namespace App\Support\Analytics;

use App\Exports\UnifiedReportExport;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** ไฟล์ CSV ของหน้าสถิติ — เปิดใน Excel เป็นภาษาไทยได้ และข้อความที่คนอื่นพิมพ์มาไม่ถูกตีความเป็นสูตร */
final class Csv
{
    /**
     * @param  array<int, string>  $header
     * @param  iterable<int, array<int, mixed>>  $rows
     */
    public static function download(string $name, Period $period, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $file = fopen('php://output', 'w');
            fwrite($file, "\xEF\xBB\xBF");
            fputcsv($file, $header);
            foreach ($rows as $row) {
                fputcsv($file, array_map(fn ($cell) => UnifiedReportExport::safeCell($cell), $row));
            }
            fclose($file);
        }, "{$name}-{$period->from->toDateString()}-to-{$period->to->toDateString()}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** หัวคอลัมน์แรกของตารางรายช่วง */
    public static function bucketTitle(Period $period): string
    {
        return match ($period->unit) {
            'hour' => 'เวลา', 'month' => 'เดือน', default => 'วันที่'
        };
    }
}
