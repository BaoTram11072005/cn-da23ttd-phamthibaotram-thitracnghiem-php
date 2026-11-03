<?php

declare(strict_types=1);

// Sinh file Excel .xlsx (OOXML) toi thieu bang ZipArchive, khong dung thu vien ngoai.
// Thu tu phan tu XML va chi so style o day khong duoc dao lon: Excel bao loi dinh dang
// neu lech schema, va khong phat hien som khi mo file.

function excel_ky_tu_cot(int $chi_so): string
{
    $ten = "";
    $chi_so++;
    while ($chi_so > 0) {
        $vi_tri = ($chi_so - 1) % 26;
        $ten = chr(65 + $vi_tri) . $ten;
        $chi_so = intdiv($chi_so - 1, 26);
    }
    return $ten;
}

function excel_lam_sach_chuoi($gia_tri): string
{
    $chuoi = (is_string($gia_tri) || is_numeric($gia_tri)) ? (string) $gia_tri : "";
    $chuoi = str_replace(["\r\n", "\r"], "\n", $chuoi);
    $chuoi = mb_substr($chuoi, 0, 30000);
    return htmlspecialchars($chuoi, ENT_QUOTES | ENT_XML1, "UTF-8");
}

function excel_dinh_so(float $so): string
{
    $chuoi = sprintf("%.10F", $so);
    if (strpos($chuoi, ".") !== false) {
        $chuoi = rtrim(rtrim($chuoi, "0"), ".");
    }
    return ($chuoi === "" || $chuoi === "-" || $chuoi === "-0") ? "0" : $chuoi;
}

function excel_serial_ngay_gio($gia_tri): ?float
{
    if (!is_string($gia_tri) || trim($gia_tri) === "") {
        return null;
    }
    static $moc = null;
    if ($moc === null) {
        $moc = new DateTimeImmutable("1899-12-30 00:00:00", new DateTimeZone("UTC"));
    }
    try {
        $thoi_diem = new DateTimeImmutable($gia_tri, new DateTimeZone("UTC"));
    } catch (Exception $e) {
        return null;
    }
    return ($thoi_diem->getTimestamp() - $moc->getTimestamp()) / 86400;
}

function excel_lam_sach_ten_sheet($ten_goc, int $chi_so): string
{
    $ten = is_string($ten_goc) ? $ten_goc : "";
    $ten = trim((string) preg_replace('/[:\\\\\/\?\*\[\]\x00-\x1F]/u', " ", $ten));
    $ten = trim($ten, ". ");
    return ($ten === "") ? "Sheet" . ($chi_so + 1) : mb_substr($ten, 0, 31);
}

function excel_o(string $dia_chi, $o): string
{
    if ($o === null) {
        return "";
    }
    if (!is_array($o)) {
        $o = ["g" => $o];
    }
    $kieu = (string) ($o["k"] ?? "text");
    $gia_tri = $o["g"] ?? null;

    if ($kieu === "trong") {
        return "";
    }

    $style = 2;
    $noi_dung = "";

    switch ($kieu) {
        case "cot":
            $style = 1;
            $noi_dung = '<is><t xml:space="preserve">' . excel_lam_sach_chuoi($gia_tri) . "</t></is>";
            break;
        case "tieude":
            $style = 6;
            $noi_dung = '<is><t xml:space="preserve">' . excel_lam_sach_chuoi($gia_tri) . "</t></is>";
            break;
        case "nhan":
            $style = 7;
            $noi_dung = '<is><t xml:space="preserve">' . excel_lam_sach_chuoi($gia_tri) . "</t></is>";
            break;
        case "so_nguyen":
            $style = 3;
            $noi_dung = ($gia_tri === null || $gia_tri === "") ? "" : "<v>" . (string) (int) $gia_tri . "</v>";
            break;
        case "so_thap_phan":
            $style = 4;
            $noi_dung = ($gia_tri === null || $gia_tri === "") ? "" : "<v>" . excel_dinh_so((float) $gia_tri) . "</v>";
            break;
        case "phan_tram":
            $style = 5;
            $noi_dung = ($gia_tri === null || $gia_tri === "") ? "" : "<v>" . excel_dinh_so((float) $gia_tri / 100) . "</v>";
            break;
        case "ngay_gio":
            $style = 8;
            $serial = excel_serial_ngay_gio($gia_tri);
            $noi_dung = $serial === null ? "" : "<v>" . excel_dinh_so($serial) . "</v>";
            break;
        default:
            $noi_dung = '<is><t xml:space="preserve">' . excel_lam_sach_chuoi($gia_tri) . "</t></is>";
    }

    $kieu_o_so = in_array($kieu, ["so_nguyen", "so_thap_phan", "phan_tram", "ngay_gio"], true);
    $kieu_xml = $kieu_o_so ? "" : ' t="inlineStr"';
    return $noi_dung === ""
        ? '<c r="' . $dia_chi . '" s="' . $style . '"/>'
        : '<c r="' . $dia_chi . '" s="' . $style . '"' . $kieu_xml . ">" . $noi_dung . "</c>";
}

