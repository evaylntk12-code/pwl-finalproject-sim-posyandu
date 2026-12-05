<?php

namespace App\Support;

use DateTimeInterface;
use RuntimeException;
use ZipArchive;

/**
 * Penulis file Excel (.xlsx) sederhana tanpa paket tambahan. Cukup untuk laporan berbentuk tabel:
 * satu sheet, teks, angka, tanggal, huruf tebal, dan garis tepi. Hanya butuh ekstensi PHP "zip".
 *
 * Teks ditulis sebagai teks biasa (inlineStr), jadi isian yang diawali "=" atau "+" tidak
 * dijalankan sebagai rumus oleh Excel.
 */
class XlsxSederhana
{
    // Nama gaya => nomor gaya di styles.xml
    private const GAYA = ['biasa' => 0, 'judul' => 1, 'header' => 2, 'isi' => 3, 'tebal' => 5];
    private const GAYA_TANGGAL = 4;

    /** @var array<int, array{0: array, 1: string}> */
    private array $baris = [];

    /** @param array<int, float|int> $lebarKolom lebar tiap kolom (satuan karakter), mulai dari kolom A */
    public function __construct(private string $namaSheet, private array $lebarKolom = [])
    {
    }

    /** Tambah satu baris. $gaya: biasa | judul | tebal | header | isi */
    public function baris(array $sel, string $gaya = 'biasa'): static
    {
        $this->baris[] = [array_values($sel), $gaya];

        return $this;
    }

    public function simpan(string $path): void
    {
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Tidak bisa membuat file Excel.');
        }

        $zip->addFromString('[Content_Types].xml', $this->tipeKonten());
        $zip->addFromString('_rels/.rels', $this->relasiUtama());
        $zip->addFromString('xl/workbook.xml', $this->buku());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->relasiBuku());
        $zip->addFromString('xl/styles.xml', $this->gaya());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->lembar());
        $zip->close();
    }

    private function lembar(): string
    {
        $kolom = '';
        foreach ($this->lebarKolom as $i => $lebar) {
            $n = $i + 1;
            $kolom .= '<col min="' . $n . '" max="' . $n . '" width="' . $lebar . '" customWidth="1"/>';
        }

        $data = '';
        foreach ($this->baris as $i => [$sel, $gaya]) {
            $r = $i + 1;
            $data .= '<row r="' . $r . '">';

            foreach ($sel as $j => $nilai) {
                $data .= $this->sel($j + 1, $r, $nilai, $gaya);
            }

            $data .= '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . ($kolom !== '' ? '<cols>' . $kolom . '</cols>' : '')
            . '<sheetData>' . $data . '</sheetData>'
            . '<pageMargins left="0.5" right="0.5" top="0.75" bottom="0.75" header="0.3" footer="0.3"/>'
            . '<pageSetup orientation="landscape"/>'
            . '</worksheet>';
    }

    private function sel(int $kolom, int $baris, mixed $nilai, string $gaya): string
    {
        $ref = $this->huruf($kolom) . $baris;
        $s   = self::GAYA[$gaya] ?? 0;

        if ($nilai instanceof DateTimeInterface) {
            // Tanggal di Excel = jumlah hari sejak 30-12-1899 (25569 = selisih ke 01-01-1970)
            $utc    = gmmktime(0, 0, 0, (int) $nilai->format('n'), (int) $nilai->format('j'), (int) $nilai->format('Y'));
            $serial = intdiv($utc, 86400) + 25569;

            return '<c r="' . $ref . '" s="' . self::GAYA_TANGGAL . '"><v>' . $serial . '</v></c>';
        }

        if (is_int($nilai) || is_float($nilai)) {
            return '<c r="' . $ref . '" s="' . $s . '"><v>' . $nilai . '</v></c>';
        }

        if ($nilai === null || $nilai === '') {
            return '<c r="' . $ref . '" s="' . $s . '"/>';
        }

        return '<c r="' . $ref . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">'
            . $this->aman((string) $nilai) . '</t></is></c>';
    }

    // Buang karakter yang tidak sah di XML, lalu amankan tanda khusus
    private function aman(string $teks): string
    {
        $teks = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $teks) ?? '';

        return htmlspecialchars($teks, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    // 1 => A, 26 => Z, 27 => AA
    private function huruf(int $nomor): string
    {
        $huruf = '';

        while ($nomor > 0) {
            $sisa  = ($nomor - 1) % 26;
            $huruf = chr(65 + $sisa) . $huruf;
            $nomor = intdiv($nomor - 1, 26);
        }

        return $huruf;
    }

    private function tipeKonten(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function relasiUtama(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function buku(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $this->aman(mb_substr($this->namaSheet, 0, 31)) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function relasiBuku(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    // Nomor gaya: 0 biasa, 1 judul, 2 header, 3 isi (bergaris), 4 tanggal (bergaris), 5 tebal
    private function gaya(): string
    {
        $garis = '<border><left style="thin"><color auto="1"/></left><right style="thin"><color auto="1"/></right>'
            . '<top style="thin"><color auto="1"/></top><bottom style="thin"><color auto="1"/></bottom><diagonal/></border>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="dd\-mm\-yyyy"/></numFmts>'
            . '<fonts count="3">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="14"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE5E5E5"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>' . $garis . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="6">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="top"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }
}