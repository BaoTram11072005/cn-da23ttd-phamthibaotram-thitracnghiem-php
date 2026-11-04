<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$hero_start_url = "dang_nhap.php";
if (isset($_SESSION["user_id"], $_SESSION["vai_tro"])) {
    switch ($_SESSION["vai_tro"]) {
        case "hocsinh":
            $hero_start_url = "hoc_sinh/ky_thi.php";
            break;
        case "giaovien":
            $hero_start_url = "giao_vien/index.php";
            break;
        case "admin":
            $hero_start_url = "admin/index.php";
            break;
    }
}

// ── Thống kê trang chủ ────────────────────────────────────────────────────────
// Dùng PDO từ cau_hinh/ket_noi_csdl.php. Nếu CSDL không kết nối được, trang
// vẫn hiển thị bình thường với giá trị mặc định "—".
$stat_hoc_sinh   = "—";
$stat_giao_vien  = "—";
$stat_mon_hoc    = "—";
$stat_ky_thi     = "—";
$stat_ty_le      = "Chưa có dữ liệu";
$thong_bao_moi   = [];
$loi_tai_thong_bao = false;

try {
    require_once __DIR__ . "/cau_hinh/ket_noi_csdl.php";

    // 1. Tổng học sinh
    $stat_hoc_sinh = number_format(
        (int) $conn->query(
            "SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'hocsinh'"
        )->fetchColumn(),
        0, ",", "."
    );

    // 2. Giáo viên đã được phê duyệt
    $stat_giao_vien = number_format(
        (int) $conn->query(
            "SELECT COUNT(*) FROM nguoi_dung
             WHERE vai_tro = 'giaovien' AND trang_thai_duyet = 'da_duyet'"
        )->fetchColumn(),
        0, ",", "."
    );

    // 3. Tổng môn học
    $stat_mon_hoc = number_format(
        (int) $conn->query(
            "SELECT COUNT(*) FROM mon_hoc"
        )->fetchColumn(),
        0, ",", "."
    );

    // 4. Kỳ thi đã kết thúc (ngay_ket_thuc < NOW())
    $stat_ky_thi = number_format(
        (int) $conn->query(
            "SELECT COUNT(*) FROM ky_thi WHERE ngay_ket_thuc < NOW()"
        )->fetchColumn(),
        0, ",", "."
    );

    // 5. Tỷ lệ hoàn thành: số bài đã nộp (thoi_gian_nop IS NOT NULL) / tổng lượt làm bài
    $row = $conn->query(
        "SELECT
             COUNT(*)                                        AS tong_luot,
             SUM(thoi_gian_nop IS NOT NULL)                 AS so_da_nop
         FROM bai_lam"
    )->fetch();

    $tong_luot = (int) ($row["tong_luot"] ?? 0);
    $so_da_nop = (int) ($row["so_da_nop"] ?? 0);

    if ($tong_luot > 0) {
        $ty_le = round($so_da_nop / $tong_luot * 100);
        $stat_ty_le = $ty_le . "%";
    }
    // Nếu tong_luot = 0 → giữ nguyên "Chưa có dữ liệu"

} catch (Throwable $e) {
    error_log("Trang chu - loi tai thong ke: " . $e->getMessage());
    // Giữ nguyên giá trị mặc định "—" / "Chưa có dữ liệu"
}

try {
    $stmt = $conn->prepare(
        "SELECT id, tieu_de, noi_dung, ngay_tao
         FROM tin_tuc
         WHERE trang_thai = :trang_thai
         ORDER BY ngay_tao DESC, id DESC
         LIMIT 4"
    );
    $stmt->execute(["trang_thai" => "da_xuat_ban"]);
    $thong_bao_moi = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Trang chu - loi tai thong bao: " . $e->getMessage());
    $loi_tai_thong_bao = true;
}