function excel_sheet(array $sheet, int $chi_so): string
{
    $dong_vao = array_values($sheet["dong"] ?? []);
    $tieu_de_trang = isset($sheet["tieude_trang"]) && $sheet["tieude_trang"] !== ""
        ? (string) $sheet["tieude_trang"]
        : null;

    $so_cot_toi_da = 1;
    foreach ($dong_vao as $dong) {
        if (is_array($dong)) {
            $so_cot_toi_da = max($so_cot_toi_da, count($dong));
        }
    }
    $cot_cuo = excel_ky_tu_cot($so_cot_toi_da - 1);

    $dong_xml = "";
    $so_dong = 0;
    $hang_tieu_de = 0;
    $hang_bat_dong = $tieu_de_trang !== null ? 1 : 0;

    if ($tieu_de_trang !== null) {
        $so_dong++;
        $hang_tieu_de = $so_dong;
        $dong_xml .= '<row r="' . $so_dong . '" ht="22" customHeight="1">'
            . excel_o("A" . $so_dong, ["g" => $tieu_de_trang, "k" => "tieude"])
            . "</row>";
    }

    foreach ($dong_vao as $dong) {
        $so_dong++;
        if (!is_array($dong) || $dong === []) {
            $dong_xml .= '<row r="' . $so_dong . '"/>';
            continue;
        }
        $co_tieu_de_cot = false;
        $noi_dung_dong = "";
        foreach (array_values($dong) as $i => $o) {
            if (is_array($o) && (string) ($o["k"] ?? "") === "cot") {
                $co_tieu_de_cot = true;
            }
            $noi_dung_dong .= excel_o(excel_ky_tu_cot($i) . $so_dong, $o);
        }
        if ($co_tieu_de_cot) {
            $hang_bat_dong = $so_dong;
        }
        $dong_xml .= '<row r="' . $so_dong . '"' . ($co_tieu_de_cot ? ' ht="30" customHeight="1"' : "")
            . ">" . $noi_dung_dong . "</row>";
    }

    $cot_xml = "";
    foreach (array_values((array) ($sheet["do_rong_cot"] ?? [])) as $i => $be) {
        $be = (float) $be;
        if ($be > 0) {
            $cot_xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="'
                . sprintf("%.1F", $be) . '" customWidth="1"/>';
        }
    }

    $view = $hang_bat_dong > 0
        ? '<pane ySplit="' . $hang_bat_dong . '" topLeftCell="A' . ($hang_bat_dong + 1)
            . '" activePane="bottomLeft" state="frozen"/>'
        : "";
    $dong_loc = (int) ($sheet["dong_loc"] ?? 0);
    $loc = ($dong_loc > 0 && $so_dong > $dong_loc)
        ? '<autoFilter ref="A' . $dong_loc . ":" . $cot_cuo . $so_dong . '"/>'
        : "";
    $tron = ($hang_tieu_de > 0 && $so_cot_toi_da > 1)
        ? '<mergeCells count="1"><mergeCell ref="A' . $hang_tieu_de . ":" . $cot_cuo . $hang_tieu_de . '"/></mergeCells>'
        : "";

    return '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<dimension ref="A1:' . $cot_cuo . max($so_dong, 1) . '"/>'
        . '<sheetViews><sheetView workbookViewId="0">' . $view . "</sheetView></sheetViews>"
        . '<sheetFormatPr defaultRowHeight="15"/>'
        . ($cot_xml !== "" ? "<cols>" . $cot_xml . "</cols>" : "")
        . "<sheetData>" . $dong_xml . "</sheetData>"
        . $loc . $tron
        . "</worksheet>";
}

