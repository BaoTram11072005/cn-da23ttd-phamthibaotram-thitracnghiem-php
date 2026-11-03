<?php
require_once __DIR__ . "/cau_hinh/ket_noi_csdl.php";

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
$excerpt = static function ($content, int $limit = 200): string {
    $text = html_entity_decode(
        strip_tags((string) $content),
        ENT_QUOTES | ENT_HTML5,
        "UTF-8"
    );
    $text = preg_replace("/\\s+/u", " ", $text);
    if ($text === null) {
        $text = preg_replace("/\\s+/", " ", strip_tags((string) $content)) ?? "";
    }
    $text = trim($text);
    if (mb_strlen($text, "UTF-8") > $limit) {
        $text = mb_substr($text, 0, $limit, "UTF-8") . "…";
    }
    return $text;
};

$nhom_hop_le = ["tat_ca", "mon_hoc", "ky_thi", "tin_tuc"];
$tu_khoa_raw = array_key_exists("q", $_GET) ? $_GET["q"] : ($_GET["tu_khoa"] ?? "");
$nhom_raw = $_GET["nhom"] ?? "tat_ca";
$tu_khoa_khong_hop_le = !is_string($tu_khoa_raw);
$nhom_khong_hop_le = !is_string($nhom_raw) || !in_array($nhom_raw, $nhom_hop_le, true);
$tu_khoa = $tu_khoa_khong_hop_le ? "" : trim($tu_khoa_raw);
$nhom = $nhom_khong_hop_le ? "tat_ca" : $nhom_raw;
$tu_khoa_qua_dai = mb_strlen($tu_khoa, "UTF-8") > 100;
$loi_dau_vao = $tu_khoa_khong_hop_le || $nhom_khong_hop_le || $tu_khoa_qua_dai;
$da_tim_kiem = $tu_khoa !== "" && !$loi_dau_vao;
$loi_tai_du_lieu = false;
$ket_qua = [
    "mon_hoc" => [],
    "ky_thi" => [],
    "tin_tuc" => [],
];

if ($da_tim_kiem) {
    $tu_khoa_like = "%" . $tu_khoa . "%";
    try {
        if ($nhom === "tat_ca" || $nhom === "mon_hoc") {
            $stmt = $conn->prepare(
                "SELECT id, ma_mon, ten_mon, mo_ta
                 FROM mon_hoc
                 WHERE ten_mon LIKE :ten_mon
                    OR ma_mon LIKE :ma_mon
                    OR mo_ta LIKE :mo_ta
                 ORDER BY ten_mon, id
                 LIMIT 10"
            );
            $stmt->execute([
                "ten_mon" => $tu_khoa_like,
                "ma_mon" => $tu_khoa_like,
                "mo_ta" => $tu_khoa_like,
            ]);
            $ket_qua["mon_hoc"] = $stmt->fetchAll();
        }

        if ($nhom === "tat_ca" || $nhom === "ky_thi") {
            $stmt = $conn->prepare(
                "SELECT k.id, k.ten_ky_thi, k.ngay_bat_dau, k.ngay_ket_thuc,
                        d.thoi_gian, m.ten_mon, l.ten_lop, l.khoi_lop, l.nam_hoc,
                        CASE
                            WHEN NOW() >= k.ngay_ket_thuc THEN 'da_ket_thuc'
                            WHEN NOW() < k.ngay_bat_dau THEN 'chua_bat_dau'
                            ELSE 'dang_dien_ra'
                        END AS trang_thai_thoi_gian
                 FROM ky_thi AS k
                 INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                 INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
                 INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
                 WHERE k.ten_ky_thi LIKE :ten_ky_thi
                    OR m.ten_mon LIKE :ten_mon
                 ORDER BY k.ngay_bat_dau DESC, k.id DESC
                 LIMIT 10"
            );
            $stmt->execute([
                "ten_ky_thi" => $tu_khoa_like,
                "ten_mon" => $tu_khoa_like,
            ]);
            $ket_qua["ky_thi"] = $stmt->fetchAll();
        }

        if ($nhom === "tat_ca" || $nhom === "tin_tuc") {
            $stmt = $conn->prepare(
                "SELECT id, tieu_de, noi_dung, danh_muc, ngay_tao
                 FROM tin_tuc
                 WHERE trang_thai = :trang_thai
                   AND (tieu_de LIKE :tieu_de OR noi_dung LIKE :noi_dung)
                 ORDER BY ngay_tao DESC, id DESC
                 LIMIT 10"
            );
            $stmt->execute([
                "trang_thai" => "da_xuat_ban",
                "tieu_de" => $tu_khoa_like,
                "noi_dung" => $tu_khoa_like,
            ]);
            $ket_qua["tin_tuc"] = $stmt->fetchAll();
        }
    } catch (PDOException $e) {
        error_log("Public search query error: " . $e->getMessage());
        http_response_code(500);
        $loi_tai_du_lieu = true;
        $ket_qua = [
            "mon_hoc" => [],
            "ky_thi" => [],
            "tin_tuc" => [],
        ];
    }
}

