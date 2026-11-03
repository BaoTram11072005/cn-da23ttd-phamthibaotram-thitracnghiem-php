<?php
require_once __DIR__ . "/cau_hinh/ket_noi_csdl.php";

$danh_muc_tin = [
    "thong_bao_chung" => "Thông báo chung",
    "lich_thi" => "Lịch thi",
    "huong_dan_hoc_tap" => "Hướng dẫn học tập",
    "hoat_dong_nha_truong" => "Hoạt động của nhà trường",
];
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$read_string = static function (array $source, string $key): string {
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : "";
};
$format_datetime = static function ($value): string {
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};
$tu_khoa = $read_string($_GET, "tu_khoa");
$loc_danh_muc = $read_string($_GET, "danh_muc");
$url_tat_ca = "tin_tuc.php" . ($tu_khoa !== "" ? "?tu_khoa=" . rawurlencode($tu_khoa) : "");
$id_raw = $_GET["id"] ?? "";
$bai_chi_tiet = null;
$danh_sach_tin = [];
$loi_tai_du_lieu = false;
$khong_tim_thay = false;

try {
    if ($id_raw !== "") {
        $id = is_string($id_raw)
            ? filter_var($id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
            : false;
        if ($id === false) {
            http_response_code(404);
            $khong_tim_thay = true;
        } else {
            $stmt = $conn->prepare(
                "SELECT t.id, t.tieu_de, t.noi_dung, t.danh_muc, t.anh_dai_dien,
                        t.ngay_tao, t.ngay_cap_nhat
                 FROM tin_tuc t
                 WHERE t.id = :id AND t.trang_thai = 'da_xuat_ban'
                 LIMIT 1"
            );
            $stmt->execute(["id" => $id]);
            $bai_chi_tiet = $stmt->fetch();
            if (!$bai_chi_tiet) {
                http_response_code(404);
                $khong_tim_thay = true;
            }
        }
    } else {
        $conditions = ["t.trang_thai = :trang_thai"];
        $params = ["trang_thai" => "da_xuat_ban"];
        if ($tu_khoa !== "") {
            $conditions[] = "t.tieu_de LIKE :tu_khoa";
            $params["tu_khoa"] = "%" . $tu_khoa . "%";
        }
        if ($loc_danh_muc !== "" && array_key_exists($loc_danh_muc, $danh_muc_tin)) {
            $conditions[] = "t.danh_muc = :danh_muc";
            $params["danh_muc"] = $loc_danh_muc;
        }
        $stmt = $conn->prepare(
            "SELECT t.id, t.tieu_de, t.noi_dung, t.danh_muc, t.anh_dai_dien,
                    t.ngay_tao, t.ngay_cap_nhat
             FROM tin_tuc t
             WHERE " . implode(" AND ", $conditions) . "
             ORDER BY t.ngay_tao DESC, t.id DESC"
        );
        $stmt->execute($params);
        $danh_sach_tin = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    error_log("Public news query error: " . $e->getMessage());
    $loi_tai_du_lieu = true;
    $bai_chi_tiet = null;
    $danh_sach_tin = [];
}

$tieu_de_trang = $bai_chi_tiet
    ? (string) $bai_chi_tiet["tieu_de"]
    : "Tin tức & Thông báo";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Tin tức và thông báo của hệ thống thi trắc nghiệm trực tuyến THPT.">
    <title><?= $escape($tieu_de_trang) ?> | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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
                    <li class="nav-item"><a class="nav-link" href="ky_thi.php">Kỳ thi</a></li>
                    <li class="nav-item"><a class="nav-link" href="mon_hoc.php">Môn học</a></li>
                    <li class="nav-item"><a class="nav-link" href="huong_dan.php">Hướng dẫn</a></li>
                    <li class="nav-item"><a class="nav-link active" href="tin_tuc.php" aria-current="page">Tin tức</a></li>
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
                <?php if ($bai_chi_tiet): ?>
                    <li class="breadcrumb-item"><a href="tin_tuc.php">Tin tức</a></li>
                    <li class="breadcrumb-item active" aria-current="page"><?= $escape($bai_chi_tiet["tieu_de"]) ?></li>
                <?php else: ?>
                    <li class="breadcrumb-item active" aria-current="page">Tin tức</li>
                <?php endif; ?>
            </ol>
        </nav>

        <section class="content-panel mb-3" aria-labelledby="newsPageTitle">
            <div class="panel-heading">
                <h1 id="newsPageTitle" class="h5 mb-0"><i class="bi bi-megaphone-fill" aria-hidden="true"></i> <?= $bai_chi_tiet ? $escape($bai_chi_tiet["tieu_de"]) : "TIN TỨC &amp; THÔNG BÁO" ?></h1>
                <a href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Về trang chủ</a>
            </div>

            <?php if (!$bai_chi_tiet): ?>
                <form method="get" action="tin_tuc.php" aria-label="Tìm kiếm tin tức">
                    <label for="newsSearch" class="form-label small fw-semibold">Tìm kiếm theo tiêu đề</label>
                    <div class="input-group">
                        <input id="newsSearch" name="tu_khoa" class="form-control" type="search" value="<?= $escape($tu_khoa) ?>" placeholder="Nhập tiêu đề cần tìm...">
                        <?php if ($loc_danh_muc !== "" && array_key_exists($loc_danh_muc, $danh_muc_tin)): ?>
                            <input type="hidden" name="danh_muc" value="<?= $escape($loc_danh_muc) ?>">
                        <?php endif; ?>
                        <button class="btn btn-primary" type="submit" aria-label="Tìm kiếm"><i class="bi bi-search" aria-hidden="true"></i></button>
                    </div>
                </form>
            <?php endif; ?>
        </section>

        <?php if (!$bai_chi_tiet): ?>
            <section class="content-panel mb-3" aria-labelledby="newsCategoriesTitle">
                <h2 id="newsCategoriesTitle" class="visually-hidden">Danh mục tin tức</h2>
                <div class="d-flex flex-wrap gap-2" aria-label="Danh mục tin tức">
                    <a href="<?= $escape($url_tat_ca) ?>" class="btn btn-sm <?= $loc_danh_muc === "" ? "btn-primary" : "btn-outline-primary" ?>" <?= $loc_danh_muc === "" ? 'aria-current="true"' : "" ?>>Tất cả</a>
                    <?php foreach ($danh_muc_tin as $key => $label): ?>
                        <a href="tin_tuc.php?danh_muc=<?= rawurlencode($key) ?><?= $tu_khoa !== "" ? "&amp;tu_khoa=" . rawurlencode($tu_khoa) : "" ?>" class="btn btn-sm <?= $loc_danh_muc === $key ? "btn-primary" : "btn-outline-primary" ?>" <?= $loc_danh_muc === $key ? 'aria-current="true"' : "" ?>><?= $escape($label) ?></a>
                    <?php endforeach; ?>
                </div>
            </section>

            <section class="content-panel" aria-label="Danh sách tin tức">
                <?php if ($loi_tai_du_lieu): ?>
                    <div class="text-center py-5 px-3" role="alert">
                        <span class="stat-icon blue mx-auto mb-3" aria-hidden="true"><i class="bi bi-exclamation-circle"></i></span>
                        <h2 class="h6 fw-bold mb-2">Chưa thể tải tin tức lúc này.</h2>
                        <p class="text-secondary mb-0">Vui lòng thử lại sau.</p>
                    </div>
                <?php elseif (!$danh_sach_tin): ?>
                    <div class="text-center py-5 px-3" role="status">
                        <span class="stat-icon blue mx-auto mb-3" aria-hidden="true"><i class="bi bi-newspaper"></i></span>
                        <h2 class="h6 fw-bold mb-2"><?= $khong_tim_thay ? "Không tìm thấy bài viết này." : "Chưa có tin tức hoặc thông báo phù hợp." ?></h2>
                        <p class="text-secondary mb-0"><?= $khong_tim_thay ? "Bài viết có thể chưa được xuất bản hoặc không còn tồn tại." : "Bài viết đã xuất bản sẽ được hiển thị tại đây." ?></p>
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($danh_sach_tin as $bai): ?>
                            <?php
                            $excerpt = trim(preg_replace("/\\s+/u", " ", strip_tags((string) $bai["noi_dung"])) ?? "");
                            if (mb_strlen($excerpt, "UTF-8") > 220) {
                                $excerpt = mb_substr($excerpt, 0, 220, "UTF-8") . "…";
                            }
                            $image = $bai["anh_dai_dien"];
                            $image_is_managed = is_string($image)
                                && preg_match("~\\Atai_nguyen/hinh_anh/tin_tuc/[a-f0-9]{32}\\.(?:jpg|png|webp)\\z~", $image) === 1;
                            ?>
                            <div class="col-12 col-md-6">
                                <article class="card h-100 border-0 shadow-sm">
                                    <?php if ($image_is_managed): ?>
                                        <a href="tin_tuc.php?id=<?= (int) $bai["id"] ?>" class="d-block">
                                            <img src="<?= $escape($image) ?>" class="card-img-top" alt="" style="height:220px;object-fit:cover">
                                        </a>
                                    <?php endif; ?>
                                    <div class="card-body">
                                        <div class="small text-primary fw-semibold mb-2"><?= $escape($danh_muc_tin[$bai["danh_muc"]] ?? "Tin tức") ?></div>
                                        <h2 class="h5 fw-bold"><a class="text-decoration-none text-dark" href="tin_tuc.php?id=<?= (int) $bai["id"] ?>"><?= $escape($bai["tieu_de"]) ?></a></h2>
                                        <p class="text-secondary small mb-3"><?= $escape($excerpt) ?></p>
                                        <div class="d-flex justify-content-between align-items-center small text-secondary">
                                            <time datetime="<?= $escape(date("c", strtotime((string) $bai["ngay_tao"]) ?: time())) ?>"><?= $escape($format_datetime($bai["ngay_tao"])) ?></time>
                                            <a href="tin_tuc.php?id=<?= (int) $bai["id"] ?>" class="fw-semibold text-decoration-none">Đọc tiếp <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                                        </div>
                                    </div>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <?php
            $image = $bai_chi_tiet["anh_dai_dien"];
            $image_is_managed = is_string($image)
                && preg_match("~\\Atai_nguyen/hinh_anh/tin_tuc/[a-f0-9]{32}\\.(?:jpg|png|webp)\\z~", $image) === 1;
            ?>
            <article class="content-panel">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <span class="badge text-bg-primary"><?= $escape($danh_muc_tin[$bai_chi_tiet["danh_muc"]] ?? "Tin tức") ?></span>
                    <time class="small text-secondary" datetime="<?= $escape(date("c", strtotime((string) $bai_chi_tiet["ngay_tao"]) ?: time())) ?>"><?= $escape($format_datetime($bai_chi_tiet["ngay_tao"])) ?></time>
                </div>
                <?php if ($image_is_managed): ?><img src="<?= $escape($image) ?>" class="img-fluid rounded-3 mb-4 w-100" alt="" style="max-height:520px;object-fit:cover"><?php endif; ?>
                <div class="news-body"><?= nl2br($escape($bai_chi_tiet["noi_dung"])) ?></div>
                <hr class="my-4">
                <a href="tin_tuc.php" class="btn btn-outline-primary btn-sm"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Quay lại Tin tức</a>
            </article>
        <?php endif; ?>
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
            <div class="footer-links"><a href="gioi_thieu.php">Giới thiệu</a><a href="ky_thi.php">Kỳ thi</a><a href="mon_hoc.php">Môn học</a><a href="dang_nhap.php">Đăng nhập</a></div>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