function tao_bang_tinh_xlsx(array $danh_sach_sheet, string $duong_dan_luu): array
{
    if ($danh_sach_sheet === []) {
        throw new RuntimeException("Danh sach sheet rong khi xuat Excel.");
    }

    $danh_sach_ten = [];
    $sheet_xml = [];
    foreach (array_values($danh_sach_sheet) as $chi_so => $sheet) {
        if (!is_array($sheet)) {
            throw new RuntimeException("Cau truc sheet Excel khong hop le.");
        }
        $ten = excel_lam_sach_ten_sheet($sheet["ten"] ?? "", (int) $chi_so);
        $dem = 2;
        while (in_array($ten, $danh_sach_ten, true)) {
            $dai_tu = " (" . $dem . ")";
            $ten = mb_substr($ten, 0, 31 - mb_strlen($dai_tu)) . $dai_tu;
            $dem++;
        }
        $danh_sach_ten[] = $ten;
        $sheet_xml[] = excel_sheet($sheet, (int) $chi_so);
    }

    $noi_dung_types = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
    foreach ($danh_sach_ten as $i => $ten) {
        $noi_dung_types .= '<Override PartName="/xl/worksheets/sheet' . ($i + 1) . '.xml"'
            . ' ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
    }
    $noi_dung_types .= "</Types>";

    $noi_dung_rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1"'
        . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument"'
        . ' Target="xl/workbook.xml"/></Relationships>';

    $noi_dung_workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
        . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
    foreach ($danh_sach_ten as $i => $ten) {
        $noi_dung_workbook .= '<sheet name="' . htmlspecialchars($ten, ENT_QUOTES | ENT_XML1, "UTF-8")
            . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
    }
    $noi_dung_workbook .= "</sheets></workbook>";

    $noi_dung_workbook_rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
    foreach ($danh_sach_ten as $i => $ten) {
        $noi_dung_workbook_rels .= '<Relationship Id="rId' . ($i + 1) . '"'
            . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet"'
            . ' Target="worksheets/sheet' . ($i + 1) . '.xml"/>';
    }
    $noi_dung_workbook_rels .= '<Relationship Id="rId' . (count($danh_sach_ten) + 1) . '"'
        . ' Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles"'
        . ' Target="styles.xml"/></Relationships>';

    $noi_dung_styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="3">'
        . '<numFmt numFmtId="164" formatCode="0.00"/>'
        . '<numFmt numFmtId="165" formatCode="0.0%"/>'
        . '<numFmt numFmtId="166" formatCode="dd\/mm\/yyyy hh:mm"/>'
        . "</numFmts>"
        . '<fonts count="4">'
        . '<font><sz val="11"/><color theme="1"/><name val="Calibri"/><family val="2"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
        . '<font><b/><sz val="14"/><color rgb="FF1F3864"/><name val="Calibri"/><family val="2"/></font>'
        . '<font><b/><sz val="11"/><color rgb="FF1F3864"/><name val="Calibri"/><family val="2"/></font>'
        . "</fonts>"
        . '<fills count="3">'
        . '<fill><patternFill patternType="none"/></fill>'
        . '<fill><patternFill patternType="gray125"/></fill>'
        . '<fill><patternFill patternType="solid"><fgColor rgb="FF1F3864"/><bgColor indexed="64"/></patternFill></fill>'
        . "</fills>"
        . '<borders count="2">'
        . '<border><left/><right/><top/><bottom/><diagonal/></border>'
        . '<border><left style="thin"><color indexed="64"/></left><right style="thin"><color indexed="64"/></right>'
        . '<top style="thin"><color indexed="64"/></top><bottom style="thin"><color indexed="64"/></bottom><diagonal/></border>'
        . "</borders>"
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="9">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
        . '<alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
        . '<alignment vertical="top" wrapText="1"/></xf>'
        . '<xf numFmtId="1" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
        . '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
        . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1">'
        . '<alignment vertical="center"/></xf>'
        . '<xf numFmtId="0" fontId="3" fillId="0" borderId="1" xfId="0" applyFont="1" applyBorder="1"/>'
        . '<xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
        . "</cellXfs>"
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '<dxfs count="0"/><tableStyles count="0"/>'
        . "</styleSheet>";

    $zip = new ZipArchive();
    $ket_qua_mo = $zip->open($duong_dan_luu, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if ($ket_qua_mo !== true) {
        throw new RuntimeException("Khong the mo file tam de xuat Excel (ma loi " . $ket_qua_mo . ").");
    }

    $cac_phan = [
        "[Content_Types].xml" => $noi_dung_types,
        "_rels/.rels" => $noi_dung_rels,
        "xl/workbook.xml" => $noi_dung_workbook,
        "xl/_rels/workbook.xml.rels" => $noi_dung_workbook_rels,
        "xl/styles.xml" => $noi_dung_styles,
    ];
    foreach ($sheet_xml as $i => $xml) {
        $cac_phan["xl/worksheets/sheet" . ($i + 1) . ".xml"] = $xml;
    }

    foreach ($cac_phan as $ten_part => $noi_dung_part) {
        if ($zip->addFromString($ten_part, $noi_dung_part) !== true) {
            $zip->close();
            throw new RuntimeException("Khong the ghi phan " . $ten_part . " vao file Excel.");
        }
    }
    if ($zip->close() !== true) {
        throw new RuntimeException("ZipArchive dong file Excel that bai.");
    }

    $kich_thuoc = filesize($duong_dan_luu);
    if ($kich_thuoc === false || $kich_thuoc <= 0) {
        throw new RuntimeException("File Excel sinh ra rong.");
    }

    return [
        "duong_dan" => $duong_dan_luu,
        "kich_thuoc" => (int) $kich_thuoc,
        "so_sheet" => count($danh_sach_ten),
        "ten_sheet" => $danh_sach_ten,
    ];
}
