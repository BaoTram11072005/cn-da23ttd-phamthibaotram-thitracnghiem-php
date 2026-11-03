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
require_once __DIR__ . "/../giao_vien/_ho_tro_avatar.php";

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
    error_log("Admin contact verification error: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể xác minh quyền quản trị lúc này.");
}

if (
    !isset($_SESSION["csrf_quan_ly_lien_he"])
    || !is_string($_SESSION["csrf_quan_ly_lien_he"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_quan_ly_lien_he"]) !== 1
) {
    $_SESSION["csrf_quan_ly_lien_he"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_quan_ly_lien_he"];

$trang_thai = [
    "moi" => "Mới",
    "dang_xu_ly" => "Đang xử lý",
    "da_phan_hoi" => "Đã phản hồi",
    "da_dong" => "Đã đóng",
];
$vai_tro = [
    "student" => "Học sinh",
    "teacher" => "Giáo viên",
    "other" => "Khác",
];
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$read_string = static function (array $source, string $key): string {
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : "";
};
$set_flash = static function (string $message, string $type = "danger"): void {
    $_SESSION["thong_bao_lien_he"] = $message;
    $_SESSION["loai_thong_bao_lien_he"] = $type;
};
$redirect = static function (?int $detail_id = null): void {
    $url = "quan_ly_lien_he.php";
    if ($detail_id !== null) {
        $url .= "?id=" . $detail_id;
    }
    header("Location: " . $url);
    exit;
};
$format_datetime = static function ($value): string {
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};

$thong_bao = $_SESSION["thong_bao_lien_he"] ?? "";
$loai_thong_bao = $_SESSION["loai_thong_bao_lien_he"] ?? "info";
unset($_SESSION["thong_bao_lien_he"], $_SESSION["loai_thong_bao_lien_he"]);
if (!in_array($loai_thong_bao, ["success", "danger", "warning", "info"], true)) {
    $loai_thong_bao = "info";
}

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = $read_string($_POST, "hanh_dong");
    $id_raw = $_POST["lien_he_id"] ?? "";
    $lien_he_id = is_string($id_raw)
        ? filter_var($id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
        : false;

    if (!is_string($token_gui_len) || !hash_equals($csrf_token, $token_gui_len)) {
        $set_flash("Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.");
        $redirect($lien_he_id === false ? null : (int) $lien_he_id);
    }
    if (!in_array($hanh_dong, ["cap_nhat_trang_thai", "luu_phan_hoi"], true) || $lien_he_id === false) {
        $set_flash("Yêu cầu cập nhật không hợp lệ.");
        $redirect();
    }

    if ($hanh_dong === "luu_phan_hoi") {
        $noi_dung_phan_hoi = $read_string($_POST, "noi_dung_phan_hoi");
        if ($noi_dung_phan_hoi === "") {
            $set_flash("Vui lòng nhập nội dung phản hồi trước khi lưu.");
            $redirect((int) $lien_he_id);
        }
        if (mb_strlen($noi_dung_phan_hoi, "UTF-8") > 10000) {
            $set_flash("Nội dung phản hồi không được vượt quá 10.000 ký tự.");
            $redirect((int) $lien_he_id);
        }

        try {
            $stmt = $conn->prepare(
                "UPDATE lien_he
                 SET noi_dung_phan_hoi = :noi_dung_phan_hoi,
                     ngay_phan_hoi = CURRENT_TIMESTAMP,
                     trang_thai = 'da_phan_hoi',
                     ngay_cap_nhat = CURRENT_TIMESTAMP
                 WHERE id = :id"
            );
            $stmt->execute([
                "noi_dung_phan_hoi" => $noi_dung_phan_hoi,
                "id" => $lien_he_id,
            ]);
            if ($stmt->rowCount() === 0) {
                $exists = $conn->prepare("SELECT id FROM lien_he WHERE id = :id LIMIT 1");
                $exists->execute(["id" => $lien_he_id]);
                if (!$exists->fetchColumn()) {
                    $set_flash("Yêu cầu liên hệ không tồn tại hoặc đã bị xóa.");
                    $redirect();
                }
            }
            $set_flash("Đã lưu phản hồi. Người gửi có thể xem phản hồi này khi tra cứu yêu cầu.", "success");
        } catch (PDOException $e) {
            error_log("Admin contact reply save error: " . $e->getMessage());
            $set_flash("Không thể lưu phản hồi lúc này. Vui lòng thử lại sau.");
        }
    } else {
        $trang_thai_moi = $read_string($_POST, "trang_thai");
        if (!array_key_exists($trang_thai_moi, $trang_thai)) {
            $set_flash("Vui lòng chọn trạng thái hợp lệ.");
            $redirect((int) $lien_he_id);
        }

        try {
            $stmt = $conn->prepare(
                "SELECT id, noi_dung_phan_hoi
                 FROM lien_he
                 WHERE id = :id
                 LIMIT 1"
            );
            $stmt->execute(["id" => $lien_he_id]);
            $yeu_cau_hien_tai = $stmt->fetch();
            if (!$yeu_cau_hien_tai) {
                $set_flash("Yêu cầu liên hệ không tồn tại hoặc đã bị xóa.");
                $redirect();
            }
            if (
                $trang_thai_moi === "da_phan_hoi"
                && (!is_string($yeu_cau_hien_tai["noi_dung_phan_hoi"]) || trim($yeu_cau_hien_tai["noi_dung_phan_hoi"]) === "")
            ) {
                $set_flash("Hãy nhập và lưu nội dung phản hồi thực tế trước khi chọn trạng thái “Đã phản hồi”.");
                $redirect((int) $lien_he_id);
            }

            $stmt = $conn->prepare(
                "UPDATE lien_he
                 SET trang_thai = :trang_thai, ngay_cap_nhat = CURRENT_TIMESTAMP
                 WHERE id = :id"
            );
            $stmt->execute([
                "trang_thai" => $trang_thai_moi,
                "id" => $lien_he_id,
            ]);
            $set_flash("Đã cập nhật trạng thái yêu cầu.", "success");
        } catch (PDOException $e) {
            error_log("Admin contact status update error: " . $e->getMessage());
            $set_flash("Không thể cập nhật trạng thái lúc này. Vui lòng thử lại sau.");
        }
    }
    $redirect((int) $lien_he_id);
}

$tu_khoa = $read_string($_GET, "tu_khoa");
$loc_trang_thai = $read_string($_GET, "trang_thai");
if (!array_key_exists($loc_trang_thai, $trang_thai)) {
    $loc_trang_thai = "";
}
$id_raw = $_GET["id"] ?? "";
$chi_tiet_id = $id_raw === ""
    ? null
    : (is_string($id_raw)
        ? filter_var($id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
        : false);

$so_luong = [
    "moi" => 0,
    "dang_xu_ly" => 0,
    "da_phan_hoi" => 0,
    "da_dong" => 0,
];
$chi_tiet = null;
$danh_sach = [];
$loi_tai_du_lieu = false;
$loi_chi_tiet = false;

try {
    $stmt = $conn->prepare(
        "SELECT
            COALESCE(SUM(trang_thai = 'moi'), 0) AS moi,
            COALESCE(SUM(trang_thai = 'dang_xu_ly'), 0) AS dang_xu_ly,
            COALESCE(SUM(trang_thai = 'da_phan_hoi'), 0) AS da_phan_hoi,
            COALESCE(SUM(trang_thai = 'da_dong'), 0) AS da_dong
         FROM lien_he"
    );
    $stmt->execute();
    $counts = $stmt->fetch();
    if (is_array($counts)) {
        foreach ($so_luong as $key => $_) {
            $so_luong[$key] = (int) ($counts[$key] ?? 0);
        }
    }

    if ($chi_tiet_id !== null) {
        if ($chi_tiet_id === false) {
            $loi_chi_tiet = true;
        } else {
            $stmt = $conn->prepare(
                "SELECT id, ho_ten, email, vai_tro, tieu_de, noi_dung,
                        trang_thai, ngay_gui, ngay_cap_nhat,
                        noi_dung_phan_hoi, ngay_phan_hoi
                 FROM lien_he
                 WHERE id = :id
                 LIMIT 1"
            );
            $stmt->execute(["id" => $chi_tiet_id]);
            $chi_tiet = $stmt->fetch();
            $loi_chi_tiet = !$chi_tiet;
        }
    }

    $where = [];
    $params = [];
    if ($tu_khoa !== "") {
        $where[] = "(ho_ten LIKE :ho_ten OR email LIKE :email OR tieu_de LIKE :tieu_de)";
        $like = "%" . $tu_khoa . "%";
        $params["ho_ten"] = $like;
        $params["email"] = $like;
        $params["tieu_de"] = $like;
    }
    if ($loc_trang_thai !== "") {
        $where[] = "trang_thai = :trang_thai";
        $params["trang_thai"] = $loc_trang_thai;
    }
    $where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";
    $stmt = $conn->prepare(
        "SELECT id, ho_ten, email, vai_tro, tieu_de, trang_thai, ngay_gui
         FROM lien_he
         " . $where_sql . "
         ORDER BY ngay_gui DESC, id DESC"
    );
    $stmt->execute($params);
    $danh_sach = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Admin contact query error: " . $e->getMessage());
    $loi_tai_du_lieu = true;
    $chi_tiet = null;
    $danh_sach = [];
    $so_luong = array_fill_keys(array_keys($so_luong), 0);
}

$trang_hien_tai = "quan_ly_lien_he.php";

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
    <title>Quản lý Liên hệ | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <link rel="stylesheet" href="../tai_nguyen/css/_admin_header.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
        .filter-card, .detail-card, .table-custom-card { border: 1px solid #e7edf6; border-radius: 12px; background: #fff; box-shadow: 0 3px 12px rgba(22,53,98,.04); }
        .filter-card, .detail-card { padding: 18px; margin-bottom: 20px; }
        .table-custom-card { overflow: hidden; }
        .request-content { white-space: pre-wrap; overflow-wrap: anywhere; }
    </style>
</head>
<body>
    <?php require __DIR__ . "/_header_admin.php"; ?>

    <main class="container page-container py-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <nav aria-label="breadcrumb"><ol class="breadcrumb small mb-1"><li class="breadcrumb-item"><a href="index.php">Bảng điều khiển</a></li><li class="breadcrumb-item active" aria-current="page">Quản lý liên hệ</li></ol></nav>
                <h1 class="h5 fw-bold text-navy mb-0"><i class="bi bi-headset me-2 text-primary" aria-hidden="true"></i>QUẢN LÝ YÊU CẦU HỖ TRỢ</h1>
            </div>
            <a class="btn btn-outline-primary btn-sm" href="../lien_he.php" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Xem trang Liên hệ</a>
        </div>

        <?php if (is_string($thong_bao) && $thong_bao !== ""): ?>
            <div class="alert alert-<?= $escape($loai_thong_bao) ?> alert-dismissible fade show small" role="status">
                <?= $escape($thong_bao) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
            </div>
        <?php endif; ?>

        <?php if ($loi_tai_du_lieu): ?>
            <div class="alert alert-danger small" role="alert">Không thể tải yêu cầu liên hệ. Hãy kiểm tra cấu trúc bảng lien_he và thử lại.</div>
        <?php else: ?>
            <div class="row g-3 mb-3" aria-label="Thống kê yêu cầu theo trạng thái">
                <?php
                $summary_cards = [
                    ["moi", "Yêu cầu mới", "bi-inbox-fill", "text-primary"],
                    ["dang_xu_ly", "Đang xử lý", "bi-arrow-repeat", "text-warning"],
                    ["da_phan_hoi", "Đã phản hồi", "bi-reply-fill", "text-info"],
                    ["da_dong", "Đã đóng", "bi-check2-circle", "text-success"],
                ];
                foreach ($summary_cards as [$key, $label, $icon, $color]):
                ?>
                    <div class="col-6 col-lg-3">
                        <div class="content-panel h-100">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <div><div class="small text-secondary"><?= $escape($label) ?></div><div class="h4 fw-bold mb-0"><?= number_format($so_luong[$key], 0, ",", ".") ?></div></div>
                                <i class="bi <?= $escape($icon . " " . $color) ?> fs-3" aria-hidden="true"></i>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($chi_tiet_id !== null): ?>
                <section class="detail-card" aria-labelledby="requestDetailTitle">
                    <?php if ($loi_chi_tiet): ?>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                            <p class="text-danger mb-0" role="alert">Không tìm thấy yêu cầu liên hệ được chọn.</p>
                            <a class="btn btn-outline-secondary btn-sm" href="quan_ly_lien_he.php">Quay lại danh sách</a>
                        </div>
                    <?php elseif ($chi_tiet): ?>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                            <h2 id="requestDetailTitle" class="h6 fw-bold text-navy mb-0">CHI TIẾT YÊU CẦU #<?= (int) $chi_tiet["id"] ?></h2>
                            <a class="btn btn-outline-secondary btn-sm" href="quan_ly_lien_he.php">Quay lại danh sách</a>
                        </div>
                        <dl class="row mb-3">
                            <dt class="col-sm-3">Họ tên</dt><dd class="col-sm-9"><?= $escape($chi_tiet["ho_ten"]) ?></dd>
                            <dt class="col-sm-3">Email</dt><dd class="col-sm-9"><a href="mailto:<?= $escape($chi_tiet["email"]) ?>"><?= $escape($chi_tiet["email"]) ?></a></dd>
                            <dt class="col-sm-3">Vai trò</dt><dd class="col-sm-9"><?= $escape($vai_tro[$chi_tiet["vai_tro"]] ?? $chi_tiet["vai_tro"]) ?></dd>
                            <dt class="col-sm-3">Tiêu đề</dt><dd class="col-sm-9"><?= $escape($chi_tiet["tieu_de"]) ?></dd>
                            <dt class="col-sm-3">Ngày gửi</dt><dd class="col-sm-9"><?= $escape($format_datetime($chi_tiet["ngay_gui"])) ?></dd>
                            <dt class="col-sm-3">Cập nhật gần nhất</dt><dd class="col-sm-9"><?= $escape($format_datetime($chi_tiet["ngay_cap_nhat"])) ?></dd>
                            <dt class="col-sm-3">Trạng thái</dt><dd class="col-sm-9"><?= $escape($trang_thai[$chi_tiet["trang_thai"]] ?? $chi_tiet["trang_thai"]) ?></dd>
                            <dt class="col-sm-3">Nội dung</dt><dd class="col-sm-9"><div class="request-content"><?= $escape($chi_tiet["noi_dung"]) ?></div></dd>
                            <dt class="col-sm-3">Nội dung phản hồi</dt>
                            <dd class="col-sm-9">
                                <?php if (is_string($chi_tiet["noi_dung_phan_hoi"]) && trim($chi_tiet["noi_dung_phan_hoi"]) !== ""): ?>
                                    <div class="request-content"><?= $escape($chi_tiet["noi_dung_phan_hoi"]) ?></div>
                                <?php else: ?>
                                    <span class="text-secondary">Chưa có phản hồi.</span>
                                <?php endif; ?>
                            </dd>
                            <dt class="col-sm-3">Thời gian phản hồi</dt>
                            <dd class="col-sm-9"><?= $chi_tiet["ngay_phan_hoi"] ? $escape($format_datetime($chi_tiet["ngay_phan_hoi"])) : "—" ?></dd>
                        </dl>
                        <hr>
                        <form method="post" action="quan_ly_lien_he.php?id=<?= (int) $chi_tiet["id"] ?>" class="mb-4">
                            <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                            <input type="hidden" name="hanh_dong" value="luu_phan_hoi">
                            <input type="hidden" name="lien_he_id" value="<?= (int) $chi_tiet["id"] ?>">
                            <label class="form-label small fw-semibold" for="noi_dung_phan_hoi">Nội dung phản hồi</label>
                            <textarea class="form-control" id="noi_dung_phan_hoi" name="noi_dung_phan_hoi" rows="5" maxlength="10000" required><?= $escape($chi_tiet["noi_dung_phan_hoi"] ?? "") ?></textarea>
                            <div class="form-text">Lưu phản hồi sẽ cập nhật trạng thái thành “Đã phản hồi”. Nội dung được lưu trên website; hệ thống không gửi email.</div>
                            <button class="btn btn-primary btn-sm mt-2" type="submit"><i class="bi bi-reply-fill me-1" aria-hidden="true"></i>Lưu phản hồi</button>
                        </form>
                        <form method="post" action="quan_ly_lien_he.php?id=<?= (int) $chi_tiet["id"] ?>" class="row g-3 align-items-end">
                            <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                            <input type="hidden" name="hanh_dong" value="cap_nhat_trang_thai">
                            <input type="hidden" name="lien_he_id" value="<?= (int) $chi_tiet["id"] ?>">
                            <div class="col-12 col-md-4">
                                <label class="form-label small fw-semibold" for="trang_thai">Cập nhật trạng thái</label>
                                <select class="form-select form-select-sm" id="trang_thai" name="trang_thai" required>
                                    <?php foreach ($trang_thai as $key => $label): ?>
                                        <option value="<?= $escape($key) ?>" <?= $chi_tiet["trang_thai"] === $key ? "selected" : "" ?>><?= $escape($label) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-md-4">
                                <button class="btn btn-primary btn-sm w-100" type="submit"><i class="bi bi-save me-1" aria-hidden="true"></i>Lưu trạng thái</button>
                            </div>
                        </form>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <section class="filter-card" aria-label="Tìm kiếm và lọc yêu cầu">
                <form method="get" action="quan_ly_lien_he.php" class="row g-2 align-items-end">
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold mb-1" for="tu_khoa">Tìm yêu cầu</label>
                        <input class="form-control form-control-sm" id="tu_khoa" name="tu_khoa" type="search" value="<?= $escape($tu_khoa) ?>" placeholder="Họ tên, email hoặc tiêu đề">
                    </div>
                    <div class="col-12 col-sm-7 col-md-4">
                        <label class="form-label small fw-semibold mb-1" for="loc_trang_thai">Trạng thái</label>
                        <select class="form-select form-select-sm" id="loc_trang_thai" name="trang_thai">
                            <option value="">Tất cả trạng thái</option>
                            <?php foreach ($trang_thai as $key => $label): ?>
                                <option value="<?= $escape($key) ?>" <?= $loc_trang_thai === $key ? "selected" : "" ?>><?= $escape($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-sm-5 col-md-2 d-flex gap-2">
                        <button class="btn btn-primary btn-sm flex-grow-1" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Lọc</button>
                        <a class="btn btn-outline-secondary btn-sm" href="quan_ly_lien_he.php" aria-label="Xóa bộ lọc"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></a>
                    </div>
                </form>
            </section>

            <section class="table-custom-card" aria-labelledby="requestListHeading">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 border-bottom bg-light">
                    <h2 id="requestListHeading" class="h6 fw-bold text-navy mb-0">DANH SÁCH YÊU CẦU <span class="badge text-bg-primary rounded-pill"><?= number_format(count($danh_sach), 0, ",", ".") ?></span></h2>
                    <small class="text-secondary">Yêu cầu mới nhất hiển thị trước.</small>
                </div>
                <?php if (!$danh_sach): ?>
                    <div class="text-center py-5 text-secondary" role="status">Không có yêu cầu phù hợp với bộ lọc.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr><th>ID</th><th>Người gửi</th><th>Email</th><th>Vai trò</th><th>Tiêu đề</th><th>Ngày gửi</th><th>Trạng thái</th><th class="text-end">Chi tiết</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($danh_sach as $yeu_cau): ?>
                                    <?php
                                    $status_class = [
                                        "moi" => "text-bg-primary",
                                        "dang_xu_ly" => "text-bg-warning",
                                        "da_phan_hoi" => "text-bg-info",
                                        "da_dong" => "text-bg-success",
                                    ][$yeu_cau["trang_thai"]] ?? "text-bg-secondary";
                                    ?>
                                    <tr>
                                        <td><?= (int) $yeu_cau["id"] ?></td>
                                        <td class="fw-semibold"><?= $escape($yeu_cau["ho_ten"]) ?></td>
                                        <td><a href="mailto:<?= $escape($yeu_cau["email"]) ?>"><?= $escape($yeu_cau["email"]) ?></a></td>
                                        <td><?= $escape($vai_tro[$yeu_cau["vai_tro"]] ?? $yeu_cau["vai_tro"]) ?></td>
                                        <td><?= $escape($yeu_cau["tieu_de"]) ?></td>
                                        <td class="small text-nowrap"><?= $escape($format_datetime($yeu_cau["ngay_gui"])) ?></td>
                                        <td><span class="badge <?= $escape($status_class) ?>"><?= $escape($trang_thai[$yeu_cau["trang_thai"]] ?? $yeu_cau["trang_thai"]) ?></span></td>
                                        <td class="text-end"><a class="btn btn-outline-primary btn-sm" href="quan_ly_lien_he.php?id=<?= (int) $yeu_cau["id"] ?>"><i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">Xem chi tiết</span></a></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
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
                <span class="brand-copy"><strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong><small>KHU VỰC QUẢN TRỊ</small></span>
            </a>
            <p class="mb-0">Khu vực quản trị hệ thống thi trắc nghiệm trực tuyến THPT.</p>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
