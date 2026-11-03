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
$mon_hoc_raw = $_GET["id"] ?? "";
$mon_hoc_id = $mon_hoc_raw === ""
    ? null
    : (is_string($mon_hoc_raw)
        ? filter_var($mon_hoc_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
        : false);
$loi_tham_so = $mon_hoc_id === false;
if ($loi_tham_so) {
    http_response_code(404);
    $mon_hoc_id = null;
}
$la_dang_nhap = isset($_SESSION["user_id"], $_SESSION["vai_tro"]);
$la_hoc_sinh = $la_dang_nhap && $_SESSION["vai_tro"] === "hocsinh";
$id_hoc_sinh_dang_nhap = $la_hoc_sinh
    ? filter_var($_SESSION["user_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
if ($id_hoc_sinh_dang_nhap === false) {
    $id_hoc_sinh_dang_nhap = 0;
}

$danh_sach_mon = [];
$mon_hoc_chi_tiet = null;
$danh_sach_ky_thi = [];
$loi_tai_du_lieu = false;

try {
    require_once __DIR__ . "/cau_hinh/ket_noi_csdl.php";

    if ($mon_hoc_id !== null) {
        $stmt = $conn->prepare(
            "SELECT id, ma_mon, ten_mon, mo_ta
             FROM mon_hoc
             WHERE id = :mon_hoc_id
             LIMIT 1"
        );
        $stmt->execute(["mon_hoc_id" => $mon_hoc_id]);
        $mon_hoc_chi_tiet = $stmt->fetch();

        if (!$mon_hoc_chi_tiet) {
            http_response_code(404);
        } else {
            $stmt = $conn->prepare(
                "SELECT k.id, k.ten_ky_thi, k.ngay_bat_dau, k.ngay_ket_thuc,
                        l.id AS lop_hoc_id, l.ten_lop, l.khoi_lop, l.nam_hoc,
                        m.ten_mon, d.thoi_gian,
                        UNIX_TIMESTAMP(NOW()) AS thoi_gian_hien_tai,
                        UNIX_TIMESTAMP(k.ngay_bat_dau) AS thoi_gian_bat_dau_unix,
                        UNIX_TIMESTAMP(k.ngay_ket_thuc) AS thoi_gian_ket_thuc_unix,
                        hs.id AS hoc_sinh_da_xac_thuc,
                        hs.lop_hoc_id AS lop_hoc_hoc_sinh
                 FROM ky_thi AS k
                 INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                 INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
                 INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
                 LEFT JOIN nguoi_dung AS hs
                    ON hs.id = :hoc_sinh_id
                   AND hs.vai_tro = 'hocsinh'
                 WHERE d.mon_hoc_id = :mon_hoc_id
                 ORDER BY k.ngay_bat_dau DESC, k.id DESC"
            );
            $stmt->execute([
                "hoc_sinh_id" => $id_hoc_sinh_dang_nhap,
                "mon_hoc_id" => $mon_hoc_id,
            ]);
            $danh_sach_ky_thi = $stmt->fetchAll();
            foreach ($danh_sach_ky_thi as &$ky_thi) {
                $thoi_gian_hien_tai = (int) $ky_thi["thoi_gian_hien_tai"];
                if ($thoi_gian_hien_tai >= (int) $ky_thi["thoi_gian_ket_thuc_unix"]) {
                    $ky_thi["trang_thai_thoi_gian"] = "da_ket_thuc";
                } elseif ($thoi_gian_hien_tai < (int) $ky_thi["thoi_gian_bat_dau_unix"]) {
                    $ky_thi["trang_thai_thoi_gian"] = "chua_bat_dau";
                } else {
                    $ky_thi["trang_thai_thoi_gian"] = "dang_dien_ra";
                }
                $ky_thi["hoc_sinh_du_dieu_kien"] = $ky_thi["hoc_sinh_da_xac_thuc"] !== null
                    && (int) $ky_thi["lop_hoc_hoc_sinh"] === (int) $ky_thi["lop_hoc_id"];
            }
            unset($ky_thi);
        }
    } elseif (!$loi_tham_so) {
        $stmt = $conn->query(
            "SELECT id, ma_mon, ten_mon, mo_ta
             FROM mon_hoc
             ORDER BY ten_mon, id"
        );
        $danh_sach_mon = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    error_log("Public subject page query error: " . $e->getMessage());
    http_response_code(500);
    $loi_tai_du_lieu = true;
    $danh_sach_mon = [];
    $mon_hoc_chi_tiet = null;
    $danh_sach_ky_thi = [];
}

$mach_noi_dung_theo_mon = [
    "toan" => [
        ["Đại số và một số yếu tố giải tích", "Khảo sát các biểu thức, hàm số và những ý tưởng giải tích cơ bản.", "bi bi-graph-up"],
        ["Hình học và đo lường", "Tìm hiểu hình học, quan hệ không gian và các phương pháp đo lường.", "bi bi-triangle"],
        ["Thống kê và xác suất", "Thu thập, phân tích dữ liệu và vận dụng các khái niệm xác suất.", "bi bi-bar-chart"],
    ],
    "vat_ly" => [
        ["Cơ học", "Tìm hiểu chuyển động, lực, năng lượng và các quy luật cơ học.", "bi bi-speedometer2"],
        ["Nhiệt học", "Khám phá nhiệt độ, nhiệt lượng và các quá trình nhiệt.", "bi bi-thermometer-half"],
        ["Điện, từ và vật lý hiện đại", "Khái quát điện, từ và một số nội dung vật lý hiện đại.", "bi bi-lightning-charge"],
    ],
    "hoa_hoc" => [
        ["Kiến thức cơ sở chung", "Làm quen với cấu tạo chất, phản ứng hóa học và các đại lượng cơ bản.", "bi bi-journal-text"],
        ["Hóa học vô cơ", "Tìm hiểu tính chất và ứng dụng của một số chất vô cơ.", "bi bi-gem"],
        ["Hóa học hữu cơ", "Khái quát hợp chất hữu cơ, cấu trúc và các chuyển hóa tiêu biểu.", "bi bi-diagram-3"],
    ],
    "sinh_hoc" => [
        ["Sinh học tế bào", "Khám phá cấu trúc, chức năng và hoạt động của tế bào.", "bi bi-circle-square"],
        ["Sinh học cơ thể", "Tìm hiểu các quá trình sống và sự phối hợp hoạt động trong cơ thể.", "bi bi-person"],
        ["Di truyền học và tiến hóa", "Khái quát quy luật di truyền, biến dị và quá trình tiến hóa.", "bi bi-diagram-2"],
        ["Sinh thái học", "Nghiên cứu mối quan hệ giữa sinh vật với môi trường sống.", "bi bi-tree"],
    ],
    "ngu_van" => [
        ["Đọc hiểu văn bản", "Rèn luyện khả năng đọc, cảm thụ và phân tích các loại văn bản.", "bi bi-book"],
        ["Viết", "Phát triển kỹ năng tạo lập văn bản phù hợp với mục đích và người đọc.", "bi bi-pencil-square"],
        ["Nói và nghe", "Thực hành trình bày ý kiến, trao đổi và lắng nghe hiệu quả.", "bi bi-chat-square-text"],
    ],
    "lich_su" => [
        ["Lịch sử Việt Nam", "Khái quát các giai đoạn và sự kiện tiêu biểu trong lịch sử Việt Nam.", "bi bi-flag"],
        ["Lịch sử thế giới", "Tìm hiểu những chuyển biến và sự kiện nổi bật của lịch sử thế giới.", "bi bi-globe"],
        ["Các chuyên đề lịch sử", "Tiếp cận một số chủ đề lịch sử theo nhiều góc nhìn.", "bi bi-journal-text"],
    ],
    "dia_ly" => [
        ["Địa lý tự nhiên", "Khám phá các thành phần tự nhiên và mối quan hệ giữa chúng.", "bi bi-globe-americas"],
        ["Địa lý kinh tế – xã hội", "Tìm hiểu dân cư, hoạt động kinh tế và sự phân bố không gian.", "bi bi-buildings"],
        ["Kỹ năng địa lý", "Rèn luyện kỹ năng đọc bản đồ, biểu đồ và xử lý thông tin địa lý.", "bi bi-map"],
    ],
    "tieng_anh" => [
        ["Ngữ âm và từ vựng", "Mở rộng vốn từ và luyện phát âm trong các ngữ cảnh giao tiếp.", "bi bi-soundwave"],
        ["Ngữ pháp", "Củng cố cấu trúc và cách sử dụng ngữ pháp tiếng Anh.", "bi bi-braces"],
        ["Đọc, viết, nghe và nói", "Phát triển các kỹ năng ngôn ngữ và giao tiếp toàn diện.", "bi bi-chat-dots"],
    ],
    "tin_hoc" => [
        ["Máy tính và xã hội số", "Tìm hiểu máy tính, dữ liệu và cách ứng xử có trách nhiệm trong môi trường số.", "bi bi-pc-display"],
        ["Mạng máy tính và Internet", "Khái quát kết nối mạng, Internet và một số nguyên tắc an toàn.", "bi bi-wifi"],
        ["Lập trình và giải quyết vấn đề", "Rèn tư duy thuật toán và xây dựng lời giải bằng lập trình.", "bi bi-code-slash"],
    ],
    "giao_duc_kinh_te_phap_luat" => [
        ["Kiến thức kinh tế", "Tìm hiểu một số khái niệm và hoạt động kinh tế trong đời sống.", "bi bi-graph-up-arrow"],
        ["Kiến thức pháp luật", "Khái quát vai trò của pháp luật và quyền, nghĩa vụ cơ bản.", "bi bi-bank"],
        ["Công dân và đời sống xã hội", "Vận dụng hiểu biết để tham gia có trách nhiệm vào đời sống xã hội.", "bi bi-people"],
    ],
];
$ma_mon_chuan_hoa = strtoupper((string) ($mon_hoc_chi_tiet["ma_mon"] ?? ""));
$ma_mon_chuan_hoa = preg_replace("/[^A-Z0-9]+/", "", $ma_mon_chuan_hoa) ?? "";
$ma_mon_anh_xa = [
    "TOAN" => "toan",
    "TOANHOC" => "toan",
    "MATHEMATICS" => "toan",
    "VATLY" => "vat_ly",
    "VLY" => "vat_ly",
    "PHYSICS" => "vat_ly",
    "HOAHOC" => "hoa_hoc",
    "HOA" => "hoa_hoc",
    "CHEMISTRY" => "hoa_hoc",
    "SINHHOC" => "sinh_hoc",
    "SINH" => "sinh_hoc",
    "BIOLOGY" => "sinh_hoc",
    "NGUVAN" => "ngu_van",
    "VAN" => "ngu_van",
    "LITERATURE" => "ngu_van",
    "LICHSU" => "lich_su",
    "SU" => "lich_su",
    "HISTORY" => "lich_su",
    "DIALY" => "dia_ly",
    "DIA" => "dia_ly",
    "GEOGRAPHY" => "dia_ly",
    "TIENGANH" => "tieng_anh",
    "ANH" => "tieng_anh",
    "ENGLISH" => "tieng_anh",
    "TINHOC" => "tin_hoc",
    "TIN" => "tin_hoc",
    "INFORMATICS" => "tin_hoc",
    "GDKTPL" => "giao_duc_kinh_te_phap_luat",
    "GIAODUCKINHTEVAPHAPLUAT" => "giao_duc_kinh_te_phap_luat",
    "KINHTEVAPHAPLUAT" => "giao_duc_kinh_te_phap_luat",
];
$khoa_mach_noi_dung = $ma_mon_anh_xa[$ma_mon_chuan_hoa] ?? null;
if ($khoa_mach_noi_dung === null && $mon_hoc_chi_tiet) {
    $ten_mon_chuan_hoa = mb_strtolower(trim((string) $mon_hoc_chi_tiet["ten_mon"]), "UTF-8");
    $ten_mon_anh_xa = [
        "toán" => "toan",
        "toán học" => "toan",
        "vật lý" => "vat_ly",
        "hóa học" => "hoa_hoc",
        "sinh học" => "sinh_hoc",
        "ngữ văn" => "ngu_van",
        "lịch sử" => "lich_su",
        "địa lý" => "dia_ly",
        "tiếng anh" => "tieng_anh",
        "tin học" => "tin_hoc",
        "giáo dục kinh tế và pháp luật" => "giao_duc_kinh_te_phap_luat",
    ];
    $khoa_mach_noi_dung = $ten_mon_anh_xa[$ten_mon_chuan_hoa] ?? null;
}
$cac_mach_noi_dung = $khoa_mach_noi_dung !== null
    ? ($mach_noi_dung_theo_mon[$khoa_mach_noi_dung] ?? [])
    : [];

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
    <meta name="description" content="Danh sách môn học của hệ thống thi trắc nghiệm trực tuyến THPT.">
    <title><?= $mon_hoc_chi_tiet ? $escape($mon_hoc_chi_tiet["ten_mon"]) . " | Môn học" : "Môn học" ?> | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/@fortawesome/fontawesome-free@6.7.2/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="tai_nguyen/css/giao_dien.css">
    <style>
        .subject-card-detail {
            height: 100%;
            padding: 17px;
            border: 1px solid #e7eef8;
            border-radius: 9px;
            background: #fff;
            box-shadow: 0 3px 11px rgba(31, 72, 131, .04);
        }
        .subject-description { color: #687b9d; white-space: pre-line; }
        .exam-time { min-width: 190px; }
        @media (max-width: 575.98px) {
            .page-container { width: calc(100% - 28px); }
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
                    <li class="nav-item"><a class="nav-link" href="index.php#khoi-lop">Kỳ thi</a></li>
                    <li class="nav-item"><a class="nav-link active" href="mon_hoc.php" aria-current="page">Môn học</a></li>
                    <li class="nav-item"><a class="nav-link" href="huong_dan.php">Hướng dẫn</a></li>
                    <li class="nav-item"><a class="nav-link" href="tin_tuc.php">Tin tức</a></li>
                    <li class="nav-item"><a class="nav-link" href="lien_he.php">Liên hệ</a></li>
                </ul>
                <form class="header-search" role="search" id="siteSearch">
                    <label class="visually-hidden" for="searchInput">Tìm kiếm môn học</label>
                    <input id="searchInput" type="search" placeholder="Tìm kiếm..." autocomplete="off">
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
                <li class="breadcrumb-item"><a href="mon_hoc.php">Môn học</a></li>
                <?php if ($mon_hoc_chi_tiet): ?>
                    <li class="breadcrumb-item active" aria-current="page"><?= $escape($mon_hoc_chi_tiet["ten_mon"]) ?></li>
                <?php else: ?>
                    <li class="breadcrumb-item active" aria-current="page">Danh sách môn học</li>
                <?php endif; ?>
            </ol>
        </nav>

        <?php if ($loi_tai_du_lieu): ?>
            <div class="alert alert-danger" role="alert">Không thể tải dữ liệu môn học lúc này. Vui lòng thử lại sau.</div>
        <?php elseif ($loi_tham_so || ($mon_hoc_id !== null && !$mon_hoc_chi_tiet)): ?>
            <section class="content-panel" role="alert">
                <h1 class="h5 fw-bold">Không tìm thấy môn học</h1>
                <p class="text-secondary">Môn học không tồn tại hoặc đường dẫn không hợp lệ.</p>
                <a class="btn btn-outline-primary btn-sm" href="mon_hoc.php"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Danh sách môn học</a>
            </section>
        <?php elseif ($mon_hoc_chi_tiet): ?>
            <section class="content-panel mb-3" aria-labelledby="subjectDetailTitle">
                <div class="panel-heading">
                    <h1 id="subjectDetailTitle" class="h5 mb-0"><i class="bi bi-book-half" aria-hidden="true"></i> <?= $escape($mon_hoc_chi_tiet["ten_mon"]) ?></h1>
                    <a href="mon_hoc.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Danh sách môn học</a>
                </div>
                <p class="small text-secondary mb-2">Mã môn: <strong><?= $escape($mon_hoc_chi_tiet["ma_mon"]) ?></strong></p>
                <p class="subject-description mb-0"><?= $mon_hoc_chi_tiet["mo_ta"] !== null && trim((string) $mon_hoc_chi_tiet["mo_ta"]) !== "" ? $escape($mon_hoc_chi_tiet["mo_ta"]) : "Chưa có mô tả cho môn học này." ?></p>
            </section>

            <section class="content-panel mb-3" aria-labelledby="subjectTopicsTitle">
                <div class="panel-heading">
                    <h2 id="subjectTopicsTitle" class="h5 mb-0"><i class="bi bi-journal-richtext" aria-hidden="true"></i> CÁC MẠCH NỘI DUNG CHÍNH</h2>
                </div>
                <?php if (!$cac_mach_noi_dung): ?>
                    <p class="small text-secondary mb-0" role="status">Chưa có nội dung giới thiệu các mạch nội dung cho môn học này.</p>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($cac_mach_noi_dung as [$tieu_de_mach, $mo_ta_mach, $bieu_tuong_mach]): ?>
                            <div class="col-12 col-sm-6 col-lg-4">
                                <article class="card h-100 border-0 shadow-sm">
                                    <div class="card-body">
                                        <div class="d-flex align-items-start gap-3">
                                            <span class="stat-icon blue flex-shrink-0" aria-hidden="true"><i class="<?= $escape($bieu_tuong_mach) ?>"></i></span>
                                            <div>
                                                <h3 class="h6 fw-bold mb-2"><?= $escape($tieu_de_mach) ?></h3>
                                                <p class="small text-secondary mb-0"><?= $escape($mo_ta_mach) ?></p>
                                            </div>
                                        </div>
                                    </div>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p class="small text-secondary mt-3 mb-0">Các nội dung trên mang tính giới thiệu khái quát, không khẳng định là cấu trúc chương trình chính thức của từng khối lớp.</p>
                <?php endif; ?>
            </section>

            <section class="content-panel" aria-labelledby="subjectExamsTitle">
                <div class="panel-heading">
                    <h2 id="subjectExamsTitle"><i class="bi bi-journal-text" aria-hidden="true"></i> KỲ THI CÔNG KHAI</h2>
                    <span class="small text-secondary"><?= number_format(count($danh_sach_ky_thi), 0, ",", ".") ?> kỳ thi</span>
                </div>
                <?php if (!$danh_sach_ky_thi): ?>
                    <div class="text-center py-3 text-secondary" role="status">
                        <i class="bi bi-inbox d-block fs-3 text-primary mb-2" aria-hidden="true"></i>
                        Môn học này hiện chưa có kỳ thi.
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
                                            <?php if ($trang_thai === "chua_bat_dau"): ?>
                                                <span class="btn btn-light border btn-sm text-secondary" aria-disabled="true">Chưa đến giờ thi</span>
                                            <?php elseif ($trang_thai === "da_ket_thuc"): ?>
                                                <span class="btn btn-light border btn-sm text-secondary" aria-disabled="true">Đã kết thúc</span>
                                            <?php elseif ($trang_thai === "dang_dien_ra" && !$la_dang_nhap): ?>
                                                <a class="btn btn-outline-primary btn-sm" href="dang_nhap.php">Đăng nhập để thi</a>
                                            <?php elseif ($trang_thai === "dang_dien_ra" && $la_hoc_sinh && (int) $ky_thi["hoc_sinh_du_dieu_kien"] === 1): ?>
                                                <a class="btn btn-primary btn-sm" href="hoc_sinh/ky_thi.php?vao_thi=<?= (int) $ky_thi["id"] ?>">Vào thi</a>
                                            <?php elseif ($trang_thai === "dang_dien_ra" && $la_hoc_sinh): ?>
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
                    <p class="small text-secondary mt-3 mb-0">Lịch thi là thông tin công khai. Chỉ học sinh đăng nhập thuộc lớp được phân công mới có thể tham gia; hệ thống xác minh quyền phía máy chủ.</p>
                <?php endif; ?>
            </section>
        <?php else: ?>
            <section class="content-panel" aria-labelledby="subjectPageTitle">
                <div class="panel-heading">
                    <h1 id="subjectPageTitle" class="h5 mb-0"><i class="bi bi-book-half" aria-hidden="true"></i> DANH SÁCH MÔN HỌC</h1>
                    <a href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Về trang chủ</a>
                </div>
                <?php if (!$danh_sach_mon): ?>
                    <div class="text-center py-5" role="status">
                        <i class="bi bi-inbox d-block fs-1 text-primary mb-3" aria-hidden="true"></i>
                        <p class="mb-0 text-secondary">Hiện chưa có môn học.</p>
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($danh_sach_mon as $mon): ?>
                            <div class="col-12 col-sm-6 col-lg-4 searchable-item">
                                <article class="subject-card-detail">
                                    <h2 class="h6 fw-bold mb-2"><i class="bi bi-journal-bookmark-fill text-primary me-2" aria-hidden="true"></i><?= $escape($mon["ten_mon"]) ?></h2>
                                    <p class="small text-secondary mb-2">Mã môn: <strong><?= $escape($mon["ma_mon"]) ?></strong></p>
                                    <p class="subject-description small mb-3"><?= $mon["mo_ta"] !== null && trim((string) $mon["mo_ta"]) !== "" ? $escape($mon["mo_ta"]) : "Chưa có mô tả cho môn học này." ?></p>
                                    <a class="btn btn-outline-primary btn-sm" href="mon_hoc.php?id=<?= (int) $mon["id"] ?>">Xem chi tiết <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i></a>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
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
            <div class="footer-links"><a href="index.php#gioi-thieu">Giới thiệu</a><a href="index.php#khoi-lop">Kỳ thi</a><a href="mon_hoc.php">Môn học</a><a href="dang_nhap.php">Đăng nhập</a></div>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>

    <div class="search-feedback" id="searchFeedback" role="status" aria-live="polite"></div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="tai_nguyen/js/xu_ly.js"></script>
</body>
</html>
