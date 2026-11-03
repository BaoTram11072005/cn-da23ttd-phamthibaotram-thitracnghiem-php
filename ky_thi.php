<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$dinh_dang_thoi_gian = static function ($value): string {
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};
$read_string = static function (array $source, string $key): string {
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : "";
};

$tu_khoa = $read_string($_GET, "tu_khoa");
$khoi_raw = $_GET["khoi_lop"] ?? "";
$trang_thai_raw = $_GET["trang_thai"] ?? "";
$khoi_hop_le = ["10", "11", "12"];
$trang_thai_hop_le = ["chua_bat_dau", "dang_dien_ra", "da_ket_thuc"];
$loi_bo_loc = false;
$khoi_lop = "";
$trang_thai_loc = "";

if ($khoi_raw !== "") {
    if (is_string($khoi_raw) && in_array($khoi_raw, $khoi_hop_le, true)) {
        $khoi_lop = $khoi_raw;
    } else {
        $loi_bo_loc = true;
    }
}
if ($trang_thai_raw !== "") {
    if (is_string($trang_thai_raw) && in_array($trang_thai_raw, $trang_thai_hop_le, true)) {
        $trang_thai_loc = $trang_thai_raw;
    } else {
        $loi_bo_loc = true;
    }
}

$da_dang_nhap = isset($_SESSION["user_id"], $_SESSION["vai_tro"]);
$la_hoc_sinh = $da_dang_nhap && $_SESSION["vai_tro"] === "hocsinh";
$id_hoc_sinh = $la_hoc_sinh
    ? filter_var($_SESSION["user_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
if ($id_hoc_sinh === false) {
    $id_hoc_sinh = 0;
}

$danh_sach_ky_thi = [];
$loi_tai_du_lieu = false;
$where = [];
$params = ["hoc_sinh_id" => $id_hoc_sinh];
$trang_thai_sql = "CASE
    WHEN NOW() >= k.ngay_ket_thuc THEN 'da_ket_thuc'
    WHEN NOW() < k.ngay_bat_dau THEN 'chua_bat_dau'
    ELSE 'dang_dien_ra'
END";

if ($tu_khoa !== "") {
    $where[] = "(k.ten_ky_thi LIKE :tu_khoa_ten_ky_thi
                 OR m.ten_mon LIKE :tu_khoa_ten_mon)";
    $tu_khoa_like = "%" . $tu_khoa . "%";
    $params["tu_khoa_ten_ky_thi"] = $tu_khoa_like;
    $params["tu_khoa_ten_mon"] = $tu_khoa_like;
}
if ($khoi_lop !== "") {
    $where[] = "l.khoi_lop = :khoi_lop";
    $params["khoi_lop"] = $khoi_lop;
}
if ($trang_thai_loc !== "") {
    $where[] = $trang_thai_sql . " = :trang_thai";
    $params["trang_thai"] = $trang_thai_loc;
}
if ($loi_bo_loc) {
    $where[] = "1 = 0";
}

try {
    require_once __DIR__ . "/cau_hinh/ket_noi_csdl.php";
    $sql = "
        SELECT k.id, k.ten_ky_thi, k.ngay_bat_dau, k.ngay_ket_thuc,
               d.thoi_gian, m.ten_mon,
               l.id AS lop_hoc_id, l.ten_lop, l.khoi_lop, l.nam_hoc,
               {$trang_thai_sql} AS trang_thai_thoi_gian,
               hs.id AS hoc_sinh_da_xac_thuc,
               hs.lop_hoc_id AS lop_hoc_hoc_sinh
        FROM ky_thi AS k
        INNER JOIN de_thi AS d ON d.id = k.de_thi_id
        INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
        INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
        LEFT JOIN nguoi_dung AS hs
            ON hs.id = :hoc_sinh_id
           AND hs.vai_tro = 'hocsinh'
        " . ($where ? "WHERE " . implode(" AND ", $where) : "") . "
        ORDER BY k.ngay_bat_dau DESC, k.id DESC
    ";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $danh_sach_ky_thi = $stmt->fetchAll();
    foreach ($danh_sach_ky_thi as &$ky_thi) {
        $ky_thi["hoc_sinh_du_dieu_kien"] = $ky_thi["hoc_sinh_da_xac_thuc"] !== null
            && (int) $ky_thi["lop_hoc_hoc_sinh"] === (int) $ky_thi["lop_hoc_id"];
    }
    unset($ky_thi);
} catch (PDOException $e) {
    error_log("Public exam listing query error: " . $e->getMessage());
    http_response_code(500);
    $loi_tai_du_lieu = true;
    $danh_sach_ky_thi = [];
}

$ten_trang_thai = [
    "chua_bat_dau" => "Sắp diễn ra",
    "dang_dien_ra" => "Đang diễn ra",
    "da_ket_thuc" => "Đã kết thúc",
];
$class_trang_thai = [
    "chua_bat_dau" => "text-bg-primary",
    "dang_dien_ra" => "text-bg-success",
    "da_ket_thuc" => "text-bg-secondary",
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Danh sách kỳ thi của hệ thống thi trắc nghiệm trực tuyến THPT.">
    <title>Kỳ thi | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="tai_nguyen/css/giao_dien.css">
</head>
<body>
    <header class="site-header">
        <nav class="navbar navbar-expand-xl container page-container" aria-label="Điều hướng chính">
            <a class="navbar-brand brand-lockup" href="index.php" aria-label="Trang chủ hệ thống thi trắc nghiệm">
                <svg class="brand-mark" viewBox="0 0 64 64" role="img" aria-label="Logo quyển sách và mũ tốt nghiệp">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy">
                    <strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong>
                    <small>TRƯỜNG TRUNG HỌC PHỔ THÔNG</small>
                </span>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavigation" aria-controls="mainNavigation" aria-expanded="false" aria-label="Mở menu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="mainNavigation">
                <ul class="navbar-nav mx-auto main-nav">
                    <li class="nav-item"><a class="nav-link" href="index.php#trang-chu">Trang chủ</a></li>
                    <li class="nav-item"><a class="nav-link" href="gioi_thieu.php">Giới thiệu</a></li>
                    <li class="nav-item"><a class="nav-link active" href="ky_thi.php" aria-current="page">Kỳ thi</a></li>
                    <li class="nav-item"><a class="nav-link" href="mon_hoc.php">Môn học</a></li>
                    <li class="nav-item"><a class="nav-link" href="huong_dan.php">Hướng dẫn</a></li>
                    <li class="nav-item"><a class="nav-link" href="tin_tuc.php">Tin tức</a></li>
                    <li class="nav-item"><a class="nav-link" href="lien_he.php">Liên hệ</a></li>
                </ul>
                <div class="account-actions">
                    <a class="btn btn-outline-primary btn-sm" href="dang_nhap.php"><i class="bi bi-person-fill"></i> Đăng nhập</a>
                    <a class="btn btn-primary btn-sm" href="dang_nhap.php"><i class="bi bi-people-fill"></i> Đăng ký</a>
                </div>
            </div>
        </nav>
    </header>

    <main class="container page-container py-4">
        <nav aria-label="Điều hướng phân cấp">
            <ol class="breadcrumb small">
                <li class="breadcrumb-item"><a href="index.php">Trang chủ</a></li>
                <li class="breadcrumb-item active" aria-current="page">Kỳ thi</li>
            </ol>
        </nav>

        <section class="content-panel mb-3" aria-labelledby="examPageTitle">
            <div class="panel-heading">
                <h1 id="examPageTitle" class="h5 mb-0"><i class="bi bi-journal-text" aria-hidden="true"></i> DANH SÁCH KỲ THI</h1>
                <a href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Về trang chủ</a>
            </div>

            <form method="get" action="ky_thi.php" aria-label="Tìm kiếm và lọc kỳ thi">
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-6">
                        <label for="examSearch" class="form-label small fw-semibold">Tìm kiếm kỳ thi</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light" aria-hidden="true"><i class="bi bi-search"></i></span>
                            <input id="examSearch" name="tu_khoa" class="form-control" type="search" value="<?= $escape($tu_khoa) ?>" placeholder="Tìm theo tên kỳ thi hoặc môn học">
                        </div>
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label for="gradeFilter" class="form-label small fw-semibold">Khối lớp</label>
                        <select id="gradeFilter" name="khoi_lop" class="form-select">
                            <option value="">Tất cả khối lớp</option>
                            <?php foreach ($khoi_hop_le as $khoi): ?>
                                <option value="<?= $escape($khoi) ?>" <?= $khoi_lop === $khoi ? "selected" : "" ?>>Khối <?= $escape($khoi) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label for="statusFilter" class="form-label small fw-semibold">Trạng thái</label>
                        <select id="statusFilter" name="trang_thai" class="form-select">
                            <option value="">Tất cả trạng thái</option>
                            <option value="chua_bat_dau" <?= $trang_thai_loc === "chua_bat_dau" ? "selected" : "" ?>>Sắp diễn ra</option>
                            <option value="dang_dien_ra" <?= $trang_thai_loc === "dang_dien_ra" ? "selected" : "" ?>>Đang diễn ra</option>
                            <option value="da_ket_thuc" <?= $trang_thai_loc === "da_ket_thuc" ? "selected" : "" ?>>Đã kết thúc</option>
                        </select>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                    <button class="btn btn-primary btn-sm" type="submit"><i class="bi bi-funnel-fill me-1" aria-hidden="true"></i>Lọc kỳ thi</button>
                    <?php if ($tu_khoa !== "" || $khoi_lop !== "" || $trang_thai_loc !== "" || $loi_bo_loc): ?>
                        <a class="btn btn-outline-secondary btn-sm" href="ky_thi.php"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Xóa bộ lọc</a>
                    <?php endif; ?>
                    <span class="small text-secondary"><?= number_format(count($danh_sach_ky_thi), 0, ",", ".") ?> kỳ thi</span>
                </div>
            </form>
        </section>

        <?php if ($loi_bo_loc): ?>
            <div class="alert alert-warning small" role="alert">Bộ lọc không hợp lệ. Vui lòng chọn lại khối lớp hoặc trạng thái.</div>
        <?php endif; ?>
        <?php if ($loi_tai_du_lieu): ?>
            <div class="alert alert-danger small" role="alert">Không thể tải danh sách kỳ thi lúc này. Vui lòng thử lại sau.</div>
        <?php endif; ?>

        <section class="content-panel" aria-label="Bảng danh sách kỳ thi">
            <?php if (!$loi_tai_du_lieu): ?>
                <?php if (!$danh_sach_ky_thi): ?>
                    <div class="text-center py-5 text-secondary" role="status">
                        <i class="bi bi-inbox d-block fs-1 text-primary mb-3" aria-hidden="true"></i>
                        Không tìm thấy kỳ thi phù hợp với bộ lọc.
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">Tên kỳ thi</th>
                                    <th scope="col">Môn học</th>
                                    <th scope="col">Lớp áp dụng</th>
                                    <th scope="col">Thời gian</th>
                                    <th scope="col">Thời lượng</th>
                                    <th scope="col">Trạng thái</th>
                                    <th scope="col">Tham gia</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($danh_sach_ky_thi as $ky_thi): ?>
                                    <?php $trang_thai = (string) $ky_thi["trang_thai_thoi_gian"]; ?>
                                    <tr>
                                        <td class="fw-semibold"><?= $escape($ky_thi["ten_ky_thi"]) ?></td>
                                        <td><?= $escape($ky_thi["ten_mon"]) ?></td>
                                        <td><?= $escape($ky_thi["ten_lop"]) ?><small class="d-block text-secondary">Khối <?= $escape($ky_thi["khoi_lop"]) ?> · <?= $escape($ky_thi["nam_hoc"]) ?></small></td>
                                        <td class="small">
                                            <span class="d-block"><strong>Từ:</strong> <?= $escape($dinh_dang_thoi_gian($ky_thi["ngay_bat_dau"])) ?></span>
                                            <span class="d-block"><strong>Đến:</strong> <?= $escape($dinh_dang_thoi_gian($ky_thi["ngay_ket_thuc"])) ?></span>
                                        </td>
                                        <td><?= number_format((int) $ky_thi["thoi_gian"], 0, ",", ".") ?> phút</td>
                                        <td><span class="badge <?= $class_trang_thai[$trang_thai] ?? "text-bg-secondary" ?>"><?= $escape($ten_trang_thai[$trang_thai] ?? "Chưa xác định") ?></span></td>
                                        <td>
                                            <?php if ($trang_thai === "chua_bat_dau"): ?>
                                                <span class="btn btn-light border btn-sm text-secondary" aria-disabled="true">Chưa đến giờ thi</span>
                                            <?php elseif ($trang_thai === "da_ket_thuc"): ?>
                                                <span class="btn btn-light border btn-sm text-secondary" aria-disabled="true">Đã kết thúc</span>
                                            <?php elseif (!$da_dang_nhap): ?>
                                                <a class="btn btn-outline-primary btn-sm" href="dang_nhap.php">Đăng nhập để thi</a>
                                            <?php elseif ($la_hoc_sinh && $ky_thi["hoc_sinh_du_dieu_kien"]): ?>
                                                <a class="btn btn-primary btn-sm" href="hoc_sinh/ky_thi.php?vao_thi=<?= (int) $ky_thi["id"] ?>">Vào thi</a>
                                            <?php elseif ($la_hoc_sinh): ?>
                                                <span class="btn btn-light border btn-sm text-secondary" aria-disabled="true">Không thuộc lớp áp dụng</span>
                                            <?php else: ?>
                                                <span class="btn btn-light border btn-sm text-secondary" aria-disabled="true">Chỉ dành cho học sinh</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>
    </main>

    <footer class="site-footer">
        <div class="container page-container footer-content">
            <a class="brand-lockup footer-brand" href="index.php">
                <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy"><strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong><small>TRƯỜNG TRUNG HỌC PHỔ THÔNG</small></span>
            </a>
            <p>Nền tảng ôn tập và kiểm tra trực tuyến dành cho học sinh THPT.</p>
            <div class="footer-links"><a href="index.php#gioi-thieu">Giới thiệu</a><a href="ky_thi.php">Kỳ thi</a><a href="mon_hoc.php">Môn học</a><a href="dang_nhap.php">Đăng nhập</a></div>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
