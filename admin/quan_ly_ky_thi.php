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
    error_log("Admin Verification Error: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể xác minh quyền quản trị lúc này.");
}

if (
    !isset($_SESSION["csrf_quan_ly_ky_thi"])
    || !is_string($_SESSION["csrf_quan_ly_ky_thi"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_quan_ly_ky_thi"]) !== 1
) {
    $_SESSION["csrf_quan_ly_ky_thi"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_quan_ly_ky_thi"];

$thong_bao = $_SESSION["thong_bao_ky_thi_admin"] ?? "";
$loai_thong_bao = $_SESSION["loai_thong_bao_ky_thi_admin"] ?? "info";
unset($_SESSION["thong_bao_ky_thi_admin"], $_SESSION["loai_thong_bao_ky_thi_admin"]);

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$read_string = static function (array $source, string $key): string {
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : "";
};
$set_flash = static function (string $message, string $type = "danger"): void {
    $_SESSION["thong_bao_ky_thi_admin"] = $message;
    $_SESSION["loai_thong_bao_ky_thi_admin"] = $type;
};
$parse_datetime = static function ($value): ?DateTimeImmutable {
    if (!is_string($value) || preg_match("/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}\z/", $value) !== 1) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat("!Y-m-d\TH:i", $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (
        !$date
        || ($errors !== false && ($errors["warning_count"] > 0 || $errors["error_count"] > 0))
        || $date->format("Y-m-d\TH:i") !== $value
    ) {
        return null;
    }
    return $date;
};
$format_datetime = static function ($value): string {
    $timestamp = strtotime((string) $value);
    return $timestamp === false ? "—" : date("d/m/Y H:i", $timestamp);
};
$format_datetime_input = static function ($value): string {
    return is_string($value) ? str_replace(" ", "T", substr($value, 0, 16)) : "";
};

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = $read_string($_POST, "hanh_dong");

    if (!is_string($token_gui_len) || !hash_equals($csrf_token, $token_gui_len)) {
        $set_flash("Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang.");
        header("Location: quan_ly_ky_thi.php");
        exit;
    }

    if (in_array($hanh_dong, ["them", "sua"], true)) {
        $ky_thi_id = null;
        if ($hanh_dong === "sua") {
            $ky_thi_id = filter_var(
                $_POST["ky_thi_id"] ?? "",
                FILTER_VALIDATE_INT,
                ["options" => ["min_range" => 1]]
            );
        }
        $ten_ky_thi = $read_string($_POST, "ten_ky_thi");
        $de_thi_raw = $_POST["de_thi_id"] ?? "";
        $de_thi_id = is_string($de_thi_raw)
            ? filter_var($de_thi_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
            : false;
        $lop_raw = $_POST["lop_hoc_id"] ?? "";
        $lop_hoc_id = is_string($lop_raw)
            ? filter_var($lop_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
            : false;
        $bat_dau_raw = $_POST["ngay_bat_dau"] ?? "";
        $ket_thuc_raw = $_POST["ngay_ket_thuc"] ?? "";
        $bat_dau = $parse_datetime($bat_dau_raw);
        $ket_thuc = $parse_datetime($ket_thuc_raw);

        if ($hanh_dong === "sua" && $ky_thi_id === false) {
            $set_flash("Mã kỳ thi cần cập nhật không hợp lệ.");
        } elseif ($ten_ky_thi === "") {
            $set_flash("Vui lòng nhập tên kỳ thi.");
        } elseif (mb_strlen($ten_ky_thi, "UTF-8") > 200) {
            $set_flash("Tên kỳ thi không được vượt quá 200 ký tự.");
        } elseif ($de_thi_id === false || $lop_hoc_id === false) {
            $set_flash("Vui lòng chọn đề thi và lớp áp dụng hợp lệ.");
        } elseif (!$bat_dau || !$ket_thuc) {
            $set_flash("Vui lòng nhập thời gian bắt đầu và kết thúc hợp lệ.");
        } elseif ($ket_thuc <= $bat_dau) {
            $set_flash("Thời gian kết thúc phải sau thời gian bắt đầu.");
        } else {
            try {
                $conn->beginTransaction();

                $stmt_de = $conn->prepare(
                    "SELECT d.id
                     FROM de_thi d
                     INNER JOIN nguoi_dung u
                         ON u.id = d.giao_vien_id
                        AND u.vai_tro = 'giaovien'
                        AND u.trang_thai_duyet = 'da_duyet'
                     INNER JOIN giao_vien_mon_hoc gm
                         ON gm.giao_vien_id = d.giao_vien_id
                        AND gm.mon_hoc_id = d.mon_hoc_id
                     WHERE d.id = :de_thi_id
                       AND EXISTS (
                           SELECT 1 FROM chi_tiet_de_thi ctd
                           WHERE ctd.de_thi_id = d.id
                       )
                     FOR UPDATE"
                );
                $stmt_de->execute(["de_thi_id" => $de_thi_id]);
                if (!$stmt_de->fetchColumn()) {
                    throw new DomainException("Đề thi đã chọn không hợp lệ, chưa có câu hỏi hoặc giáo viên chưa được duyệt/phân công môn.");
                }

                $stmt_lop = $conn->prepare("SELECT id FROM lop_hoc WHERE id = :id FOR UPDATE");
                $stmt_lop->execute(["id" => $lop_hoc_id]);
                if (!$stmt_lop->fetchColumn()) {
                    throw new DomainException("Lớp học đã chọn không tồn tại.");
                }

                if ($hanh_dong === "sua") {
                    $stmt_ky_thi = $conn->prepare("SELECT id FROM ky_thi WHERE id = :id FOR UPDATE");
                    $stmt_ky_thi->execute(["id" => $ky_thi_id]);
                    if (!$stmt_ky_thi->fetchColumn()) {
                        throw new DomainException("Kỳ thi cần cập nhật không tồn tại.");
                    }
                    $stmt_bai_lam = $conn->prepare("SELECT COUNT(*) FROM bai_lam WHERE ky_thi_id = :id");
                    $stmt_bai_lam->execute(["id" => $ky_thi_id]);
                    if ((int) $stmt_bai_lam->fetchColumn() > 0) {
                        throw new DomainException("Kỳ thi đã có lượt làm bài. Để bảo toàn lịch sử và kết quả, không thể chỉnh sửa kỳ thi này.");
                    }
                }

                $bat_dau_sql = $bat_dau->format("Y-m-d H:i:s");
                $ket_thuc_sql = $ket_thuc->format("Y-m-d H:i:s");
                if ($hanh_dong === "them") {
                    $stmt = $conn->prepare(
                        "INSERT INTO ky_thi
                            (ten_ky_thi, de_thi_id, lop_hoc_id, ngay_bat_dau, ngay_ket_thuc, trang_thai)
                         VALUES (
                            :ten_ky_thi, :de_thi_id, :lop_hoc_id, :ngay_bat_dau, :ngay_ket_thuc,
                            CASE
                                WHEN NOW() < :bat_dau_trang_thai THEN 'chua_bat_dau'
                                WHEN NOW() < :ket_thuc_trang_thai THEN 'dang_dien_ra'
                                ELSE 'da_ket_thuc'
                            END
                         )"
                    );
                    $stmt->execute([
                        "ten_ky_thi" => $ten_ky_thi,
                        "de_thi_id" => $de_thi_id,
                        "lop_hoc_id" => $lop_hoc_id,
                        "ngay_bat_dau" => $bat_dau_sql,
                        "ngay_ket_thuc" => $ket_thuc_sql,
                        "bat_dau_trang_thai" => $bat_dau_sql,
                        "ket_thuc_trang_thai" => $ket_thuc_sql,
                    ]);
                } else {
                    $stmt = $conn->prepare(
                        "UPDATE ky_thi
                         SET ten_ky_thi = :ten_ky_thi,
                             de_thi_id = :de_thi_id,
                             lop_hoc_id = :lop_hoc_id,
                             ngay_bat_dau = :ngay_bat_dau,
                             ngay_ket_thuc = :ngay_ket_thuc,
                             trang_thai = CASE
                                 WHEN NOW() < :bat_dau_trang_thai THEN 'chua_bat_dau'
                                 WHEN NOW() < :ket_thuc_trang_thai THEN 'dang_dien_ra'
                                 ELSE 'da_ket_thuc'
                             END
                         WHERE id = :id
                           AND NOT EXISTS (
                               SELECT 1 FROM bai_lam bl WHERE bl.ky_thi_id = :id_bai_lam
                           )"
                    );
                    $stmt->execute([
                        "ten_ky_thi" => $ten_ky_thi,
                        "de_thi_id" => $de_thi_id,
                        "lop_hoc_id" => $lop_hoc_id,
                        "ngay_bat_dau" => $bat_dau_sql,
                        "ngay_ket_thuc" => $ket_thuc_sql,
                        "bat_dau_trang_thai" => $bat_dau_sql,
                        "ket_thuc_trang_thai" => $ket_thuc_sql,
                        "id" => $ky_thi_id,
                        "id_bai_lam" => $ky_thi_id,
                    ]);
                    if ($stmt->rowCount() !== 1) {
                        throw new DomainException("Không thể cập nhật kỳ thi. Hãy tải lại trang để kiểm tra dữ liệu.");
                    }
                }

                $conn->commit();
                $set_flash($hanh_dong === "them" ? "Đã tạo kỳ thi thành công." : "Đã cập nhật kỳ thi thành công.", "success");
            } catch (DomainException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                $set_flash($e->getMessage());
            } catch (PDOException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                error_log("Error saving admin exam: " . $e->getMessage());
                $set_flash("Không thể lưu kỳ thi lúc này. Dữ liệu hiện có được giữ nguyên.");
            }
        }

        header("Location: quan_ly_ky_thi.php");
        exit;
    }

    if ($hanh_dong === "xoa") {
        $ky_thi_id = filter_var(
            $_POST["ky_thi_id"] ?? "",
            FILTER_VALIDATE_INT,
            ["options" => ["min_range" => 1]]
        );
        if ($ky_thi_id === false) {
            $set_flash("Mã kỳ thi cần xóa không hợp lệ.");
        } else {
            try {
                $conn->beginTransaction();
                $stmt = $conn->prepare("SELECT id FROM ky_thi WHERE id = :id FOR UPDATE");
                $stmt->execute(["id" => $ky_thi_id]);
                if (!$stmt->fetchColumn()) {
                    throw new DomainException("Kỳ thi không tồn tại hoặc đã bị xóa trước đó.");
                }
                $stmt = $conn->prepare("SELECT COUNT(*) FROM bai_lam WHERE ky_thi_id = :id");
                $stmt->execute(["id" => $ky_thi_id]);
                if ((int) $stmt->fetchColumn() > 0) {
                    throw new DomainException("Kỳ thi đã có lượt làm bài. Không thể xóa vì cần bảo toàn bài làm và kết quả thi.");
                }

                $stmt = $conn->prepare(
                    "DELETE FROM ky_thi
                     WHERE id = :id
                       AND NOT EXISTS (
                           SELECT 1 FROM bai_lam bl WHERE bl.ky_thi_id = :id_bai_lam
                       )"
                );
                $stmt->execute(["id" => $ky_thi_id, "id_bai_lam" => $ky_thi_id]);
                if ($stmt->rowCount() !== 1) {
                    throw new DomainException("Không thể xóa kỳ thi. Hãy tải lại trang để kiểm tra dữ liệu.");
                }
                $conn->commit();
                $set_flash("Đã xóa kỳ thi thành công.", "success");
            } catch (DomainException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                $set_flash($e->getMessage());
            } catch (PDOException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                error_log("Error deleting admin exam: " . $e->getMessage());
                $set_flash("Không thể xóa kỳ thi lúc này. Dữ liệu liên quan được giữ nguyên.");
            }
        }
        header("Location: quan_ly_ky_thi.php");
        exit;
    }

    $set_flash("Thao tác kỳ thi không hợp lệ.");
    header("Location: quan_ly_ky_thi.php");
    exit;
}

$tu_khoa = $read_string($_GET, "tu_khoa");
$mon_hoc_raw = $_GET["mon_hoc_id"] ?? "";
$mon_hoc_loc = is_string($mon_hoc_raw)
    ? filter_var($mon_hoc_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
$mon_hoc_loc = $mon_hoc_loc === false ? null : $mon_hoc_loc;
$lop_raw = $_GET["lop_hoc_id"] ?? "";
$lop_loc = is_string($lop_raw)
    ? filter_var($lop_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : false;
$lop_loc = $lop_loc === false ? null : $lop_loc;
$trang_thai_loc = $read_string($_GET, "trang_thai");
if (!in_array($trang_thai_loc, ["chua_bat_dau", "dang_dien_ra", "da_ket_thuc"], true)) {
    $trang_thai_loc = "";
}

$danh_sach_ky_thi = [];
$danh_sach_mon = [];
$danh_sach_lop = [];
$de_thi_hop_le = [];
$so_gv_cho_duyet = 0;
$tong_so_ky_thi = 0;
$so_ky_thi_theo_trang_thai = [
    "chua_bat_dau" => 0,
    "dang_dien_ra" => 0,
    "da_ket_thuc" => 0,
];
$loi_tai_du_lieu = false;

try {
    $danh_sach_mon = $conn->query("SELECT id, ma_mon, ten_mon FROM mon_hoc ORDER BY ten_mon, id")->fetchAll();
    $danh_sach_lop = $conn->query("SELECT id, ten_lop, khoi_lop, nam_hoc FROM lop_hoc ORDER BY khoi_lop, ten_lop, id")->fetchAll();
    $de_thi_hop_le = $conn->query(
        "SELECT d.id, d.ten_de, m.ten_mon, u.ho_ten AS ten_giao_vien
         FROM de_thi d
         INNER JOIN mon_hoc m ON m.id = d.mon_hoc_id
         INNER JOIN nguoi_dung u
             ON u.id = d.giao_vien_id
            AND u.vai_tro = 'giaovien'
            AND u.trang_thai_duyet = 'da_duyet'
         INNER JOIN giao_vien_mon_hoc gm
             ON gm.giao_vien_id = d.giao_vien_id
            AND gm.mon_hoc_id = d.mon_hoc_id
         WHERE EXISTS (
             SELECT 1 FROM chi_tiet_de_thi ctd WHERE ctd.de_thi_id = d.id
         )
         ORDER BY m.ten_mon, d.ten_de, d.id"
    )->fetchAll();

    $sql = "
        SELECT k.id, k.ten_ky_thi, k.de_thi_id, k.lop_hoc_id,
               k.ngay_bat_dau, k.ngay_ket_thuc,
               d.ten_de, d.mon_hoc_id,
               m.ma_mon, m.ten_mon,
               l.ten_lop, l.khoi_lop, l.nam_hoc,
               COALESCE(u.ho_ten, 'Chưa xác định') AS ten_giao_vien,
               (SELECT COUNT(*) FROM bai_lam bl WHERE bl.ky_thi_id = k.id) AS so_bai_lam,
               CASE
                   WHEN NOW() >= k.ngay_ket_thuc THEN 'da_ket_thuc'
                   WHEN NOW() < k.ngay_bat_dau THEN 'chua_bat_dau'
                   ELSE 'dang_dien_ra'
               END AS trang_thai_thuc_te
        FROM ky_thi k
        INNER JOIN de_thi d ON d.id = k.de_thi_id
        INNER JOIN mon_hoc m ON m.id = d.mon_hoc_id
        INNER JOIN lop_hoc l ON l.id = k.lop_hoc_id
        LEFT JOIN nguoi_dung u ON u.id = d.giao_vien_id AND u.vai_tro = 'giaovien'
        WHERE 1 = 1
    ";
    $params = [];
    if ($tu_khoa !== "") {
        $sql .= " AND k.ten_ky_thi LIKE :tu_khoa";
        $params["tu_khoa"] = "%" . $tu_khoa . "%";
    }
    if ($mon_hoc_loc !== null) {
        $sql .= " AND d.mon_hoc_id = :mon_hoc_id";
        $params["mon_hoc_id"] = $mon_hoc_loc;
    }
    if ($lop_loc !== null) {
        $sql .= " AND k.lop_hoc_id = :lop_hoc_id";
        $params["lop_hoc_id"] = $lop_loc;
    }
    if ($trang_thai_loc === "chua_bat_dau") {
        $sql .= " AND NOW() < k.ngay_bat_dau";
    } elseif ($trang_thai_loc === "dang_dien_ra") {
        $sql .= " AND NOW() >= k.ngay_bat_dau AND NOW() < k.ngay_ket_thuc";
    } elseif ($trang_thai_loc === "da_ket_thuc") {
        $sql .= " AND NOW() >= k.ngay_ket_thuc";
    }
    $sql .= " ORDER BY k.ngay_bat_dau DESC, k.id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $danh_sach_ky_thi = $stmt->fetchAll();
    $tong_so_ky_thi = (int) $conn->query("SELECT COUNT(*) FROM ky_thi")->fetchColumn();
    $stmt_trang_thai = $conn->query(
        "SELECT
            SUM(CASE WHEN NOW() < ngay_bat_dau THEN 1 ELSE 0 END) AS chua_bat_dau,
            SUM(CASE WHEN NOW() >= ngay_bat_dau AND NOW() < ngay_ket_thuc THEN 1 ELSE 0 END) AS dang_dien_ra,
            SUM(CASE WHEN NOW() >= ngay_ket_thuc THEN 1 ELSE 0 END) AS da_ket_thuc
         FROM ky_thi"
    );
    $so_ky_thi_theo_trang_thai = array_map(
        "intval",
        $stmt_trang_thai->fetch() ?: $so_ky_thi_theo_trang_thai
    );
    $so_gv_cho_duyet = (int) $conn->query(
        "SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'giaovien' AND trang_thai_duyet = 'cho_duyet'"
    )->fetchColumn();
} catch (PDOException $e) {
    error_log("Error loading admin exams: " . $e->getMessage());
    $loi_tai_du_lieu = true;
    $danh_sach_ky_thi = [];
}

$nhan_trang_thai = static function (string $status): array {
    if ($status === "dang_dien_ra") {
        return ["Đang diễn ra", "text-bg-success"];
    }
    if ($status === "da_ket_thuc") {
        return ["Đã kết thúc", "text-bg-secondary"];
    }
    return ["Sắp diễn ra", "text-bg-primary"];
};

$trang_hien_tai = "quan_ly_ky_thi.php";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quản lý Kỳ thi | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <link rel="stylesheet" href="../tai_nguyen/css/_admin_header.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
        .filter-card { border: 1px solid #e7edf6; border-radius: 12px; background: #fff; padding: 18px; margin-bottom: 20px; box-shadow: 0 3px 12px rgba(22, 53, 98, .03); }
        .table-custom-card { border: 1px solid #e7edf6; border-radius: 12px; background: #fff; box-shadow: 0 4px 14px rgba(22, 53, 98, .04); overflow: hidden; }
    </style>
</head>
<body>
    <?php require __DIR__ . "/_header_admin.php"; ?>

    <main class="container page-container py-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <nav aria-label="breadcrumb"><ol class="breadcrumb small mb-1"><li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Bảng điều khiển</a></li><li class="breadcrumb-item active" aria-current="page">Quản lý kỳ thi</li></ol></nav>
                <h1 class="h5 fw-bold text-navy mb-0"><i class="bi bi-journal-check me-2 text-primary" aria-hidden="true"></i>QUẢN LÝ KỲ THI</h1>
                <p class="text-secondary small mb-0 mt-1">Theo dõi lịch thi, đề thi, lớp áp dụng và kết quả đã phát sinh.</p>
            </div>
            <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#modalThemKyThi"><i class="bi bi-plus-circle-fill me-1" aria-hidden="true"></i>Tạo kỳ thi</button>
        </div>

        <?php if ($thong_bao !== ""): ?>
            <div class="alert alert-<?= $escape($loai_thong_bao) ?> alert-dismissible fade show small shadow-sm" role="status"><?= $escape($thong_bao) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button></div>
        <?php endif; ?>
        <?php if ($loi_tai_du_lieu): ?>
            <div class="alert alert-danger small shadow-sm" role="alert">Không thể tải dữ liệu kỳ thi lúc này. Vui lòng thử lại sau.</div>
        <?php endif; ?>

        <section class="row g-3 mb-4" aria-label="Thống kê kỳ thi">
            <div class="col-12 col-sm-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body d-flex align-items-center justify-content-between"><div><small class="text-secondary fw-semibold">TỔNG KỲ THI</small><div class="fs-3 fw-bold text-primary"><?= number_format($tong_so_ky_thi, 0, ",", ".") ?></div></div><i class="bi bi-journal-check fs-2 text-primary"></i></div></div></div>
            <?php foreach (["chua_bat_dau" => ["SẮP DIỄN RA", "text-primary"], "dang_dien_ra" => ["ĐANG DIỄN RA", "text-success"], "da_ket_thuc" => ["ĐÃ KẾT THÚC", "text-secondary"]] as $statusKey => $statusInfo): ?>
                <div class="col-12 col-sm-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body d-flex align-items-center justify-content-between"><div><small class="text-secondary fw-semibold"><?= $statusInfo[0] ?></small><div class="fs-3 fw-bold <?= $statusInfo[1] ?>"><?= $loi_tai_du_lieu ? "—" : number_format($so_ky_thi_theo_trang_thai[$statusKey], 0, ",", ".") ?></div></div><i class="bi bi-clock-history fs-2 <?= $statusInfo[1] ?>"></i></div></div></div>
            <?php endforeach; ?>
        </section>

        <section class="filter-card" aria-label="Tìm kiếm và lọc kỳ thi">
            <form method="GET" action="quan_ly_ky_thi.php" class="row g-2 align-items-end">
                <div class="col-12 col-md-4"><label for="tu_khoa" class="form-label small fw-semibold text-secondary mb-1">Tìm theo tên kỳ thi</label><input class="form-control form-control-sm" type="search" name="tu_khoa" id="tu_khoa" value="<?= $escape($tu_khoa) ?>" placeholder="Nhập tên kỳ thi..."></div>
                <div class="col-12 col-sm-6 col-md-2"><label for="mon_hoc_id" class="form-label small fw-semibold text-secondary mb-1">Môn học</label><select class="form-select form-select-sm" name="mon_hoc_id" id="mon_hoc_id"><option value="">Tất cả môn</option><?php foreach ($danh_sach_mon as $mon): ?><option value="<?= (int) $mon["id"] ?>" <?= $mon_hoc_loc === (int) $mon["id"] ? "selected" : "" ?>><?= $escape($mon["ten_mon"]) ?></option><?php endforeach; ?></select></div>
                <div class="col-12 col-sm-6 col-md-3"><label for="lop_hoc_id" class="form-label small fw-semibold text-secondary mb-1">Lớp học</label><select class="form-select form-select-sm" name="lop_hoc_id" id="lop_hoc_id"><option value="">Tất cả lớp</option><?php foreach ($danh_sach_lop as $lop): ?><option value="<?= (int) $lop["id"] ?>" <?= $lop_loc === (int) $lop["id"] ? "selected" : "" ?>><?= $escape($lop["ten_lop"]) ?> · Khối <?= $escape($lop["khoi_lop"]) ?> · <?= $escape($lop["nam_hoc"]) ?></option><?php endforeach; ?></select></div>
                <div class="col-12 col-sm-8 col-md-2"><label for="trang_thai" class="form-label small fw-semibold text-secondary mb-1">Trạng thái thực tế</label><select class="form-select form-select-sm" name="trang_thai" id="trang_thai"><option value="">Tất cả trạng thái</option><option value="chua_bat_dau" <?= $trang_thai_loc === "chua_bat_dau" ? "selected" : "" ?>>Sắp diễn ra</option><option value="dang_dien_ra" <?= $trang_thai_loc === "dang_dien_ra" ? "selected" : "" ?>>Đang diễn ra</option><option value="da_ket_thuc" <?= $trang_thai_loc === "da_ket_thuc" ? "selected" : "" ?>>Đã kết thúc</option></select></div>
                <div class="col-12 col-sm-4 col-md-1 d-flex gap-2"><button class="btn btn-primary btn-sm flex-grow-1" type="submit" title="Lọc"><i class="bi bi-funnel-fill" aria-hidden="true"></i></button><?php if ($tu_khoa !== "" || $mon_hoc_loc !== null || $lop_loc !== null || $trang_thai_loc !== ""): ?><a href="quan_ly_ky_thi.php" class="btn btn-outline-secondary btn-sm" title="Xóa bộ lọc"><i class="bi bi-arrow-counterclockwise"></i></a><?php endif; ?></div>
            </form>
        </section>

        <section class="table-custom-card" aria-labelledby="examListHeading">
            <div class="d-flex flex-wrap align-items-center justify-content-between p-3 border-bottom bg-light"><h2 id="examListHeading" class="h6 fw-bold mb-0 text-navy"><i class="bi bi-card-list me-1 text-primary" aria-hidden="true"></i>DANH SÁCH KỲ THI <span class="badge text-bg-primary rounded-pill ms-2"><?= count($danh_sach_ky_thi) ?></span></h2><small class="text-secondary">Tổng số bản ghi: <?= number_format($tong_so_ky_thi, 0, ",", ".") ?></small></div>
            <?php if ($loi_tai_du_lieu): ?>
                <div class="text-center py-5 text-secondary"><i class="bi bi-exclamation-triangle fs-1 d-block text-danger mb-2" aria-hidden="true"></i>Dữ liệu kỳ thi tạm thời không khả dụng.</div>
            <?php elseif (!$danh_sach_ky_thi): ?>
                <div class="text-center py-5 text-secondary"><i class="bi bi-journal-x fs-1 d-block text-primary opacity-50 mb-2" aria-hidden="true"></i>Không tìm thấy kỳ thi phù hợp với điều kiện tìm kiếm.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-secondary"><tr><th scope="col">Kỳ thi</th><th scope="col">Môn / Đề thi</th><th scope="col">Lớp áp dụng</th><th scope="col">Giáo viên</th><th scope="col">Thời gian</th><th scope="col" class="text-center">Trạng thái</th><th scope="col" class="text-center">Bài làm</th><th scope="col" class="text-end">Thao tác</th></tr></thead>
                        <tbody>
                            <?php foreach ($danh_sach_ky_thi as $ky_thi): ?>
                                <?php [$ten_trang_thai, $class_trang_thai] = $nhan_trang_thai((string) $ky_thi["trang_thai_thuc_te"]); $da_co_bai_lam = (int) $ky_thi["so_bai_lam"] > 0; ?>
                                <tr>
                                    <td><strong class="text-navy"><?= $escape($ky_thi["ten_ky_thi"]) ?></strong><small class="d-block text-secondary">#<?= (int) $ky_thi["id"] ?></small></td>
                                    <td><span class="d-block fw-semibold"><?= $escape($ky_thi["ten_mon"]) ?></span><small class="text-secondary"><?= $escape($ky_thi["ten_de"]) ?></small></td>
                                    <td><?= $escape($ky_thi["ten_lop"]) ?><small class="d-block text-secondary">Khối <?= $escape($ky_thi["khoi_lop"]) ?> · <?= $escape($ky_thi["nam_hoc"]) ?></small></td>
                                    <td><?= $escape($ky_thi["ten_giao_vien"]) ?></td>
                                    <td class="small"><span class="d-block">Bắt đầu: <?= $escape($format_datetime($ky_thi["ngay_bat_dau"])) ?></span><span class="d-block">Kết thúc: <?= $escape($format_datetime($ky_thi["ngay_ket_thuc"])) ?></span></td>
                                    <td class="text-center"><span class="badge <?= $class_trang_thai ?>"><?= $ten_trang_thai ?></span></td>
                                    <td class="text-center"><?= (int) $ky_thi["so_bai_lam"] ?></td>
                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm" role="group" aria-label="Thao tác kỳ thi">
                                            <?php if (!$da_co_bai_lam): ?>
                                                <button type="button" class="btn btn-outline-primary btn-sua-ky-thi" data-bs-toggle="modal" data-bs-target="#modalSuaKyThi"
                                                        data-id="<?= (int) $ky_thi["id"] ?>" data-ten="<?= $escape($ky_thi["ten_ky_thi"]) ?>"
                                                        data-de="<?= (int) $ky_thi["de_thi_id"] ?>" data-lop="<?= (int) $ky_thi["lop_hoc_id"] ?>"
                                                        data-batdau="<?= $escape($format_datetime_input($ky_thi["ngay_bat_dau"])) ?>"
                                                        data-ketthuc="<?= $escape($format_datetime_input($ky_thi["ngay_ket_thuc"])) ?>"
                                                        title="Sửa kỳ thi"><i class="bi bi-pencil-square" aria-hidden="true"></i></button>
                                                <button type="button" class="btn btn-outline-danger btn-xoa-ky-thi" data-bs-toggle="modal" data-bs-target="#modalXoaKyThi" data-id="<?= (int) $ky_thi["id"] ?>" data-ten="<?= $escape($ky_thi["ten_ky_thi"]) ?>" title="Xóa kỳ thi"><i class="bi bi-trash3" aria-hidden="true"></i></button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-outline-secondary" disabled title="Đã có bài làm; khóa chỉnh sửa và xóa để bảo toàn kết quả"><i class="bi bi-shield-lock" aria-hidden="true"></i></button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <?php foreach (["them" => ["modalThemKyThi", "THÊM KỲ THI", null], "sua" => ["modalSuaKyThi", "CHỈNH SỬA KỲ THI", "sua_"]] as $mode => $modal): ?>
        <div class="modal fade" id="<?= $modal[0] ?>" tabindex="-1" aria-labelledby="<?= $modal[0] ?>Title" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content border-0 shadow">
                <form method="POST" action="quan_ly_ky_thi.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="<?= $mode ?>">
                    <?php if ($mode === "sua"): ?><input type="hidden" name="ky_thi_id" id="sua_ky_thi_id"><?php endif; ?>
                    <div class="modal-header bg-light"><h2 class="modal-title h6 fw-bold text-navy" id="<?= $modal[0] ?>Title"><i class="bi bi-journal-check me-1 text-primary"></i><?= $modal[1] ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                    <div class="modal-body">
                        <div class="mb-3"><label class="form-label small fw-semibold" for="<?= $mode ?>_ten_ky_thi">Tên kỳ thi <span class="text-danger">*</span></label><input class="form-control" id="<?= $mode ?>_ten_ky_thi" name="ten_ky_thi" maxlength="200" required></div>
                        <div class="mb-3"><label class="form-label small fw-semibold" for="<?= $mode ?>_de_thi_id">Đề thi <span class="text-danger">*</span></label><select class="form-select" id="<?= $mode ?>_de_thi_id" name="de_thi_id" required><option value="">-- Chọn đề thi đã được giáo viên duyệt/phân công --</option><?php foreach ($de_thi_hop_le as $de): ?><option value="<?= (int) $de["id"] ?>"><?= $escape($de["ten_mon"]) ?> · <?= $escape($de["ten_de"]) ?> · GV: <?= $escape($de["ten_giao_vien"]) ?></option><?php endforeach; ?></select><?php if (!$de_thi_hop_le): ?><small class="text-danger">Chưa có đề thi hợp lệ (cần giáo viên đã duyệt, được phân công môn và đề có câu hỏi).</small><?php endif; ?></div>
                        <div class="mb-3"><label class="form-label small fw-semibold" for="<?= $mode ?>_lop_hoc_id">Lớp áp dụng <span class="text-danger">*</span></label><select class="form-select" id="<?= $mode ?>_lop_hoc_id" name="lop_hoc_id" required><option value="">-- Chọn lớp --</option><?php foreach ($danh_sach_lop as $lop): ?><option value="<?= (int) $lop["id"] ?>"><?= $escape($lop["ten_lop"]) ?> · Khối <?= $escape($lop["khoi_lop"]) ?> · <?= $escape($lop["nam_hoc"]) ?></option><?php endforeach; ?></select></div>
                        <div class="row g-3"><div class="col-md-6"><label class="form-label small fw-semibold" for="<?= $mode ?>_ngay_bat_dau">Thời gian bắt đầu <span class="text-danger">*</span></label><input class="form-control" id="<?= $mode ?>_ngay_bat_dau" name="ngay_bat_dau" type="datetime-local" required></div><div class="col-md-6"><label class="form-label small fw-semibold" for="<?= $mode ?>_ngay_ket_thuc">Thời gian kết thúc <span class="text-danger">*</span></label><input class="form-control" id="<?= $mode ?>_ngay_ket_thuc" name="ngay_ket_thuc" type="datetime-local" required></div></div>
                    </div>
                    <div class="modal-footer bg-light"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy</button><button type="submit" class="btn btn-primary btn-sm fw-semibold"><?= $mode === "them" ? "Tạo kỳ thi" : "Lưu thay đổi" ?></button></div>
                </form>
            </div></div>
        </div>
    <?php endforeach; ?>

    <div class="modal fade" id="modalXoaKyThi" tabindex="-1" aria-labelledby="modalXoaKyThiTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
            <form method="POST" action="quan_ly_ky_thi.php">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                <input type="hidden" name="hanh_dong" value="xoa">
                <input type="hidden" name="ky_thi_id" id="xoa_ky_thi_id">
                <div class="modal-header bg-danger-subtle"><h2 class="modal-title h6 fw-bold text-danger" id="modalXoaKyThiTitle"><i class="bi bi-exclamation-triangle-fill me-1"></i>XÁC NHẬN XÓA KỲ THI</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                <div class="modal-body">Xác nhận xóa kỳ thi <strong id="xoa_ten_ky_thi" class="text-danger"></strong>? Chỉ xóa được khi chưa có bài làm.</div>
                <div class="modal-footer bg-light"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy</button><button type="submit" class="btn btn-danger btn-sm fw-semibold">Xác nhận xóa</button></div>
            </form>
        </div></div>
    </div>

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
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.querySelectorAll('.btn-sua-ky-thi').forEach(function (button) {
                button.addEventListener('click', function () {
                    document.getElementById('sua_ky_thi_id').value = this.getAttribute('data-id');
                    document.getElementById('sua_ten_ky_thi').value = this.getAttribute('data-ten');
                    document.getElementById('sua_de_thi_id').value = this.getAttribute('data-de');
                    document.getElementById('sua_lop_hoc_id').value = this.getAttribute('data-lop');
                    document.getElementById('sua_ngay_bat_dau').value = this.getAttribute('data-batdau');
                    document.getElementById('sua_ngay_ket_thuc').value = this.getAttribute('data-ketthuc');
                });
            });
            document.querySelectorAll('.btn-xoa-ky-thi').forEach(function (button) {
                button.addEventListener('click', function () {
                    document.getElementById('xoa_ky_thi_id').value = this.getAttribute('data-id');
                    document.getElementById('xoa_ten_ky_thi').textContent = this.getAttribute('data-ten');
                });
            });
        });
    </script>
</body>
</html>
