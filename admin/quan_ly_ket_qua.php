<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (
    !isset($_SESSION["user_id"], $_SESSION["vai_tro"])
    || $_SESSION["vai_tro"] !== "admin"
) {
    header("Location: ../dang_nhap.php");
    exit;
}

require_once __DIR__ . "/../cau_hinh/ket_noi_csdl.php";

$ho_ten_admin = (string) ($_SESSION["ho_ten"] ?? "Quản trị viên");
try {
    $stmt = $conn->prepare(
        "SELECT id, ho_ten, anh_dai_dien
         FROM nguoi_dung
         WHERE id = :id AND vai_tro = 'admin'
         LIMIT 1"
    );
    $stmt->execute(["id" => $_SESSION["user_id"]]);
    $admin = $stmt->fetch();
    if (!$admin) {
        $_SESSION = [];
        session_destroy();
        header("Location: ../dang_nhap.php");
        exit;
    }
    if (!empty($admin["ho_ten"])) {
        $ho_ten_admin = (string) $admin["ho_ten"];
    }
} catch (PDOException $e) {
    error_log("Admin results verification error: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể xác minh quyền quản trị lúc này.");
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$read_string = static function (array $source, string $key): string {
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : "";
};
$format_datetime = static function ($value): string {
    if ($value === null || $value === "") {
        return "—";
    }
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};

$tu_khoa_hoc_sinh = $read_string($_GET, "hoc_sinh");
$mon_hoc_raw = $_GET["mon_hoc_id"] ?? "";
$mon_hoc_id = is_string($mon_hoc_raw)
    ? filter_var($mon_hoc_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
$mon_hoc_id = $mon_hoc_id === false ? null : $mon_hoc_id;
$lop_raw = $_GET["lop_hoc_id"] ?? "";
$lop_hoc_id = is_string($lop_raw)
    ? filter_var($lop_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
$lop_hoc_id = $lop_hoc_id === false ? null : $lop_hoc_id;
$ky_thi_raw = $_GET["ky_thi_id"] ?? "";
$ky_thi_id = is_string($ky_thi_raw)
    ? filter_var($ky_thi_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
$ky_thi_id = $ky_thi_id === false ? null : $ky_thi_id;
$bai_lam_raw = $_GET["bai_lam_id"] ?? "";
$bai_lam_id = is_string($bai_lam_raw)
    ? filter_var($bai_lam_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
$bai_lam_id = $bai_lam_id === false ? null : $bai_lam_id;

$loi_tai_du_lieu = false;
$danh_sach_ket_qua = [];
$chi_tiet_cau_hoi = [];
$bai_lam_chi_tiet = null;
$danh_sach_mon = [];
$danh_sach_lop = [];
$danh_sach_ky_thi = [];
$thong_ke = [
    "tong_luot_thi" => 0,
    "so_bai_nop" => 0,
    "so_bai_co_diem" => 0,
    "diem_trung_binh" => null,
    "so_bai_dat" => 0,
];
$ty_le_dat = null;
$nguong_dat = 5.0;

$where = [];
$params = [];
if ($tu_khoa_hoc_sinh !== "") {
    $where[] = "(hs.ho_ten LIKE :hoc_sinh_ten
                 OR hs.ten_dang_nhap LIKE :hoc_sinh_ten_dang_nhap
                 OR hs.email LIKE :hoc_sinh_email)";
    $tu_khoa_like = "%" . $tu_khoa_hoc_sinh . "%";
    $params["hoc_sinh_ten"] = $tu_khoa_like;
    $params["hoc_sinh_ten_dang_nhap"] = $tu_khoa_like;
    $params["hoc_sinh_email"] = $tu_khoa_like;
}
if ($lop_hoc_id !== null) {
    $where[] = "k.lop_hoc_id = :lop_hoc_id";
    $params["lop_hoc_id"] = $lop_hoc_id;
}
if ($mon_hoc_id !== null) {
    $where[] = "d.mon_hoc_id = :mon_hoc_id";
    $params["mon_hoc_id"] = $mon_hoc_id;
}
if ($ky_thi_id !== null) {
    $where[] = "k.id = :ky_thi_id";
    $params["ky_thi_id"] = $ky_thi_id;
}
$where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

if ($bai_lam_id !== null) {
    try {
        $stmt = $conn->prepare(
            "SELECT bl.id AS bai_lam_id, bl.diem, bl.trang_thai,
                    bl.thoi_gian_bat_dau, bl.thoi_gian_nop,
                    hs.ho_ten AS ten_hoc_sinh, hs.ten_dang_nhap,
                    l.ten_lop, l.khoi_lop, l.nam_hoc,
                    k.id AS ky_thi_id, k.ten_ky_thi,
                    d.id AS de_thi_id, d.ten_de,
                    m.ten_mon, gv.ho_ten AS ten_giao_vien
             FROM bai_lam bl
             INNER JOIN ky_thi k ON k.id = bl.ky_thi_id
             INNER JOIN de_thi d ON d.id = k.de_thi_id
             INNER JOIN mon_hoc m ON m.id = d.mon_hoc_id
             INNER JOIN nguoi_dung hs ON hs.id = bl.hoc_sinh_id AND hs.vai_tro = 'hocsinh'
             INNER JOIN lop_hoc l ON l.id = k.lop_hoc_id
             LEFT JOIN nguoi_dung gv ON gv.id = d.giao_vien_id AND gv.vai_tro = 'giaovien'
             WHERE bl.id = :bai_lam_id
             LIMIT 1"
        );
        $stmt->execute(["bai_lam_id" => $bai_lam_id]);
        $bai_lam_chi_tiet = $stmt->fetch();
        if (!$bai_lam_chi_tiet) {
            http_response_code(404);
        } else {
            $stmt = $conn->prepare(
                "SELECT q.id AS cau_hoi_id, q.noi_dung,
                        q.dap_an_a, q.dap_an_b, q.dap_an_c, q.dap_an_d,
                        q.dap_an_dung, cbl.dap_an_chon, cbl.dung_sai,
                        ctd.thu_tu
                 FROM chi_tiet_de_thi ctd
                 INNER JOIN cau_hoi q ON q.id = ctd.cau_hoi_id
                 LEFT JOIN chi_tiet_bai_lam cbl
                     ON cbl.cau_hoi_id = q.id
                    AND cbl.bai_lam_id = :bai_lam_id
                 WHERE ctd.de_thi_id = :de_thi_id
                 ORDER BY ctd.thu_tu, ctd.id"
            );
            $stmt->execute([
                "bai_lam_id" => $bai_lam_id,
                "de_thi_id" => $bai_lam_chi_tiet["de_thi_id"],
            ]);
            $chi_tiet_cau_hoi = $stmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log("Admin result detail load error: " . $e->getMessage());
        $loi_tai_du_lieu = true;
        $bai_lam_chi_tiet = null;
        $chi_tiet_cau_hoi = [];
    }
} else {
    try {
        $danh_sach_mon = $conn->query("SELECT id, ten_mon FROM mon_hoc ORDER BY ten_mon, id")->fetchAll();
        $danh_sach_lop = $conn->query(
            "SELECT id, ten_lop, khoi_lop, nam_hoc FROM lop_hoc ORDER BY khoi_lop, ten_lop, id"
        )->fetchAll();
        $danh_sach_ky_thi = $conn->query(
            "SELECT id, ten_ky_thi FROM ky_thi ORDER BY ngay_bat_dau DESC, id DESC"
        )->fetchAll();

        $from_sql = "
            FROM bai_lam bl
            INNER JOIN ky_thi k ON k.id = bl.ky_thi_id
            INNER JOIN de_thi d ON d.id = k.de_thi_id
            INNER JOIN mon_hoc m ON m.id = d.mon_hoc_id
            INNER JOIN nguoi_dung hs ON hs.id = bl.hoc_sinh_id AND hs.vai_tro = 'hocsinh'
            INNER JOIN lop_hoc l ON l.id = k.lop_hoc_id
        ";

        $stmt = $conn->prepare(
            "SELECT bl.id AS bai_lam_id, bl.diem, bl.trang_thai,
                    bl.thoi_gian_bat_dau, bl.thoi_gian_nop,
                    hs.ho_ten AS ten_hoc_sinh, hs.ten_dang_nhap,
                    l.ten_lop, l.khoi_lop, l.nam_hoc,
                    k.id AS ky_thi_id, k.ten_ky_thi,
                    d.ten_de, m.ten_mon
             " . $from_sql . "
             " . $where_sql . "
             ORDER BY COALESCE(bl.thoi_gian_nop, bl.thoi_gian_bat_dau) DESC, bl.id DESC"
        );
        $stmt->execute($params);
        $danh_sach_ket_qua = $stmt->fetchAll();

        $stmt = $conn->prepare(
            "SELECT COUNT(*) AS tong_luot_thi,
                    COUNT(CASE
                        WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                         AND bl.thoi_gian_nop IS NOT NULL THEN 1
                    END) AS so_bai_nop,
                    COUNT(CASE
                        WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                         AND bl.thoi_gian_nop IS NOT NULL
                         AND bl.diem IS NOT NULL THEN 1
                    END) AS so_bai_co_diem,
                    AVG(CASE
                        WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                         AND bl.thoi_gian_nop IS NOT NULL
                         AND bl.diem IS NOT NULL THEN bl.diem
                    END) AS diem_trung_binh,
                    COUNT(CASE
                        WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                         AND bl.thoi_gian_nop IS NOT NULL
                         AND bl.diem IS NOT NULL
                         AND bl.diem >= :nguong_dat THEN 1
                    END) AS so_bai_dat
             " . $from_sql . "
             " . $where_sql
        );
        $stmt->execute(["nguong_dat" => $nguong_dat] + $params);
        $thong_ke = $stmt->fetch() ?: $thong_ke;
        $thong_ke["tong_luot_thi"] = (int) $thong_ke["tong_luot_thi"];
        $thong_ke["so_bai_nop"] = (int) $thong_ke["so_bai_nop"];
        $thong_ke["so_bai_co_diem"] = (int) $thong_ke["so_bai_co_diem"];
        $thong_ke["so_bai_dat"] = (int) $thong_ke["so_bai_dat"];
        if ($thong_ke["so_bai_co_diem"] > 0) {
            $ty_le_dat = $thong_ke["so_bai_dat"] / $thong_ke["so_bai_co_diem"] * 100;
        }
    } catch (PDOException $e) {
        error_log("Admin results query error: " . $e->getMessage());
        $loi_tai_du_lieu = true;
        $danh_sach_ket_qua = [];
        $danh_sach_mon = [];
        $danh_sach_lop = [];
        $danh_sach_ky_thi = [];
    }
}

$ten_trang_thai = [
    "dang_lam" => "Đang làm",
    "da_nop" => "Đã nộp",
    "da_cham" => "Đã chấm",
];
$class_trang_thai = [
    "dang_lam" => "text-bg-warning",
    "da_nop" => "text-bg-primary",
    "da_cham" => "text-bg-success",
];
$cac_dap_an = [
    "A" => "dap_an_a",
    "B" => "dap_an_b",
    "C" => "dap_an_c",
    "D" => "dap_an_d",
];

$trang_hien_tai = "quan_ly_ket_qua.php";

// Số giáo viên chờ duyệt (dùng cho badge trên thanh menu)
try {
    $stmt_gv_cho_duyet = $conn->query(
        "SELECT COUNT(*) FROM nguoi_dung
         WHERE vai_tro = 'giaovien' AND trang_thai_duyet = 'cho_duyet'"
    );
    $so_gv_cho_duyet = (int) $stmt_gv_cho_duyet->fetchColumn();
} catch (PDOException $e) {
    $so_gv_cho_duyet = 0;
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kết quả thi | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <link rel="stylesheet" href="../tai_nguyen/css/_admin_header.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
        .filter-card { border: 1px solid #e7edf6; border-radius: 12px; background: #fff; padding: 18px; margin-bottom: 20px; box-shadow: 0 3px 12px rgba(22,53,98,.03); }
        .table-custom-card { border: 1px solid #e7edf6; border-radius: 12px; background: #fff; box-shadow: 0 4px 14px rgba(22,53,98,.04); overflow: hidden; }
        .stat-card { border: 1px solid #e7edf6; border-radius: 12px; background: #fff; padding: 16px; height: 100%; box-shadow: 0 2px 8px rgba(22,53,98,.03); }
        .stat-label { display: block; color: #687b9d; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .stat-value { display: block; margin-top: 5px; color: #102858; font-size: 24px; font-weight: 800; }
        .stat-note { display: block; margin-top: 5px; color: #71819a; font-size: 11px; }
        .answer-card { padding: 18px; border: 1px solid #e7edf6; border-radius: 12px; background: #fff; }
        .answer-option { padding: 9px 11px; border: 1px solid #e7edf6; border-radius: 8px; margin-top: 7px; }
        .answer-option.correct { border-color: #a7f3d0; background: #ecfdf5; }
        .answer-option.selected { box-shadow: inset 3px 0 #0878f9; }
    </style>
</head>
<body>
    <?php require __DIR__ . "/_header_admin.php"; ?>

    <main class="container page-container py-4">
        <?php if ($bai_lam_chi_tiet !== null): ?>
            <div class="mb-3"><a class="btn btn-outline-primary btn-sm" href="quan_ly_ket_qua.php"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Quay lại danh sách</a></div>
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
                <div>
                    <nav aria-label="breadcrumb"><ol class="breadcrumb small mb-1"><li class="breadcrumb-item"><a href="index.php">Bảng điều khiển</a></li><li class="breadcrumb-item"><a href="quan_ly_ket_qua.php">Kết quả thi</a></li><li class="breadcrumb-item active" aria-current="page">Chi tiết bài làm</li></ol></nav>
                    <h1 class="h5 fw-bold text-navy mb-1">CHI TIẾT BÀI LÀM #<?= (int) $bai_lam_chi_tiet["bai_lam_id"] ?></h1>
                    <div class="text-secondary small"><?= $escape($bai_lam_chi_tiet["ten_hoc_sinh"]) ?> · <?= $escape($bai_lam_chi_tiet["ten_lop"]) ?> · <?= $escape($bai_lam_chi_tiet["ten_mon"]) ?> · <?= $escape($bai_lam_chi_tiet["ten_ky_thi"]) ?></div>
                </div>
                <div class="text-end">
                    <div class="fw-bold text-primary fs-5"><?= $bai_lam_chi_tiet["diem"] === null ? "Chưa có điểm" : $escape(number_format((float) $bai_lam_chi_tiet["diem"], 2, ",", ".")) ?></div>
                    <span class="badge <?= $class_trang_thai[$bai_lam_chi_tiet["trang_thai"]] ?? "text-bg-secondary" ?>"><?= $escape($ten_trang_thai[$bai_lam_chi_tiet["trang_thai"]] ?? $bai_lam_chi_tiet["trang_thai"]) ?></span>
                </div>
            </div>
            <?php if ($loi_tai_du_lieu): ?>
                <div class="alert alert-danger" role="alert">Không thể tải chi tiết bài làm lúc này. Vui lòng thử lại sau.</div>
            <?php else: ?>
                <section class="card border-0 shadow-sm mb-4">
                    <div class="card-body row g-3 small">
                        <div class="col-md-6"><strong>Kỳ thi:</strong> <?= $escape($bai_lam_chi_tiet["ten_ky_thi"]) ?></div>
                        <div class="col-md-6"><strong>Đề thi:</strong> <?= $escape($bai_lam_chi_tiet["ten_de"]) ?></div>
                        <div class="col-md-6"><strong>Môn học:</strong> <?= $escape($bai_lam_chi_tiet["ten_mon"]) ?></div>
                        <div class="col-md-6"><strong>Giáo viên:</strong> <?= $escape($bai_lam_chi_tiet["ten_giao_vien"] ?? "Chưa xác định") ?></div>
                        <div class="col-md-6"><strong>Lớp áp dụng:</strong> <?= $escape($bai_lam_chi_tiet["ten_lop"]) ?> · Khối <?= $escape($bai_lam_chi_tiet["khoi_lop"]) ?> · <?= $escape($bai_lam_chi_tiet["nam_hoc"]) ?></div>
                        <div class="col-md-6"><strong>Học sinh:</strong> <?= $escape($bai_lam_chi_tiet["ten_hoc_sinh"]) ?> (<?= $escape($bai_lam_chi_tiet["ten_dang_nhap"]) ?>)</div>
                        <div class="col-md-6"><strong>Bắt đầu:</strong> <?= $escape($format_datetime($bai_lam_chi_tiet["thoi_gian_bat_dau"])) ?></div>
                        <div class="col-md-6"><strong>Nộp bài:</strong> <?= $escape($format_datetime($bai_lam_chi_tiet["thoi_gian_nop"])) ?></div>
                    </div>
                </section>
                <h2 class="h6 fw-bold text-navy mb-3">CÂU TRẢ LỜI VÀ ĐÁP ÁN</h2>
                <?php if (!$chi_tiet_cau_hoi): ?>
                    <div class="alert alert-light border text-secondary">Không có dữ liệu câu hỏi/đáp án chi tiết được lưu cho bài làm này.</div>
                <?php else: ?>
                    <div class="d-grid gap-3">
                        <?php foreach ($chi_tiet_cau_hoi as $index => $cau_hoi): ?>
                            <article class="answer-card">
                                <h3 class="h6 fw-bold text-navy">Câu <?= $index + 1 ?>. <?= $escape($cau_hoi["noi_dung"]) ?></h3>
                                <?php foreach ($cac_dap_an as $chu_cai => $cot): ?>
                                    <?php $la_dung = $cau_hoi["dap_an_dung"] === $chu_cai; $da_chon = $cau_hoi["dap_an_chon"] === $chu_cai; ?>
                                    <div class="answer-option<?= $la_dung ? " correct" : "" ?><?= $da_chon ? " selected" : "" ?>">
                                        <strong><?= $chu_cai ?>.</strong> <?= $escape($cau_hoi[$cot]) ?>
                                        <?php if ($la_dung): ?><span class="badge text-bg-success ms-2">Đáp án đúng</span><?php endif; ?>
                                        <?php if ($da_chon): ?><span class="badge text-bg-primary ms-1">Học sinh chọn</span><?php endif; ?>
                                    </div>
                                <?php endforeach; ?>
                                <div class="small text-secondary mt-2">
                                    Lựa chọn: <?= $cau_hoi["dap_an_chon"] === null ? "Chưa trả lời" : $escape($cau_hoi["dap_an_chon"]) ?>
                                    · <?= $cau_hoi["dung_sai"] === null ? "Chưa có trạng thái chấm câu" : ((int) $cau_hoi["dung_sai"] === 1 ? "Trả lời đúng" : "Trả lời sai") ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php elseif ($bai_lam_id !== null && !$loi_tai_du_lieu): ?>
            <div class="alert alert-warning" role="alert">Không tìm thấy bài làm được yêu cầu.</div>
            <a class="btn btn-outline-primary btn-sm" href="quan_ly_ket_qua.php"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Quay lại danh sách kết quả</a>
        <?php else: ?>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
                <div>
                    <nav aria-label="breadcrumb"><ol class="breadcrumb small mb-1"><li class="breadcrumb-item"><a href="index.php">Bảng điều khiển</a></li><li class="breadcrumb-item active" aria-current="page">Kết quả thi</li></ol></nav>
                    <h1 class="h5 fw-bold text-navy mb-1"><i class="bi bi-award-fill me-2 text-primary" aria-hidden="true"></i>QUẢN LÝ KẾT QUẢ THI</h1>
                    <p class="text-secondary small mb-0">Điểm đạt được xác định là từ <?= number_format($nguong_dat, 1, ",", ".") ?> điểm trở lên.</p>
                </div>
            </div>
            <?php if ($loi_tai_du_lieu): ?>
                <div class="alert alert-danger small shadow-sm" role="alert">Không thể tải dữ liệu kết quả thi lúc này. Vui lòng thử lại sau.</div>
            <?php else: ?>
                <section class="row g-3 mb-4" aria-label="Thống kê kết quả thi">
                    <div class="col-12 col-sm-6 col-lg-3"><article class="stat-card"><span class="stat-label">Tổng lượt thi</span><strong class="stat-value"><?= number_format($thong_ke["tong_luot_thi"], 0, ",", ".") ?></strong><span class="stat-note">Bao gồm lượt đang làm và đã nộp</span></article></div>
                    <div class="col-12 col-sm-6 col-lg-3"><article class="stat-card"><span class="stat-label">Bài đã nộp</span><strong class="stat-value"><?= number_format($thong_ke["so_bai_nop"], 0, ",", ".") ?></strong><span class="stat-note">Trạng thái đã nộp/đã chấm và có thời điểm nộp</span></article></div>
                    <div class="col-12 col-sm-6 col-lg-3"><article class="stat-card"><span class="stat-label">Điểm trung bình</span><strong class="stat-value"><?= $thong_ke["diem_trung_binh"] === null ? "—" : number_format((float) $thong_ke["diem_trung_binh"], 2, ",", ".") ?></strong><span class="stat-note">Chỉ bài đã nộp có điểm đã lưu (<?= number_format($thong_ke["so_bai_co_diem"], 0, ",", ".") ?> bài)</span></article></div>
                    <div class="col-12 col-sm-6 col-lg-3"><article class="stat-card"><span class="stat-label">Tỷ lệ đạt</span><strong class="stat-value"><?= $ty_le_dat === null ? "—" : number_format($ty_le_dat, 1, ",", ".") . "%" ?></strong><span class="stat-note"><?= number_format($thong_ke["so_bai_dat"], 0, ",", ".") ?> / <?= number_format($thong_ke["so_bai_co_diem"], 0, ",", ".") ?> bài có điểm từ <?= number_format($nguong_dat, 1, ",", ".") ?> trở lên</span></article></div>
                </section>

                <section class="filter-card" aria-label="Tìm kiếm và lọc kết quả">
                    <form method="GET" action="quan_ly_ket_qua.php" class="row g-2 align-items-end">
                        <div class="col-12 col-md-4"><label for="hoc_sinh" class="form-label small fw-semibold text-secondary mb-1">Tìm học sinh</label><input class="form-control form-control-sm" type="search" name="hoc_sinh" id="hoc_sinh" value="<?= $escape($tu_khoa_hoc_sinh) ?>" placeholder="Họ tên, tên đăng nhập hoặc email"></div>
                        <div class="col-12 col-sm-6 col-md-2"><label for="lop_hoc_id" class="form-label small fw-semibold text-secondary mb-1">Lớp</label><select class="form-select form-select-sm" name="lop_hoc_id" id="lop_hoc_id"><option value="">Tất cả lớp</option><?php foreach ($danh_sach_lop as $lop): ?><option value="<?= (int) $lop["id"] ?>" <?= $lop_hoc_id === (int) $lop["id"] ? "selected" : "" ?>><?= $escape($lop["ten_lop"]) ?> · Khối <?= $escape($lop["khoi_lop"]) ?></option><?php endforeach; ?></select></div>
                        <div class="col-12 col-sm-6 col-md-2"><label for="mon_hoc_id" class="form-label small fw-semibold text-secondary mb-1">Môn học</label><select class="form-select form-select-sm" name="mon_hoc_id" id="mon_hoc_id"><option value="">Tất cả môn</option><?php foreach ($danh_sach_mon as $mon): ?><option value="<?= (int) $mon["id"] ?>" <?= $mon_hoc_id === (int) $mon["id"] ? "selected" : "" ?>><?= $escape($mon["ten_mon"]) ?></option><?php endforeach; ?></select></div>
                        <div class="col-12 col-sm-8 col-md-3"><label for="ky_thi_id" class="form-label small fw-semibold text-secondary mb-1">Kỳ thi</label><select class="form-select form-select-sm" name="ky_thi_id" id="ky_thi_id"><option value="">Tất cả kỳ thi</option><?php foreach ($danh_sach_ky_thi as $ky_thi): ?><option value="<?= (int) $ky_thi["id"] ?>" <?= $ky_thi_id === (int) $ky_thi["id"] ? "selected" : "" ?>><?= $escape($ky_thi["ten_ky_thi"]) ?></option><?php endforeach; ?></select></div>
                        <div class="col-12 col-sm-4 col-md-1 d-flex gap-2"><button class="btn btn-primary btn-sm flex-grow-1" type="submit" title="Lọc"><i class="bi bi-funnel-fill" aria-hidden="true"></i></button><?php if ($tu_khoa_hoc_sinh !== "" || $lop_hoc_id !== null || $mon_hoc_id !== null || $ky_thi_id !== null): ?><a href="quan_ly_ket_qua.php" class="btn btn-outline-secondary btn-sm" title="Xóa bộ lọc"><i class="bi bi-arrow-counterclockwise"></i></a><?php endif; ?></div>
                    </form>
                </section>

                <section class="table-custom-card" aria-labelledby="resultsHeading">
                    <div class="d-flex flex-wrap align-items-center justify-content-between p-3 border-bottom bg-light"><h2 id="resultsHeading" class="h6 fw-bold mb-0 text-navy"><i class="bi bi-card-list me-1 text-primary" aria-hidden="true"></i>DANH SÁCH BÀI LÀM <span class="badge text-bg-primary rounded-pill ms-2"><?= count($danh_sach_ket_qua) ?></span></h2><small class="text-secondary">Dữ liệu trực tiếp từ MySQL</small></div>
                    <?php if (!$danh_sach_ket_qua): ?>
                        <div class="text-center py-5 text-secondary"><i class="bi bi-clipboard-x fs-1 d-block text-primary opacity-50 mb-2" aria-hidden="true"></i>Không tìm thấy bài làm phù hợp với bộ lọc.</div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light small text-secondary"><tr><th>Học sinh</th><th>Lớp</th><th>Môn học / Kỳ thi</th><th>Điểm</th><th>Bắt đầu</th><th>Nộp bài</th><th>Trạng thái</th><th class="text-end">Chi tiết</th></tr></thead>
                                <tbody>
                                    <?php foreach ($danh_sach_ket_qua as $ket_qua): ?>
                                        <?php $status = (string) $ket_qua["trang_thai"]; ?>
                                        <tr>
                                            <td><strong><?= $escape($ket_qua["ten_hoc_sinh"]) ?></strong><small class="d-block text-secondary"><?= $escape($ket_qua["ten_dang_nhap"]) ?></small></td>
                                            <td><?= $escape($ket_qua["ten_lop"]) ?><small class="d-block text-secondary">Khối <?= $escape($ket_qua["khoi_lop"]) ?> · <?= $escape($ket_qua["nam_hoc"]) ?></small></td>
                                            <td><strong class="d-block"><?= $escape($ket_qua["ten_mon"]) ?></strong><small class="text-secondary"><?= $escape($ket_qua["ten_ky_thi"]) ?></small><small class="d-block text-secondary">Đề: <?= $escape($ket_qua["ten_de"]) ?></small></td>
                                            <td class="fw-semibold"><?= $ket_qua["diem"] === null ? "—" : $escape(number_format((float) $ket_qua["diem"], 2, ",", ".")) ?></td>
                                            <td class="small"><?= $escape($format_datetime($ket_qua["thoi_gian_bat_dau"])) ?></td>
                                            <td class="small"><?= $escape($format_datetime($ket_qua["thoi_gian_nop"])) ?></td>
                                            <td><span class="badge <?= $class_trang_thai[$status] ?? "text-bg-secondary" ?>"><?= $escape($ten_trang_thai[$status] ?? $status) ?></span></td>
                                            <td class="text-end"><a class="btn btn-outline-primary btn-sm" href="quan_ly_ket_qua.php?bai_lam_id=<?= (int) $ket_qua["bai_lam_id"] ?>"><i class="bi bi-eye me-1" aria-hidden="true"></i>Xem</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <footer class="site-footer mt-5">
        <div class="container page-container footer-content">
            <a class="brand-lockup footer-brand" href="index.php">
                <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy"><strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong><small>TRƯỜNG TRUNG HỌC PHỔ THÔNG</small></span>
            </a>
            <p class="mb-0">Khu vực quản trị hệ thống thi trắc nghiệm trực tuyến THPT.</p>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>
</body>
</html>