$danh_sach_mon_noi_bat = [];
$loi_tai_mon_hoc = false;
try {
    $stmt = $conn->prepare(
        "SELECT m.id, m.ten_mon, COUNT(q.id) AS so_cau_hoi
         FROM mon_hoc AS m
         LEFT JOIN cau_hoi AS q ON q.mon_hoc_id = m.id
         GROUP BY m.id, m.ten_mon
         ORDER BY m.ten_mon, m.id
         LIMIT 8"
    );
    $stmt->execute();
    $danh_sach_mon_noi_bat = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Trang chu - loi tai mon hoc noi bat: " . $e->getMessage());
    $loi_tai_mon_hoc = true;
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Nền tảng luyện thi trắc nghiệm trực tuyến dành cho học sinh THPT.">
    <title>Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css" rel="stylesheet">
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
                    <li class="nav-item"><a class="nav-link active" href="#trang-chu">Trang chủ</a></li>
                    <li class="nav-item"><a class="nav-link" href="gioi_thieu.php">Giới thiệu</a></li>
                    <li class="nav-item"><a class="nav-link" href="ky_thi.php">Kỳ thi</a></li>
                    <li class="nav-item"><a class="nav-link" href="mon_hoc.php">Môn học</a></li>
                    <li class="nav-item"><a class="nav-link" href="huong_dan.php">Hướng dẫn</a></li>
                    <li class="nav-item"><a class="nav-link" href="tin_tuc.php">Tin tức</a></li>
                    <li class="nav-item"><a class="nav-link" href="#lien-he">Liên hệ</a></li>
                </ul>
                <form class="header-search" role="search" method="get" action="tim_kiem.php">
                    <label class="visually-hidden" for="homeSearchInput">Tìm kiếm môn học, kỳ thi hoặc thông báo</label>
                    <input id="homeSearchInput" name="q" type="search" placeholder="Tìm kiếm..." autocomplete="off">
                    <button type="submit" aria-label="Tìm kiếm"><i class="bi bi-search"></i></button>
                </form>
                <div class="account-actions">
                    <a class="btn btn-outline-primary btn-sm" href="dang_nhap.php"><i class="bi bi-person-fill"></i> Đăng nhập</a>
                    <a class="btn btn-primary btn-sm" href="dang_nhap.php"><i class="bi bi-people-fill"></i> Đăng ký</a>
                </div>
            </div>
        </nav>
    </header>

    <main id="trang-chu">
        <section class="hero-section" id="gioi-thieu">
            <div class="hero-photo" role="img" aria-label="Các bạn học sinh cùng nhau học tập trong lớp"></div>
            <div class="hero-shade"></div>
            <div class="container page-container hero-content">
                <div class="hero-copy">
                    <span class="eyebrow">NỀN TẢNG HỌC TẬP TRỰC TUYẾN</span>
                    <h1>THI TRẮC NGHIỆM TRỰC TUYẾN<br><span>DÀNH CHO HỌC SINH THPT</span></h1>
                    <h2>Khối 10 - Khối 11 - Khối 12</h2>
                    <p>Hệ thống giúp tổ chức kỳ thi trực tuyến an toàn, tiện lợi,<br class="desktop-break"> hỗ trợ học sinh ôn tập, làm bài và tra cứu kết quả dễ dàng.</p>
                    <div class="hero-actions">
                        <a class="btn btn-primary" href="<?= htmlspecialchars($hero_start_url, ENT_QUOTES, 'UTF-8') ?>"><i class="bi bi-play-circle-fill"></i> Bắt đầu làm bài</a>
                        <a class="btn btn-outline-primary" href="gioi_thieu.php">Tìm hiểu thêm</a>
                    </div>
                </div>
                <div class="hero-note" aria-label="Thông điệp học tập">
                    <span>Học hôm nay<br>vững bước tương lai</span>
                    <i class="bi bi-arrow-down-right"></i>
                </div>
                <div class="hero-benefits" aria-label="Lợi ích của hệ thống">
                    <div><span class="benefit-icon pink"><i class="bi bi-display"></i></span><span>Làm bài trực tuyến mọi lúc, mọi nơi</span></div>
                    <div><span class="benefit-icon green"><i class="bi bi-shield-lock-fill"></i></span><span>Đề thi được quản lý chặt chẽ</span></div>
                    <div><span class="benefit-icon orange"><i class="bi bi-bar-chart-line-fill"></i></span><span>Chấm điểm tự động, kết quả chính xác</span></div>
                    <div><span class="benefit-icon purple"><i class="bi bi-people-fill"></i></span><span>Hỗ trợ học sinh, giáo viên, quản trị viên</span></div>
                </div>
            </div>
        </section>

        <div class="container page-container">
            <section class="stats-strip" aria-label="Thống kê hệ thống">
                <div class="stat-item"><span class="stat-icon blue"><i class="bi bi-people-fill"></i></span><div><strong><?= htmlspecialchars($stat_hoc_sinh, ENT_QUOTES, 'UTF-8') ?></strong><small>Học sinh</small></div></div>
                <div class="stat-item"><span class="stat-icon green"><i class="bi bi-person-fill"></i></span><div><strong><?= htmlspecialchars($stat_giao_vien, ENT_QUOTES, 'UTF-8') ?></strong><small>Giáo viên</small></div></div>
                <div class="stat-item"><span class="stat-icon purple"><i class="bi bi-book-half"></i></span><div><strong><?= htmlspecialchars($stat_mon_hoc, ENT_QUOTES, 'UTF-8') ?></strong><small>Môn học</small></div></div>
                <div class="stat-item"><span class="stat-icon pink"><i class="bi bi-journal-text"></i></span><div><strong><?= htmlspecialchars($stat_ky_thi, ENT_QUOTES, 'UTF-8') ?></strong><small>Kỳ thi đã kết thúc</small></div></div>
                <div class="stat-item"><span class="stat-icon orange"><i class="bi bi-trophy-fill"></i></span><div><strong><?= htmlspecialchars($stat_ty_le, ENT_QUOTES, 'UTF-8') ?></strong><small>Tỷ lệ hoàn thành</small></div></div>
            </section>

            <section class="grade-grid" id="khoi-lop" aria-label="Chọn khối lớp">
                <article class="grade-card grade-10">
                    <div class="grade-copy"><h2>KHỐI 10</h2><p>Các môn học và kỳ thi dành cho học sinh lớp 10.</p><a href="chi_tiet_khoi.php?khoi=10" class="btn btn-outline-primary btn-sm">Xem chi tiết <i class="bi bi-arrow-right"></i></a></div>
                    <span class="grade-number" aria-hidden="true">10</span>
                    <img src="tai_nguyen/hinh_anh/Hình ảnh giáo viên/khoi10.jpg" alt="" loading="lazy">
                </article>
                <article class="grade-card grade-11">
                    <div class="grade-copy"><h2>KHỐI 11</h2><p>Các môn học và kỳ thi dành cho học sinh lớp 11.</p><a href="chi_tiet_khoi.php?khoi=11" class="btn btn-outline-primary btn-sm">Xem chi tiết <i class="bi bi-arrow-right"></i></a></div>
                    <span class="grade-number" aria-hidden="true">11</span>
                    <img src="tai_nguyen/hinh_anh/Hình ảnh giáo viên/khoi11.jpg" alt="" loading="lazy">
                </article>
                <article class="grade-card grade-12">
                    <div class="grade-copy"><h2>KHỐI 12</h2><p>Các môn học và kỳ thi dành cho học sinh lớp 12.</p><a href="chi_tiet_khoi.php?khoi=12" class="btn btn-outline-primary btn-sm">Xem chi tiết <i class="bi bi-arrow-right"></i></a></div>
                    <span class="grade-number" aria-hidden="true">12</span>
                    <img src="tai_nguyen/hinh_anh/Hình ảnh giáo viên/khoi12.jpg" alt="" loading="lazy">
                </article>
            </section>

            <section class="feature-grid" id="tinh-nang" aria-label="Tính năng nổi bật">
                <article class="feature-card"><span class="feature-icon green"><i class="bi bi-card-checklist"></i></span><div><h3>Đề thi đa dạng</h3><p>Nhiều dạng câu hỏi, phù hợp với chương trình THPT.</p></div></article>
                <article class="feature-card"><span class="feature-icon blue"><i class="bi bi-lock-fill"></i></span><div><h3>Bảo mật an toàn</h3><p>Đảm bảo tính công bằng, chống gian lận hiệu quả.</p></div></article>
                <article class="feature-card"><span class="feature-icon orange"><i class="bi bi-clock-fill"></i></span><div><h3>Làm bài linh hoạt</h3><p>Thi trực tuyến mọi lúc, mọi nơi trên nhiều thiết bị.</p></div></article>
                <article class="feature-card"><span class="feature-icon purple"><i class="bi bi-bar-chart-fill"></i></span><div><h3>Kết quả nhanh chóng</h3><p>Chấm điểm tự động, hiển thị ngay sau khi nộp bài.</p></div></article>
                <article class="feature-card"><span class="feature-icon pink"><i class="bi bi-people-fill"></i></span><div><h3>Hỗ trợ nhiều vai trò</h3><p>Quản trị viên, giáo viên, học sinh.</p></div></article>
            </section>

            <section class="content-grid">
                <article class="content-panel notices-panel" id="thong-bao">
                    <div class="panel-heading">
                        <h2><i class="bi bi-bell-fill"></i> THÔNG BÁO MỚI NHẤT</h2>
                        <a href="tin_tuc.php">Xem tất cả <i class="bi bi-arrow-right"></i></a>
                    </div>
                    <div class="notice-list">
                        <?php if ($loi_tai_thong_bao): ?>
                            <p class="text-secondary small mb-0 py-2">Chưa thể tải thông báo lúc này. Vui lòng thử lại sau.</p>
                        <?php elseif (!$thong_bao_moi): ?>
                            <p class="text-secondary small mb-0 py-2">Hiện chưa có thông báo mới</p>
                        <?php else: ?>
                            <?php foreach ($thong_bao_moi as $thong_bao): ?>
                                <?php
                                $ngay_dang = is_string($thong_bao["ngay_tao"] ?? null)
                                    ? strtotime($thong_bao["ngay_tao"])
                                    : false;
                                $ngay_hop_le = $ngay_dang !== false;
                                $tieu_de_thong_bao = htmlspecialchars(
                                    (string) ($thong_bao["tieu_de"] ?? ""),
                                    ENT_QUOTES,
                                    "UTF-8"
                                );
                                $tom_tat = html_entity_decode(
                                    strip_tags((string) ($thong_bao["noi_dung"] ?? "")),
                                    ENT_QUOTES | ENT_HTML5,
                                    "UTF-8"
                                );
                                $tom_tat = preg_replace("/\\s+/u", " ", $tom_tat);
                                if ($tom_tat === null) {
                                    $tom_tat = preg_replace("/\\s+/", " ", strip_tags((string) ($thong_bao["noi_dung"] ?? ""))) ?? "";
                                }
                                $tom_tat = trim($tom_tat);
                                if (mb_strlen($tom_tat, "UTF-8") > 120) {
                                    $tom_tat = mb_substr($tom_tat, 0, 120, "UTF-8") . "…";
                                }
                                $la_moi = $ngay_hop_le
                                    && $ngay_dang <= time()
                                    && $ngay_dang >= time() - 7 * 24 * 60 * 60;
                                ?>
                                <a href="tin_tuc.php?id=<?= (int) $thong_bao["id"] ?>" class="notice-item searchable-item">
                                    <span class="notice-date">
                                        <strong><?= $ngay_hop_le ? date("d", $ngay_dang) : "—" ?></strong>
                                        <?php if ($ngay_hop_le): ?><small>Th<?= date("m", $ngay_dang) ?></small><?php endif; ?>
                                    </span>
                                    <span class="notice-copy">
                                        <strong><?= $tieu_de_thong_bao ?><?= $la_moi ? ' <em>Mới</em>' : "" ?></strong>
                                        <small><?= htmlspecialchars($tom_tat, ENT_QUOTES, "UTF-8") ?></small>
                                    </span>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </article>

                <article class="content-panel subjects-panel" id="mon-hoc">
                    <div class="panel-heading">
                        <h2><i class="bi bi-book-half"></i> MÔN HỌC NỔI BẬT</h2>
                        <a href="mon_hoc.php">Xem tất cả <i class="bi bi-arrow-right"></i></a>
                    </div>
                    <div class="subject-grid">
                        <?php if ($loi_tai_mon_hoc): ?>
                            <p class="text-secondary small mb-0 py-2">Chưa thể tải danh sách môn học lúc này. Vui lòng thử lại sau.</p>
                        <?php elseif (!$danh_sach_mon_noi_bat): ?>
                            <p class="text-secondary small mb-0 py-2">Hiện chưa có môn học nào</p>
                        <?php else: ?>
                            <?php foreach ($danh_sach_mon_noi_bat as $mon_hoc): ?>
                                <?php
                                $ten_mon = trim((string) ($mon_hoc["ten_mon"] ?? ""));
                                $ten_mon_chuan_hoa = mb_strtolower($ten_mon, "UTF-8");
                                $bieu_tuong_mon = [
                                    "toán học" => "bi bi-calculator-fill subject-blue",
                                    "vật lý" => "fa-solid fa-atom subject-blue",
                                    "hóa học" => "fa-solid fa-flask subject-purple",
                                    "sinh học" => "fa-solid fa-dna subject-green",
                                    "tiếng anh" => "bi bi-alphabet subject-blue",
                                    "tin học" => "bi bi-display subject-blue",
                                    "ngữ văn" => "bi bi-journal-bookmark-fill subject-coral",
                                    "lịch sử" => "bi bi-bank2 subject-orange",
                                ][$ten_mon_chuan_hoa] ?? "bi bi-book-half subject-blue";
                                ?>
                                <a class="subject-card searchable-item" href="mon_hoc.php?id=<?= (int) $mon_hoc["id"] ?>">
                                    <i class="<?= htmlspecialchars($bieu_tuong_mon, ENT_QUOTES, "UTF-8") ?>"></i>
                                    <strong><?= htmlspecialchars($ten_mon, ENT_QUOTES, "UTF-8") ?></strong>
                                    <small><?= number_format((int) $mon_hoc["so_cau_hoi"], 0, ",", ".") ?> câu hỏi</small>
                                    <span>Xem chi tiết</span>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </article>

                <a href="#gioi-thieu" class="school-promo" aria-label="Cùng kiến thức vững tới tương lai">
                    <span class="promo-overlay"></span>
                    <span class="promo-copy"><strong>CÙNG KIẾN THỨC<br>VỮNG TỚI TƯƠNG LAI</strong><small>Thi trực tuyến - Học chủ động<br>Kết quả minh bạch</small></span>
                    <span class="promo-arrow"><i class="bi bi-arrow-right"></i></span>
                </a>
            </section>
        </div>
    </main>

    <footer class="site-footer" id="lien-he">
        <div class="container page-container footer-content">
            <a class="brand-lockup footer-brand" href="index.php">
                <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true"><path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/><path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/><path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/></svg>
                <span class="brand-copy"><strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong><small>TRƯỜNG TRUNG HỌC PHỔ THÔNG</small></span>
            </a>
            <p>Nền tảng ôn tập và kiểm tra trực tuyến dành cho học sinh THPT.</p>
            <div class="footer-links"><a href="#gioi-thieu">Giới thiệu</a><a href="#khoi-lop">Kỳ thi</a><a href="#mon-hoc">Môn học</a><a href="dang_nhap.php">Đăng nhập</a></div>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>

    <div class="search-feedback" id="searchFeedback" role="status" aria-live="polite"></div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="tai_nguyen/js/xu_ly.js"></script>
</body>
</html>
