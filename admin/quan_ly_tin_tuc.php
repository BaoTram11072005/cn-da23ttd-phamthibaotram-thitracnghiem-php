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
    $admin_id = (int) $admin["id"];
    if (!empty($admin["ho_ten"])) {
        $ho_ten_admin = (string) $admin["ho_ten"];
    }
} catch (PDOException $e) {
    error_log("Admin news verification error: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể xác minh quyền quản trị lúc này.");
}

if (
    !isset($_SESSION["csrf_quan_ly_tin_tuc"])
    || !is_string($_SESSION["csrf_quan_ly_tin_tuc"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_quan_ly_tin_tuc"]) !== 1
) {
    $_SESSION["csrf_quan_ly_tin_tuc"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_quan_ly_tin_tuc"];

$danh_muc = [
    "thong_bao_chung" => "Thông báo chung",
    "lich_thi" => "Lịch thi",
    "huong_dan_hoc_tap" => "Hướng dẫn học tập",
    "hoat_dong_nha_truong" => "Hoạt động của nhà trường",
];
$trang_thai = [
    "ban_nhap" => "Bản nháp",
    "da_xuat_ban" => "Đã xuất bản",
];
$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$read_string = static function (array $source, string $key): string {
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : "";
};
$set_flash = static function (string $message, string $type = "danger"): void {
    $_SESSION["thong_bao_tin_tuc"] = $message;
    $_SESSION["loai_thong_bao_tin_tuc"] = $type;
};
$redirect = static function (): void {
    header("Location: quan_ly_tin_tuc.php");
    exit;
};
$upload_dir = __DIR__ . "/../tai_nguyen/hinh_anh/tin_tuc";
$upload_prefix = "tai_nguyen/hinh_anh/tin_tuc/";
$upload_max_bytes = 5 * 1024 * 1024;
$image_mimes = [
    "image/jpeg" => "jpg",
    "image/png" => "png",
    "image/webp" => "webp",
];
$is_managed_image = static function (?string $path) use ($upload_prefix): bool {
    return $path !== null
        && preg_match(
            "~\\A" . preg_quote($upload_prefix, "~") . "[a-f0-9]{32}\\.(?:jpg|png|webp)\\z~",
            $path
        ) === 1;
};
$remove_managed_image = static function (?string $path) use ($is_managed_image): void {
    if (!$is_managed_image($path)) {
        return;
    }
    $file_path = __DIR__ . "/../" . $path;
    if (is_file($file_path) && !@unlink($file_path)) {
        error_log("Could not remove managed news image: " . $file_path);
    }
};
$store_uploaded_image = static function (array $file) use (
    $upload_dir,
    $upload_prefix,
    $upload_max_bytes,
    $image_mimes
): ?string {
    if (!isset($file["error"]) || !is_int($file["error"])) {
        throw new RuntimeException("Tệp ảnh tải lên không hợp lệ.");
    }
    if ($file["error"] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file["error"] !== UPLOAD_ERR_OK) {
        throw new RuntimeException("Không thể tải ảnh lên. Vui lòng chọn ảnh khác.");
    }
    if (
        !isset($file["tmp_name"], $file["size"])
        || !is_string($file["tmp_name"])
        || !is_uploaded_file($file["tmp_name"])
        || (int) $file["size"] < 1
        || (int) $file["size"] > $upload_max_bytes
    ) {
        throw new RuntimeException("Ảnh phải có dung lượng tối đa 5 MB.");
    }

    if (!class_exists("finfo")) {
        throw new RuntimeException("Máy chủ chưa hỗ trợ kiểm tra ảnh tải lên.");
    }
    $image_info = @getimagesize($file["tmp_name"]);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file["tmp_name"]);
    if (
        !is_array($image_info)
        || !isset($image_mimes[$mime])
        || !isset($image_info["mime"])
        || $image_info["mime"] !== $mime
        || $image_info[0] < 1
        || $image_info[1] < 1
        || $image_info[0] > 10000
        || $image_info[1] > 10000
    ) {
        throw new RuntimeException("Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP hợp lệ.");
    }

    if (!is_dir($upload_dir) && !@mkdir($upload_dir, 0755, true) && !is_dir($upload_dir)) {
        error_log("Could not prepare news image directory: " . $upload_dir);
        throw new RuntimeException("Không thể chuẩn bị thư mục lưu ảnh.");
    }
    $name = bin2hex(random_bytes(16)) . "." . $image_mimes[$mime];
    $target = $upload_dir . DIRECTORY_SEPARATOR . $name;
    if (!move_uploaded_file($file["tmp_name"], $target)) {
        error_log("Could not store uploaded news image: " . $target);
        throw new RuntimeException("Không thể lưu ảnh tải lên.");
    }

    return $upload_prefix . $name;
};

$thong_bao = $_SESSION["thong_bao_tin_tuc"] ?? "";
$loai_thong_bao = $_SESSION["loai_thong_bao_tin_tuc"] ?? "info";
unset($_SESSION["thong_bao_tin_tuc"], $_SESSION["loai_thong_bao_tin_tuc"]);

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = $read_string($_POST, "hanh_dong");

    if (!is_string($token_gui_len) || !hash_equals($csrf_token, $token_gui_len)) {
        $set_flash("Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.");
        $redirect();
    }

    if (in_array($hanh_dong, ["them", "sua"], true)) {
        $tin_tuc_id = null;
        if ($hanh_dong === "sua") {
            $tin_tuc_id = filter_var(
                $_POST["tin_tuc_id"] ?? "",
                FILTER_VALIDATE_INT,
                ["options" => ["min_range" => 1]]
            );
        }
        $tieu_de = $read_string($_POST, "tieu_de");
        $noi_dung = isset($_POST["noi_dung"]) && is_string($_POST["noi_dung"])
            ? trim($_POST["noi_dung"])
            : "";
        $danh_muc_id = $read_string($_POST, "danh_muc");
        $trang_thai_id = $read_string($_POST, "trang_thai_gui");
        $xoa_anh = isset($_POST["xoa_anh"]) && $_POST["xoa_anh"] === "1";
        $anh_moi = null;
        $anh_cu = null;

        if ($hanh_dong === "sua" && $tin_tuc_id === false) {
            $set_flash("Mã bài viết cần cập nhật không hợp lệ.");
        } elseif ($tieu_de === "" || $noi_dung === "") {
            $set_flash("Vui lòng nhập tiêu đề và nội dung bài viết.");
        } elseif (mb_strlen($tieu_de, "UTF-8") > 255) {
            $set_flash("Tiêu đề không được vượt quá 255 ký tự.");
        } elseif (!array_key_exists($danh_muc_id, $danh_muc)) {
            $set_flash("Vui lòng chọn danh mục hợp lệ.");
        } elseif (!array_key_exists($trang_thai_id, $trang_thai)) {
            $set_flash("Vui lòng chọn trạng thái bản nháp hoặc đã xuất bản.");
        } else {
            try {
                if ($hanh_dong === "sua") {
                    $stmt = $conn->prepare(
                        "SELECT id, anh_dai_dien
                         FROM tin_tuc
                         WHERE id = :id
                         LIMIT 1"
                    );
                    $stmt->execute(["id" => $tin_tuc_id]);
                    $bai_cu = $stmt->fetch();
                    if (!$bai_cu) {
                        $set_flash("Bài viết không tồn tại hoặc đã bị xóa.");
                        $redirect();
                    }
                    $anh_cu = $bai_cu["anh_dai_dien"];
                }

                if (isset($_FILES["anh_dai_dien"])) {
                    $anh_moi = $store_uploaded_image($_FILES["anh_dai_dien"]);
                }
                $anh_luu = $anh_moi
                    ?? ($xoa_anh ? null : ($hanh_dong === "sua" ? $anh_cu : null));

                if ($hanh_dong === "them") {
                    $stmt = $conn->prepare(
                        "INSERT INTO tin_tuc
                            (tieu_de, noi_dung, danh_muc, anh_dai_dien, nguoi_dang_id, trang_thai)
                         VALUES
                            (:tieu_de, :noi_dung, :danh_muc, :anh_dai_dien, :nguoi_dang_id, :trang_thai)"
                    );
                    $stmt->execute([
                        "tieu_de" => $tieu_de,
                        "noi_dung" => $noi_dung,
                        "danh_muc" => $danh_muc_id,
                        "anh_dai_dien" => $anh_luu,
                        "nguoi_dang_id" => $admin_id,
                        "trang_thai" => $trang_thai_id,
                    ]);
                    $set_flash("Đã tạo bài viết.", "success");
                } else {
                    $stmt = $conn->prepare(
                        "UPDATE tin_tuc
                         SET tieu_de = :tieu_de,
                             noi_dung = :noi_dung,
                             danh_muc = :danh_muc,
                             anh_dai_dien = :anh_dai_dien,
                             trang_thai = :trang_thai
                         WHERE id = :id"
                    );
                    $stmt->execute([
                        "tieu_de" => $tieu_de,
                        "noi_dung" => $noi_dung,
                        "danh_muc" => $danh_muc_id,
                        "anh_dai_dien" => $anh_luu,
                        "trang_thai" => $trang_thai_id,
                        "id" => $tin_tuc_id,
                    ]);
                    if ($anh_moi !== null || $xoa_anh) {
                        $remove_managed_image($anh_cu);
                    }
                    $set_flash("Đã cập nhật bài viết.", "success");
                }
            } catch (RuntimeException $e) {
                if ($anh_moi !== null) {
                    $remove_managed_image($anh_moi);
                }
                $set_flash($e->getMessage());
            } catch (PDOException $e) {
                if ($anh_moi !== null) {
                    $remove_managed_image($anh_moi);
                }
                error_log("Admin news save error: " . $e->getMessage());
                $set_flash("Không thể lưu bài viết lúc này. Vui lòng thử lại sau.");
            }
        }
        $redirect();
    }

    if ($hanh_dong === "xoa") {
        $tin_tuc_id = filter_var(
            $_POST["tin_tuc_id"] ?? "",
            FILTER_VALIDATE_INT,
            ["options" => ["min_range" => 1]]
        );
        if ($tin_tuc_id === false) {
            $set_flash("Mã bài viết cần xóa không hợp lệ.");
        } else {
            try {
                $stmt = $conn->prepare("SELECT anh_dai_dien FROM tin_tuc WHERE id = :id LIMIT 1");
                $stmt->execute(["id" => $tin_tuc_id]);
                $bai = $stmt->fetch();
                if (!$bai) {
                    $set_flash("Bài viết không tồn tại hoặc đã bị xóa.");
                } else {
                    $stmt = $conn->prepare("DELETE FROM tin_tuc WHERE id = :id");
                    $stmt->execute(["id" => $tin_tuc_id]);
                    $remove_managed_image($bai["anh_dai_dien"]);
                    $set_flash("Đã xóa bài viết.", "success");
                }
            } catch (PDOException $e) {
                error_log("Admin news delete error: " . $e->getMessage());
                $set_flash("Không thể xóa bài viết lúc này. Vui lòng thử lại sau.");
            }
        }
        $redirect();
    }

    $set_flash("Thao tác không hợp lệ.");
    $redirect();
}

$tu_khoa = $read_string($_GET, "tu_khoa");
$loc_danh_muc = $read_string($_GET, "danh_muc");
$loc_trang_thai = $read_string($_GET, "trang_thai");
$edit_raw = $_GET["sua"] ?? "";
$edit_id = $edit_raw === ""
    ? null
    : (is_string($edit_raw)
        ? filter_var($edit_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
        : false);
$loi_tai_du_lieu = false;
$bai_can_sua = null;
$danh_sach_bai = [];
$tong_so_bai = 0;
$where = [];
$params = [];
if ($tu_khoa !== "") {
    $where[] = "(t.tieu_de LIKE :tu_khoa_tieu_de OR t.noi_dung LIKE :tu_khoa_noi_dung)";
    $like = "%" . $tu_khoa . "%";
    $params["tu_khoa_tieu_de"] = $like;
    $params["tu_khoa_noi_dung"] = $like;
}
if ($loc_danh_muc !== "" && array_key_exists($loc_danh_muc, $danh_muc)) {
    $where[] = "t.danh_muc = :loc_danh_muc";
    $params["loc_danh_muc"] = $loc_danh_muc;
}
if ($loc_trang_thai !== "" && array_key_exists($loc_trang_thai, $trang_thai)) {
    $where[] = "t.trang_thai = :loc_trang_thai";
    $params["loc_trang_thai"] = $loc_trang_thai;
}
$where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

try {
    if ($edit_id !== null) {
        if ($edit_id === false) {
            $set_flash("Mã bài viết cần sửa không hợp lệ.");
            $redirect();
        }
        $stmt = $conn->prepare("SELECT * FROM tin_tuc WHERE id = :id LIMIT 1");
        $stmt->execute(["id" => $edit_id]);
        $bai_can_sua = $stmt->fetch();
        if (!$bai_can_sua) {
            $set_flash("Bài viết không tồn tại hoặc đã bị xóa.");
            $redirect();
        }
    }

    $stmt = $conn->prepare(
        "SELECT COUNT(*)
         FROM tin_tuc t
         " . $where_sql
    );
    $stmt->execute($params);
    $tong_so_bai = (int) $stmt->fetchColumn();

    $stmt = $conn->prepare(
        "SELECT t.id, t.tieu_de, t.danh_muc, t.anh_dai_dien, t.trang_thai,
                t.ngay_tao, t.ngay_cap_nhat, u.ho_ten AS ten_nguoi_dang
         FROM tin_tuc t
         LEFT JOIN nguoi_dung u ON u.id = t.nguoi_dang_id
         " . $where_sql . "
         ORDER BY t.ngay_cap_nhat DESC, t.id DESC"
    );
    $stmt->execute($params);
    $danh_sach_bai = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Admin news listing query error: " . $e->getMessage());
    $loi_tai_du_lieu = true;
    $bai_can_sua = null;
    $danh_sach_bai = [];
    $tong_so_bai = 0;
}

$format_datetime = static function ($value): string {
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};

$trang_hien_tai = "quan_ly_tin_tuc.php";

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
    <title>Quản lý Tin tức | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <link rel="stylesheet" href="../tai_nguyen/css/_admin_header.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
        .filter-card, .editor-card, .table-custom-card { border: 1px solid #e7edf6; border-radius: 12px; background: #fff; box-shadow: 0 3px 12px rgba(22,53,98,.04); }
        .filter-card, .editor-card { padding: 18px; margin-bottom: 20px; }
        .table-custom-card { overflow: hidden; }
        .news-thumb { width: 64px; height: 48px; object-fit: cover; border-radius: 6px; }
        .editor-content { min-height: 240px; }
    </style>
</head>
<body>
    <?php require __DIR__ . "/_header_admin.php"; ?>

    <main class="container page-container py-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <nav aria-label="breadcrumb"><ol class="breadcrumb small mb-1"><li class="breadcrumb-item"><a href="index.php">Bảng điều khiển</a></li><li class="breadcrumb-item active" aria-current="page">Quản lý tin tức</li></ol></nav>
                <h1 class="h5 fw-bold text-navy mb-0"><i class="bi bi-newspaper me-2 text-primary" aria-hidden="true"></i>QUẢN LÝ TIN TỨC &amp; THÔNG BÁO</h1>
            </div>
            <a class="btn btn-outline-primary btn-sm" href="../tin_tuc.php" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Xem trang công khai</a>
        </div>

        <?php if ($thong_bao !== ""): ?>
            <div class="alert alert-<?= $escape($loai_thong_bao) ?> alert-dismissible fade show small" role="status">
                <?= $escape($thong_bao) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
            </div>
        <?php endif; ?>
        <?php if ($loi_tai_du_lieu): ?>
            <div class="alert alert-danger small" role="alert">Không thể tải dữ liệu tin tức. Hãy xác nhận bảng tin_tuc đã được tạo theo SQL đã duyệt.</div>
        <?php endif; ?>

        <?php if (!$loi_tai_du_lieu): ?>
            <section class="editor-card" aria-labelledby="editorTitle">
                <h2 id="editorTitle" class="h6 fw-bold text-navy mb-3"><?= $bai_can_sua ? "CHỈNH SỬA BÀI VIẾT" : "THÊM BÀI VIẾT" ?></h2>
                <form method="post" action="quan_ly_tin_tuc.php" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="<?= $bai_can_sua ? "sua" : "them" ?>">
                    <?php if ($bai_can_sua): ?><input type="hidden" name="tin_tuc_id" value="<?= (int) $bai_can_sua["id"] ?>"><?php endif; ?>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label small fw-semibold" for="tieu_de">Tiêu đề</label>
                            <input class="form-control" id="tieu_de" name="tieu_de" maxlength="255" required value="<?= $escape($bai_can_sua["tieu_de"] ?? "") ?>">
                        </div>
                        <div class="col-12 col-md-6">
                            <label class="form-label small fw-semibold" for="danh_muc">Danh mục</label>
                            <select class="form-select" id="danh_muc" name="danh_muc" required>
                                <?php foreach ($danh_muc as $key => $label): ?>
                                    <option value="<?= $escape($key) ?>" <?= ($bai_can_sua["danh_muc"] ?? "thong_bao_chung") === $key ? "selected" : "" ?>><?= $escape($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6 d-flex align-items-end">
                            <div class="small text-secondary pb-2">Chọn lưu bản nháp hoặc xuất bản bằng nút bên dưới.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold" for="noi_dung">Nội dung</label>
                            <textarea class="form-control editor-content" id="noi_dung" name="noi_dung" required><?= $escape($bai_can_sua["noi_dung"] ?? "") ?></textarea>
                            <div class="form-text">Nội dung văn bản thuần; không nhập mã HTML hoặc script.</div>
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label small fw-semibold" for="anh_dai_dien">Ảnh đại diện (không bắt buộc)</label>
                            <input class="form-control" type="file" id="anh_dai_dien" name="anh_dai_dien" accept="image/jpeg,image/png,image/webp">
                            <div class="form-text">Chỉ JPG, PNG hoặc WEBP; tối đa 5 MB.</div>
                            <?php if ($bai_can_sua && $is_managed_image($bai_can_sua["anh_dai_dien"])): ?>
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" id="xoa_anh" name="xoa_anh" value="1">
                                    <label class="form-check-label small" for="xoa_anh">Gỡ ảnh hiện tại</label>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="col-12 d-flex flex-wrap gap-2 align-items-end">
                            <button class="btn btn-outline-primary btn-sm" type="submit" name="trang_thai_gui" value="ban_nhap"><i class="bi bi-file-earmark me-1" aria-hidden="true"></i>Lưu bản nháp</button>
                            <button class="btn btn-primary btn-sm" type="submit" name="trang_thai_gui" value="da_xuat_ban"><i class="bi bi-send me-1" aria-hidden="true"></i>Xuất bản</button>
                            <?php if ($bai_can_sua): ?><a class="btn btn-outline-secondary btn-sm" href="quan_ly_tin_tuc.php">Hủy chỉnh sửa</a><?php endif; ?>
                        </div>
                    </div>
                </form>
            </section>

            <section class="filter-card mb-3" aria-label="Tìm kiếm và lọc bài viết">
                <form method="get" action="quan_ly_tin_tuc.php" class="row g-2 align-items-end">
                    <div class="col-12 col-md-5">
                        <label class="form-label small fw-semibold mb-1" for="tu_khoa">Tìm bài viết</label>
                        <input class="form-control form-control-sm" id="tu_khoa" name="tu_khoa" type="search" value="<?= $escape($tu_khoa) ?>" placeholder="Tiêu đề hoặc nội dung">
                    </div>
                    <div class="col-12 col-sm-6 col-md-3">
                        <label class="form-label small fw-semibold mb-1" for="loc_danh_muc">Danh mục</label>
                        <select class="form-select form-select-sm" id="loc_danh_muc" name="danh_muc">
                            <option value="">Tất cả danh mục</option>
                            <?php foreach ($danh_muc as $key => $label): ?>
                                <option value="<?= $escape($key) ?>" <?= $loc_danh_muc === $key ? "selected" : "" ?>><?= $escape($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-sm-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1" for="loc_trang_thai">Trạng thái</label>
                        <select class="form-select form-select-sm" id="loc_trang_thai" name="trang_thai">
                            <option value="">Tất cả trạng thái</option>
                            <?php foreach ($trang_thai as $key => $label): ?>
                                <option value="<?= $escape($key) ?>" <?= $loc_trang_thai === $key ? "selected" : "" ?>><?= $escape($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-md-2 d-flex gap-2">
                        <button class="btn btn-primary btn-sm flex-grow-1" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Lọc</button>
                        <a class="btn btn-outline-secondary btn-sm" href="quan_ly_tin_tuc.php" aria-label="Xóa bộ lọc"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></a>
                    </div>
                </form>
            </section>

            <section class="table-custom-card" aria-labelledby="newsListHeading">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 p-3 border-bottom bg-light">
                    <h2 id="newsListHeading" class="h6 fw-bold text-navy mb-0">DANH SÁCH BÀI VIẾT <span class="badge text-bg-primary rounded-pill"><?= number_format($tong_so_bai, 0, ",", ".") ?></span></h2>
                    <small class="text-secondary">Bản nháp chỉ hiển thị trong khu vực Admin.</small>
                </div>
                <?php if (!$danh_sach_bai): ?>
                    <div class="text-center py-5 text-secondary" role="status">Chưa có bài viết phù hợp với bộ lọc.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th>Ảnh</th><th>Tiêu đề</th><th>Danh mục</th><th>Người đăng</th><th>Cập nhật</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
                            <tbody>
                                <?php foreach ($danh_sach_bai as $bai): ?>
                                    <tr>
                                        <td><?php if ($is_managed_image($bai["anh_dai_dien"])): ?><img class="news-thumb" src="../<?= $escape($bai["anh_dai_dien"]) ?>" alt=""><?php else: ?><span class="text-secondary">—</span><?php endif; ?></td>
                                        <td class="fw-semibold"><?= $escape($bai["tieu_de"]) ?></td>
                                        <td><?= $escape($danh_muc[$bai["danh_muc"]] ?? $bai["danh_muc"]) ?></td>
                                        <td><?= $escape($bai["ten_nguoi_dang"] ?? "Không xác định") ?></td>
                                        <td class="small"><?= $escape($format_datetime($bai["ngay_cap_nhat"])) ?></td>
                                        <td><span class="badge <?= $bai["trang_thai"] === "da_xuat_ban" ? "text-bg-success" : "text-bg-secondary" ?>"><?= $escape($trang_thai[$bai["trang_thai"]] ?? $bai["trang_thai"]) ?></span></td>
                                        <td class="text-end text-nowrap">
                                            <a class="btn btn-outline-primary btn-sm" href="quan_ly_tin_tuc.php?sua=<?= (int) $bai["id"] ?>"><i class="bi bi-pencil-square" aria-hidden="true"></i><span class="visually-hidden">Sửa</span></a>
                                            <form class="d-inline" method="post" action="quan_ly_tin_tuc.php" onsubmit="return confirm('Bạn có chắc muốn xóa bài viết này?');">
                                                <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                                                <input type="hidden" name="hanh_dong" value="xoa">
                                                <input type="hidden" name="tin_tuc_id" value="<?= (int) $bai["id"] ?>">
                                                <button class="btn btn-outline-danger btn-sm" type="submit"><i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Xóa</span></button>
                                            </form>
                                            <?php if ($bai["trang_thai"] === "da_xuat_ban"): ?>
                                                <a class="btn btn-outline-secondary btn-sm" href="../tin_tuc.php?id=<?= (int) $bai["id"] ?>" target="_blank" rel="noopener" aria-label="Xem bài viết"><i class="bi bi-eye" aria-hidden="true"></i></a>
                                            <?php endif; ?>
                                        </td>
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
                <span class="brand-copy"><strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong><small>TRƯỜNG TRUNG HỌC PHỔ THÔNG</small></span>
            </a>
            <p class="mb-0">Khu vực quản trị hệ thống thi trắc nghiệm trực tuyến THPT.</p>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
