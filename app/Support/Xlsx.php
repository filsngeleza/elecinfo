<?php

namespace App\Support;

use Illuminate\Contracts\Support\Htmlable;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Export Excel (.xlsx) produit sur le serveur, sans service externe (OpenSpout). */
class Xlsx
{
    /**
     * @param  list<string>  $headers
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function download(string $filename, array $headers, iterable $rows): StreamedResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues($headers, (new Style)->setFontBold()));
        foreach ($rows as $row) {
            $writer->addRow(Row::fromValues(array_map(self::cell(...), array_values($row))));
        }
        $writer->close();

        return response()->streamDownload(function () use ($path) {
            readfile($path);
            @unlink($path);
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private static function cell(mixed $v): mixed
    {
        if ($v instanceof \BackedEnum) {
            $v = $v->value;
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d H:i');
        }
        if ($v instanceof Htmlable) {
            $v = $v->toHtml();
        }
        if (is_bool($v)) {
            return $v ? 'Oui' : 'Non';
        }
        if (is_array($v)) {
            $v = implode(', ', array_map(fn ($x) => is_scalar($x) ? (string) $x : '', $v));
        }
        if (is_string($v)) {
            $v = trim(html_entity_decode(strip_tags($v), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            // Neutralise les formules (injection CSV/Excel).
            if ($v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) && ! is_numeric($v)) {
                $v = "'".$v;
            }
        }

        return $v;
    }
}
