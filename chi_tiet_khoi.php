<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$khoi_raw = $_GET["khoi"] ?? "";
$khoi = is_string($khoi_raw) && in_array($khoi_raw, ["10", "11", "12"], true)
    ? $khoi_raw
    : null;

if ($khoi === null) {
    http_response_code(404);
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$dinh_dang_thoi_gian = static function ($value): string {
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};
$danh_sach_mon = [];
$danh_sach_ky_thi = [];
$loi_tai_du_lieu = false;

if ($khoi !== null) {
    try {
        require_once __DIR__ . "/cau_hinh/ket_noi_csdl.php";

        $stmt = $conn->query(
            "SELECT id, ma_mon, ten_mon, mo_ta
             FROM mon_hoc
             ORDER BY ten_mon, id"
        );
        $danh_sach_mon = $stmt->fetchAll();

        $stmt = $conn->prepare(
            "SELECT k.id, k.ten_ky_thi, k.ngay_bat_dau, k.ngay_ket_thuc,
                    l.ten_lop, l.khoi_lop, l.nam_hoc,
                    m.ten_mon, d.thoi_gian,
                    CASE
                        WHEN NOW() >= k.ngay_ket_thuc THEN 'da_ket_thuc'
                        WHEN NOW() < k.ngay_bat_dau THEN 'chua_bat_dau'
                        ELSE 'dang_dien_ra'
                    END AS trang_thai_thoi_gian
             FROM ky_thi AS k
             INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
             INNER JOIN de_thi AS d ON d.id = k.de_thi_id
             INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
             WHERE l.khoi_lop = :khoi_lop
             ORDER BY k.ngay_bat_dau DESC, k.id DESC"
        );
        $stmt->execute(["khoi_lop" => $khoi]);
        $danh_sach_ky_thi = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log("Public grade detail load error: " . $e->getMessage());
        http_response_code(500);
        $loi_tai_du_lieu = true;
        $danh_sach_mon = [];
        $danh_sach_ky_thi = [];
    }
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
$la_hoc_sinh = isset($_SESSION["user_id"], $_SESSION["vai_tro"])
    && $_SESSION["vai_tro"] === "hocsinh";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="<?= $khoi === null ? "Thông tin các khối lớp THPT." : "Môn học và lịch thi công khai dành cho học sinh khối " . $escape($khoi) . "." ?>">
    <title><?= $khoi === null ? "Không tìm thấy khối lớp" : "Khối " . $escape($khoi) ?> | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="tai_nguyen/css/giao_dien.css">
    <style>
        .grade-detail-hero {
            padding: 26px;
            border: 1px solid #e3edf9;
            border-radius: 12px;
            background: linear-gradient(110deg, #edf6ff, #fff);
        }
        .grade-detail-hero h1 { color: var(--navy); font-weight: 800; }
        .grade-detail-card {
            height: 100%;
            padding: 16px;
            border: 1px solid #e7eef8;
            border-radius: 9px;
            background: #fff;
        }
        .grade-detail-card p { color: var(--muted); }
        .exam-time { min-width: 185px; }
        @media (max-width: 575.98px) {
            .page-container { width: calc(100% - 28px); }
            .grade-detail-hero { padding: 19px; }
            .exam-time { min-width: 0; }
        }
    </style>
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
                <span class="brand-copy"><strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong><small>TRƯỜNG TRUNG HỌC PHỔ THÔNG</small></span>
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
                    <a class="btn btn-outline-primary btn-sm" href="dang_nhap.php"><i class="bi bi-person-fill" aria-hidden="true"></i> Đăng nhập</a>
                    <a class="btn btn-primary btn-sm" href="dang_nhap.php"><i class="bi bi-people-fill" aria-hidden="true"></i> Đăng ký</a>
                </div>
            </div>
        </nav>
    </header>

    <main class="container page-container py-4">
        <nav aria-label="Điều hướng phân cấp">
            <ol class="breadcrumb small">
                <li class="breadcrumb-item"><a href="index.php">Trang chủ</a></li>
                <li class="breadcrumb-item"><a href="index.php#khoi-lop">Khối lớp</a></li>
                <li class="breadcrumb-item active" aria-current="page"><?= $khoi === null ? "Không tìm thấy" : "Khối " . $escape($khoi) ?></li>
            </ol>
        </nav>

        <?php if ($khoi === null): ?>
            <section class="content-panel" role="alert">
                <h1 class="h5 fw-bold">Không tìm thấy khối lớp</h1>
                <p class="text-secondary">Vui lòng chọn Khối 10, Khối 11 hoặc Khối 12 từ trang chủ.</p>
                <a class="btn btn-outline-primary btn-sm" href="index.php#khoi-lop"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Về trang chủ</a>
            </section>
        <?php else: ?>
            <section class="grade-detail-hero mb-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div>
                        <span class="text-primary small fw-bold text-uppercase">Thông tin học tập</span>
                        <h1 class="h3 mt-1 mb-2">KHỐI <?= $escape($khoi) ?></h1>
                        <p class="text-secondary mb-0">Danh sách môn học và kỳ thi công khai dành cho các lớp thuộc khối <?= $escape($khoi) ?>.</p>
                    </div>
                    <a class="btn btn-outline-primary btn-sm" href="index.php#khoi-lop"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Chọn khối khác</a>
                </div>
            </section>

            <?php if ($loi_tai_du_lieu): ?>
                <div class="alert alert-danger" role="alert">Không thể tải thông tin khối lớp lúc này. Vui lòng thử lại sau.</div>
            <?php else: ?>
                <section class="content-panel mb-4" aria-labelledby="subjectsTitle">
                    <div class="panel-heading">
                        <h2 id="subjectsTitle"><i class="bi bi-book-half" aria-hidden="true"></i> MÔN HỌC</h2>
                        <span class="small text-secondary"><?= number_format(count($danh_sach_mon), 0, ",", ".") ?> môn trong hệ thống</span>
                    </div>
                    <p class="small text-secondary">Hệ thống hiện chưa lưu phân công môn học riêng theo từng khối; danh sách dưới đây gồm các môn học thực tế đang có.</p>
                    <?php if (!$danh_sach_mon): ?>
                        <div class="text-center text-secondary py-4" role="status">Hiện chưa có môn học.</div>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($danh_sach_mon as $mon): ?>
                                <div class="col-12 col-sm-6 col-lg-4">
                                    <article class="grade-detail-card">
                                        <h3 class="h6 fw-bold mb-2"><i class="bi bi-journal-bookmark-fill text-primary me-2" aria-hidden="true"></i><?= $escape($mon["ten_mon"]) ?></h3>
                                        <?php if (!empty($mon["mo_ta"])): ?>
                                            <p class="small mb-0"><?= nl2br($escape($mon["mo_ta"])) ?></p>
                                        <?php else: ?>
                                            <p class="small mb-0">Môn học trong chương trình THPT.</p>
                                        <?php endif; ?>
                                    </article>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="content-panel" aria-labelledby="examsTitle">
                    <div class="panel-heading">
                        <h2 id="examsTitle"><i class="bi bi-journal-text" aria-hidden="true"></i> KỲ THI CỦA KHỐI <?= $escape($khoi) ?></h2>
                        <span class="small text-secondary"><?= number_format(count($danh_sach_ky_thi), 0, ",", ".") ?> kỳ thi</span>
                    </div>
                    <?php if (!$danh_sach_ky_thi): ?>
                        <div class="text-center py-5 text-secondary" role="status">
                            <i class="bi bi-inbox d-block fs-1 text-primary mb-3" aria-hidden="true"></i>
                            Hiện chưa có kỳ thi được phân công cho các lớp thuộc Khối <?= $escape($khoi) ?>.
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
                                            <td class="small exam-time">
                                                <span class="d-block"><strong>Từ:</strong> <?= $escape($dinh_dang_thoi_gian($ky_thi["ngay_bat_dau"])) ?></span>
                                                <span class="d-block"><strong>Đến:</strong> <?= $escape($dinh_dang_thoi_gian($ky_thi["ngay_ket_thuc"])) ?></span>
                                                <span class="d-block text-secondary"><?= number_format((int) $ky_thi["thoi_gian"], 0, ",", ".") ?> phút</span>
                                            </td>
                                            <td><span class="badge <?= $class_trang_thai[$trang_thai] ?? "text-bg-secondary" ?>"><?= $escape($ten_trang_thai[$trang_thai] ?? "Chưa xác định") ?></span></td>
                                            <td>
                                                <?php if ($la_hoc_sinh): ?>
                                                    <a class="btn btn-primary btn-sm" href="hoc_sinh/ky_thi.php?vao_thi=<?= (int) $ky_thi["id"] ?>">Vào kỳ thi</a>
                                                <?php else: ?>
                                                    <a class="btn btn-outline-primary btn-sm" href="dang_nhap.php">Đăng nhập để thi</a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-secondary mt-3 mb-0">Chỉ học sinh đăng nhập thuộc lớp được phân công mới có thể tham gia. Hệ thống sẽ xác minh lớp và thời gian thi phía máy chủ.</p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <footer class="site-footer" id="lien-he">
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