$tong_ket_qua = count($ket_qua["mon_hoc"])
    + count($ket_qua["ky_thi"])
    + count($ket_qua["tin_tuc"]);
$ten_nhom = [
    "tat_ca" => "Tất cả",
    "mon_hoc" => "Môn học",
    "ky_thi" => "Kỳ thi",
    "tin_tuc" => "Tin tức &amp; Thông báo",
];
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
    <meta name="description" content="Tìm kiếm môn học, kỳ thi, tin tức và thông báo công khai.">
    <title>Tìm kiếm | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="tai_nguyen/css/giao_dien.css">
    <style>
        .search-page-title { color: #16345f; }
        .search-hero {
            padding: 22px;
            border: 1px solid #e5edf8;
            border-radius: 12px;
            background: linear-gradient(135deg, #f5f9ff, #fff 72%);
            box-shadow: 0 3px 12px rgba(22, 53, 98, .04);
        }
        .search-hero .form-control,
        .search-hero .btn { min-height: 48px; }
        .search-layout { align-items: flex-start; }
        .search-filter-panel {
            position: sticky;
            top: 16px;
            padding: 18px;
            border: 1px solid #e5edf8;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 3px 12px rgba(22, 53, 98, .04);
        }
        .search-filter-option {
            display: block;
            padding: 9px 10px;
            border-radius: 8px;
            transition: background-color .16s ease, color .16s ease;
        }
        .search-filter-option:hover { background: #f3f7fd; }
        .search-filter-option:has(input:checked) {
            background: #eaf3ff;
            color: #0878f9;
            font-weight: 600;
        }
        .search-result-card {
            height: 100%;
            border: 1px solid #e5edf8;
            border-radius: 10px;
            box-shadow: 0 3px 11px rgba(31, 72, 131, .04);
            transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
        }
        .search-result-card:hover {
            transform: translateY(-2px);
            border-color: #c8ddfb;
            box-shadow: 0 7px 18px rgba(18, 74, 145, .1);
        }
        .search-result-icon {
            display: inline-flex;
            width: 42px;
            height: 42px;
            align-items: center;
            justify-content: center;
            flex: 0 0 42px;
            border-radius: 10px;
            background: #eaf3ff;
            color: #0878f9;
            font-size: 19px;
        }
        .search-result-card .card-body { padding: 18px; }
        .search-result-card h3 { color: #17365f; overflow-wrap: anywhere; }
        @media (max-width: 991.98px) {
            .search-filter-panel { position: static; }
        }
        @media (max-width: 575.98px) {
            .search-hero { padding: 16px; }
            .search-result-card .card-body { padding: 15px; }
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
                    <li class="nav-item"><a class="nav-link" href="tin_tuc.php">Tin tức</a></li>
                    <li class="nav-item"><a class="nav-link" href="lien_he.php">Liên hệ</a></li>
                </ul>
                <form class="header-search" role="search" method="get" action="tim_kiem.php">
                    <label class="visually-hidden" for="headerSearchInput">Tìm kiếm môn học, kỳ thi hoặc tin tức</label>
                    <input id="headerSearchInput" name="tu_khoa" type="search" placeholder="Tìm kiếm..." autocomplete="off" value="<?= $escape($tu_khoa) ?>">
                    <button type="submit" aria-label="Tìm kiếm"><i class="bi bi-search"></i></button>
                </form>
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
                <li class="breadcrumb-item active" aria-current="page">Tìm kiếm</li>
            </ol>
        </nav>

        <section class="search-hero mb-4" aria-labelledby="searchPageTitle">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <div>
                    <span class="small fw-semibold text-primary text-uppercase">Tra cứu nội dung công khai</span>
                    <h1 id="searchPageTitle" class="search-page-title h4 fw-bold mt-1 mb-0">TÌM KIẾM NỘI DUNG</h1>
                </div>
                <a class="small text-decoration-none" href="index.php"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Về trang chủ</a>
            </div>
            <form method="get" action="tim_kiem.php" role="search">
                <input type="hidden" name="nhom" value="<?= $escape($nhom) ?>">
                <label class="visually-hidden" for="searchKeyword">Từ khóa tìm kiếm</label>
                <div class="input-group input-group-lg">
                    <input id="searchKeyword" class="form-control" name="tu_khoa" type="search" maxlength="100" value="<?= $escape($tu_khoa) ?>" placeholder="Nhập tên môn học, kỳ thi hoặc tin tức..." required>
                    <button class="btn btn-primary px-4" type="submit" aria-label="Tìm kiếm"><i class="bi bi-search me-sm-2" aria-hidden="true"></i><span class="d-none d-sm-inline">Tìm kiếm</span></button>
                </div>
            </form>
        </section>

        <div class="row g-3 g-lg-4 search-layout">
            <aside class="col-12 col-lg-3" aria-label="Bộ lọc tìm kiếm">
                <section class="search-filter-panel">
                    <h2 class="h6 fw-bold text-navy mb-3"><i class="bi bi-sliders me-2 text-primary" aria-hidden="true"></i>BỘ LỌC TÌM KIẾM</h2>
                    <form method="get" action="tim_kiem.php">
                        <input type="hidden" name="tu_khoa" value="<?= $escape($tu_khoa) ?>">
                        <fieldset>
                            <legend class="visually-hidden">Loại nội dung</legend>
                            <div class="d-grid gap-1">
                                <?php foreach ($ten_nhom as $ma_nhom => $nhan_nhom): ?>
                                    <label class="search-filter-option">
                                        <input class="form-check-input me-2" type="radio" name="nhom" value="<?= $escape($ma_nhom) ?>" <?= $nhom === $ma_nhom ? "checked" : "" ?>>
                                        <span><?= $nhan_nhom ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </fieldset>
                        <button class="btn btn-outline-primary btn-sm w-100 mt-3" type="submit"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Áp dụng bộ lọc</button>
                    </form>
                </section>
            </aside>

            <div class="col-12 col-lg-9">
                <?php if ($loi_dau_vao): ?>
                    <div class="alert alert-warning small mb-0" role="alert">
                        <?php if ($tu_khoa_khong_hop_le): ?>
                            Từ khóa không hợp lệ. Vui lòng nhập lại.
                        <?php elseif ($nhom_khong_hop_le): ?>
                            Bộ lọc tìm kiếm không hợp lệ. Vui lòng chọn lại.
                        <?php else: ?>
                            Từ khóa không được vượt quá 100 ký tự.
                        <?php endif; ?>
                    </div>
                <?php elseif ($loi_tai_du_lieu): ?>
                    <div class="alert alert-danger small mb-0" role="alert">Không thể tải kết quả tìm kiếm lúc này. Vui lòng thử lại sau.</div>
                <?php elseif ($da_tim_kiem && $tong_ket_qua === 0): ?>
                    <section class="content-panel text-center py-4" role="status">
                        <i class="bi bi-inbox d-block fs-1 text-primary mb-3" aria-hidden="true"></i>
                        <h2 class="h6 fw-bold mb-2">Không tìm thấy kết quả phù hợp.</h2>
                        <p class="text-secondary mb-0">Thử từ khóa khác hoặc chọn một nhóm nội dung khác.</p>
                    </section>
                <?php elseif ($da_tim_kiem): ?>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                        <h2 class="h6 fw-bold text-navy mb-0">KẾT QUẢ TÌM KIẾM</h2>
                        <p class="small text-secondary mb-0"><?= number_format($tong_ket_qua, 0, ",", ".") ?> kết quả cho “<?= $escape($tu_khoa) ?>” <span class="d-block d-sm-inline">· Tối đa 10 kết quả mỗi nhóm</span></p>
                    </div>

                    <?php if ($ket_qua["mon_hoc"]): ?>
                        <section class="content-panel mb-3" aria-labelledby="subjectResultsTitle">
                            <div class="panel-heading">
                                <h2 id="subjectResultsTitle" class="h6 mb-0"><i class="bi bi-book-half" aria-hidden="true"></i> MÔN HỌC</h2>
                                <span class="small text-secondary"><?= count($ket_qua["mon_hoc"]) ?> kết quả</span>
                            </div>
                            <div class="row g-3">
                                <?php foreach ($ket_qua["mon_hoc"] as $mon): ?>
                                    <?php
                                    $ten_mon_chuan_hoa = mb_strtolower(trim((string) $mon["ten_mon"]), "UTF-8");
                                    $bieu_tuong_mon = [
                                        "toán" => "bi-calculator-fill",
                                        "toán học" => "bi-calculator-fill",
                                        "vật lý" => "bi-atom",
                                        "hóa học" => "bi-droplet-half",
                                        "sinh học" => "bi-activity",
                                        "ngữ văn" => "bi-journal-text",
                                        "lịch sử" => "bi-flag",
                                        "địa lý" => "bi-globe",
                                        "tiếng anh" => "bi-translate",
                                        "tin học" => "bi-pc-display",
                                    ][$ten_mon_chuan_hoa] ?? "bi-book-half";
                                    ?>
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <article class="card search-result-card">
                                            <div class="card-body d-flex flex-column">
                                                <div class="d-flex align-items-start gap-3 mb-3">
                                                    <span class="search-result-icon" aria-hidden="true"><i class="bi <?= $escape($bieu_tuong_mon) ?>"></i></span>
                                                    <div class="min-w-0">
                                                        <h3 class="h6 fw-bold mb-1"><?= $escape($mon["ten_mon"]) ?></h3>
                                                        <span class="badge text-bg-light border text-secondary"><?= $escape($mon["ma_mon"]) ?></span>
                                                    </div>
                                                </div>
                                                <p class="small text-secondary flex-grow-1 mb-3"><?= $escape($excerpt($mon["mo_ta"] ?? "")) ?: "Chưa có mô tả cho môn học này." ?></p>
                                                <a class="btn btn-outline-primary btn-sm align-self-start" href="mon_hoc.php?id=<?= (int) $mon["id"] ?>">Xem chi tiết <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a>
                                            </div>
                                        </article>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>

                    <?php if ($ket_qua["ky_thi"]): ?>
                        <section class="content-panel mb-3" aria-labelledby="examResultsTitle">
                            <div class="panel-heading">
                                <h2 id="examResultsTitle" class="h6 mb-0"><i class="bi bi-journal-text" aria-hidden="true"></i> KỲ THI</h2>
                                <span class="small text-secondary"><?= count($ket_qua["ky_thi"]) ?> kết quả</span>
                            </div>
                            <div class="row g-3">
                                <?php foreach ($ket_qua["ky_thi"] as $ky_thi): ?>
                                    <?php
                                    $trang_thai = (string) $ky_thi["trang_thai_thoi_gian"];
                                    $url_ky_thi = "ky_thi.php?tu_khoa=" . rawurlencode((string) $ky_thi["ten_ky_thi"]);
                                    ?>
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <article class="card search-result-card">
                                            <div class="card-body d-flex flex-column">
                                                <div class="d-flex align-items-start gap-3 mb-3">
                                                    <span class="search-result-icon" aria-hidden="true"><i class="bi bi-journal-check"></i></span>
                                                    <h3 class="h6 fw-bold mb-0 pt-1"><?= $escape($ky_thi["ten_ky_thi"]) ?></h3>
                                                </div>
                                                <p class="small text-secondary mb-2">
                                                    <i class="bi bi-book me-1 text-primary" aria-hidden="true"></i><?= $escape($ky_thi["ten_mon"]) ?>
                                                    <span class="d-block mt-1"><i class="bi bi-people me-1 text-primary" aria-hidden="true"></i><?= $escape($ky_thi["ten_lop"]) ?> · Khối <?= $escape($ky_thi["khoi_lop"]) ?> · <?= $escape($ky_thi["nam_hoc"]) ?></span>
                                                </p>
                                                <p class="small text-secondary mb-2"><i class="bi bi-calendar3 me-1 text-primary" aria-hidden="true"></i><?= $escape($format_datetime($ky_thi["ngay_bat_dau"])) ?> – <?= $escape($format_datetime($ky_thi["ngay_ket_thuc"])) ?></p>
                                                <p class="small text-secondary flex-grow-1 mb-3"><i class="bi bi-clock me-1 text-primary" aria-hidden="true"></i><?= number_format((int) $ky_thi["thoi_gian"], 0, ",", ".") ?> phút</p>
                                                <div class="d-flex align-items-center justify-content-between gap-2">
                                                    <span class="badge <?= $class_trang_thai[$trang_thai] ?? "text-bg-secondary" ?>"><?= $escape($ten_trang_thai[$trang_thai] ?? "Chưa xác định") ?></span>
                                                    <a class="btn btn-outline-primary btn-sm" href="<?= $escape($url_ky_thi) ?>">Xem chi tiết <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a>
                                                </div>
                                            </div>
                                        </article>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>

                    <?php if ($ket_qua["tin_tuc"]): ?>
                        <section class="content-panel mb-3" aria-labelledby="newsResultsTitle">
                            <div class="panel-heading">
                                <h2 id="newsResultsTitle" class="h6 mb-0"><i class="bi bi-megaphone-fill" aria-hidden="true"></i> TIN TỨC &amp; THÔNG BÁO</h2>
                                <span class="small text-secondary"><?= count($ket_qua["tin_tuc"]) ?> kết quả</span>
                            </div>
                            <div class="row g-3">
                                <?php foreach ($ket_qua["tin_tuc"] as $bai): ?>
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <article class="card search-result-card">
                                            <div class="card-body d-flex flex-column">
                                                <div class="d-flex align-items-start gap-3 mb-3">
                                                    <span class="search-result-icon" aria-hidden="true"><i class="bi bi-megaphone"></i></span>
                                                    <h3 class="h6 fw-bold mb-0 pt-1"><?= $escape($bai["tieu_de"]) ?></h3>
                                                </div>
                                                <p class="small text-secondary mb-2"><i class="bi bi-calendar3 me-1 text-primary" aria-hidden="true"></i><?= $escape($format_datetime($bai["ngay_tao"])) ?></p>
                                                <p class="small text-secondary flex-grow-1 mb-3"><?= $escape($excerpt($bai["noi_dung"])) ?></p>
                                                <a class="btn btn-outline-primary btn-sm align-self-start" href="tin_tuc.php?id=<?= (int) $bai["id"] ?>">Xem thông báo <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a>
                                            </div>
                                        </article>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </section>
                    <?php endif; ?>
                <?php else: ?>
                    <section class="content-panel text-center py-4" role="status">
                        <i class="bi bi-search d-block fs-1 text-primary mb-3" aria-hidden="true"></i>
                        <h2 class="h6 fw-bold mb-2">Tìm kiếm nội dung công khai</h2>
                        <p class="text-secondary mb-0">Nhập từ khóa để tìm môn học, kỳ thi, tin tức và thông báo.</p>
                    </section>
                <?php endif; ?>
            </div>
        </div>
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
