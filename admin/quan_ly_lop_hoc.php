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

// 1. Xác thực lại quyền admin trong CSDL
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

// 2. Khởi tạo CSRF token
if (
    !isset($_SESSION["csrf_quan_ly_lop_hoc"])
    || !is_string($_SESSION["csrf_quan_ly_lop_hoc"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_quan_ly_lop_hoc"]) !== 1
) {
    $_SESSION["csrf_quan_ly_lop_hoc"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_quan_ly_lop_hoc"];

// 3. Lấy thông báo flash
$thong_bao = $_SESSION["thong_bao_lop"] ?? "";
$loai_thong_bao = $_SESSION["loai_thong_bao_lop"] ?? "info";
unset($_SESSION["thong_bao_lop"], $_SESSION["loai_thong_bao_lop"]);

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};

// ── XỬ LÝ POST (THÊM / SỬA / XÓA LỚP HỌC) ───────────────────────────────────
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = $_POST["hanh_dong"] ?? "";

    if (!is_string($token_gui_len) || !hash_equals($csrf_token, $token_gui_len)) {
        $_SESSION["thong_bao_lop"] = "Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.";
        $_SESSION["loai_thong_bao_lop"] = "danger";
        header("Location: quan_ly_lop_hoc.php");
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // THAO TÁC 1: THÊM LỚP HỌC MỚI
    // ─────────────────────────────────────────────────────────────────────────
    if ($hanh_dong === "them") {
        $ten_lop = trim((string) ($_POST["ten_lop"] ?? ""));
        $khoi_lop = trim((string) ($_POST["khoi_lop"] ?? ""));
        $nam_hoc = trim((string) ($_POST["nam_hoc"] ?? ""));

        if ($ten_lop === "" || $khoi_lop === "" || $nam_hoc === "") {
            $_SESSION["thong_bao_lop"] = "Vui lòng nhập đầy đủ tên lớp, khối lớp và năm học.";
            $_SESSION["loai_thong_bao_lop"] = "danger";
        } elseif (!in_array($khoi_lop, ["10", "11", "12"], true)) {
            $_SESSION["thong_bao_lop"] = "Khối lớp phải là một trong các khối 10, 11 hoặc 12.";
            $_SESSION["loai_thong_bao_lop"] = "danger";
        } elseif (mb_strlen($ten_lop, "UTF-8") > 50) {
            $_SESSION["thong_bao_lop"] = "Tên lớp không được vượt quá 50 ký tự.";
            $_SESSION["loai_thong_bao_lop"] = "danger";
        } elseif (mb_strlen($nam_hoc, "UTF-8") > 20) {
            $_SESSION["thong_bao_lop"] = "Năm học không được vượt quá 20 ký tự.";
            $_SESSION["loai_thong_bao_lop"] = "danger";
        } else {
            try {
                // Kiểm tra trùng tên lớp
                $stmt = $conn->prepare("SELECT id FROM lop_hoc WHERE ten_lop = :ten_lop LIMIT 1");
                $stmt->execute(["ten_lop" => $ten_lop]);
                if ($stmt->fetch()) {
                    $_SESSION["thong_bao_lop"] = "Tên lớp '{$ten_lop}' đã tồn tại trong hệ thống. Vui lòng chọn tên khác.";
                    $_SESSION["loai_thong_bao_lop"] = "danger";
                } else {
                    $stmt_ins = $conn->prepare(
                        "INSERT INTO lop_hoc (ten_lop, khoi_lop, nam_hoc)
                         VALUES (:ten_lop, :khoi_lop, :nam_hoc)"
                    );
                    $stmt_ins->execute([
                        "ten_lop" => $ten_lop,
                        "khoi_lop" => $khoi_lop,
                        "nam_hoc" => $nam_hoc,
                    ]);

                    $_SESSION["thong_bao_lop"] = "Đã thêm thành công lớp học: {$ten_lop} (Khối {$khoi_lop} · Năm học {$nam_hoc}).";
                    $_SESSION["loai_thong_bao_lop"] = "success";
                }
            } catch (PDOException $e) {
                error_log("Error adding class: " . $e->getMessage());
                $_SESSION["thong_bao_lop"] = "Không thể thêm lớp học lúc này. Chi tiết lỗi đã được ghi lại.";
                $_SESSION["loai_thong_bao_lop"] = "danger";
            }
        }
        header("Location: quan_ly_lop_hoc.php");
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // THAO TÁC 2: CHỈNH SỬA THÔNG TIN LỚP HỌC
    // ─────────────────────────────────────────────────────────────────────────
    if ($hanh_dong === "sua") {
        $lop_hoc_id_raw = $_POST["lop_hoc_id"] ?? null;
        $lop_hoc_id = filter_var($lop_hoc_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);

        $ten_lop = trim((string) ($_POST["ten_lop"] ?? ""));
        $khoi_lop = trim((string) ($_POST["khoi_lop"] ?? ""));
        $nam_hoc = trim((string) ($_POST["nam_hoc"] ?? ""));

        if ($lop_hoc_id === false) {
            $_SESSION["thong_bao_lop"] = "Mã lớp học không hợp lệ.";
            $_SESSION["loai_thong_bao_lop"] = "danger";
        } elseif ($ten_lop === "" || $khoi_lop === "" || $nam_hoc === "") {
            $_SESSION["thong_bao_lop"] = "Vui lòng nhập đầy đủ tên lớp, khối lớp và năm học.";
            $_SESSION["loai_thong_bao_lop"] = "danger";
        } elseif (!in_array($khoi_lop, ["10", "11", "12"], true)) {
            $_SESSION["thong_bao_lop"] = "Khối lớp phải là một trong các khối 10, 11 hoặc 12.";
            $_SESSION["loai_thong_bao_lop"] = "danger";
        } elseif (mb_strlen($ten_lop, "UTF-8") > 50) {
            $_SESSION["thong_bao_lop"] = "Tên lớp không được vượt quá 50 ký tự.";
            $_SESSION["loai_thong_bao_lop"] = "danger";
        } elseif (mb_strlen($nam_hoc, "UTF-8") > 20) {
            $_SESSION["thong_bao_lop"] = "Năm học không được vượt quá 20 ký tự.";
            $_SESSION["loai_thong_bao_lop"] = "danger";
        } else {
            try {
                // Kiểm tra lớp có tồn tại không
                $stmt = $conn->prepare("SELECT id FROM lop_hoc WHERE id = :id LIMIT 1");
                $stmt->execute(["id" => $lop_hoc_id]);
                if (!$stmt->fetch()) {
                    $_SESSION["thong_bao_lop"] = "Lớp học cần chỉnh sửa không tồn tại trong hệ thống.";
                    $_SESSION["loai_thong_bao_lop"] = "danger";
                } else {
                    // Kiểm tra trùng tên lớp với các lớp khác
                    $stmt = $conn->prepare("SELECT id FROM lop_hoc WHERE ten_lop = :ten_lop AND id != :id LIMIT 1");
                    $stmt->execute(["ten_lop" => $ten_lop, "id" => $lop_hoc_id]);
                    if ($stmt->fetch()) {
                        $_SESSION["thong_bao_lop"] = "Tên lớp '{$ten_lop}' đã được sử dụng bởi một lớp khác.";
                        $_SESSION["loai_thong_bao_lop"] = "danger";
                    } else {
                        $stmt_up = $conn->prepare(
                            "UPDATE lop_hoc
                             SET ten_lop = :ten_lop,
                                 khoi_lop = :khoi_lop,
                                 nam_hoc = :nam_hoc
                             WHERE id = :id"
                        );
                        $stmt_up->execute([
                            "ten_lop" => $ten_lop,
                            "khoi_lop" => $khoi_lop,
                            "nam_hoc" => $nam_hoc,
                            "id" => $lop_hoc_id,
                        ]);

                        $_SESSION["thong_bao_lop"] = "Đã cập nhật thông tin lớp học '{$ten_lop}' thành công.";
                        $_SESSION["loai_thong_bao_lop"] = "success";
                    }
                }
            } catch (PDOException $e) {
                error_log("Error updating class: " . $e->getMessage());
                $_SESSION["thong_bao_lop"] = "Không thể cập nhật lớp học lúc này. Chi tiết lỗi đã được ghi nhận.";
                $_SESSION["loai_thong_bao_lop"] = "danger";
            }
        }
        header("Location: quan_ly_lop_hoc.php");
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // THAO TÁC 3: XÓA LỚP HỌC (KIỂM TRA RÀNG BUỘC CHẶT CHẼ)
    // ─────────────────────────────────────────────────────────────────────────
    if ($hanh_dong === "xoa") {
        $lop_hoc_id_raw = $_POST["lop_hoc_id"] ?? null;
        $lop_hoc_id = filter_var($lop_hoc_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);

        if ($lop_hoc_id === false) {
            $_SESSION["thong_bao_lop"] = "Mã lớp học cần xóa không hợp lệ.";
            $_SESSION["loai_thong_bao_lop"] = "danger";
        } else {
            try {
                // Kiểm tra xem lớp học có tồn tại hay không
                $stmt = $conn->prepare("SELECT ten_lop FROM lop_hoc WHERE id = :id LIMIT 1");
                $stmt->execute(["id" => $lop_hoc_id]);
                $lop = $stmt->fetch();

                if (!$lop) {
                    $_SESSION["thong_bao_lop"] = "Lớp học không tồn tại hoặc đã bị xóa trước đó.";
                    $_SESSION["loai_thong_bao_lop"] = "danger";
                } else {
                    $ten_lop = (string) $lop["ten_lop"];

                    // Kiểm tra ràng buộc 1: Có học sinh nào thuộc lớp này không?
                    $stmt_hs = $conn->prepare("SELECT COUNT(*) FROM nguoi_dung WHERE lop_hoc_id = :id AND vai_tro = 'hocsinh'");
                    $stmt_hs->execute(["id" => $lop_hoc_id]);
                    $so_hoc_sinh = (int) $stmt_hs->fetchColumn();

                    // Kiểm tra ràng buộc 2: Có kỳ thi nào được gán cho lớp này không?
                    $stmt_kt = $conn->prepare("SELECT COUNT(*) FROM ky_thi WHERE lop_hoc_id = :id");
                    $stmt_kt->execute(["id" => $lop_hoc_id]);
                    $so_ky_thi = (int) $stmt_kt->fetchColumn();

                    if ($so_hoc_sinh > 0 || $so_ky_thi > 0) {
                        $ly_do = [];
                        if ($so_hoc_sinh > 0) {
                            $ly_do[] = "{$so_hoc_sinh} học sinh đang theo học";
                        }
                        if ($so_ky_thi > 0) {
                            $ly_do[] = "{$so_ky_thi} kỳ thi đang được gán";
                        }
                        $chi_tiet = implode(" và ", $ly_do);

                        $_SESSION["thong_bao_lop"] = "Không thể xóa lớp '{$ten_lop}' vì đang có {$chi_tiet}. Để bảo vệ toàn vẹn dữ liệu học tập và thi cử, vui lòng chuyển học sinh sang lớp khác trước khi xóa.";
                        $_SESSION["loai_thong_bao_lop"] = "danger";
                    } else {
                        // Đủ điều kiện xóa an toàn
                        $stmt_del = $conn->prepare("DELETE FROM lop_hoc WHERE id = :id");
                        $stmt_del->execute(["id" => $lop_hoc_id]);

                        $_SESSION["thong_bao_lop"] = "Đã xóa lớp học '{$ten_lop}' thành công.";
                        $_SESSION["loai_thong_bao_lop"] = "success";
                    }
                }
            } catch (PDOException $e) {
                error_log("Error deleting class: " . $e->getMessage());
                $_SESSION["thong_bao_lop"] = "Không thể xóa lớp học lúc này. Lớp có thể đang có dữ liệu ràng buộc trong hệ thống.";
                $_SESSION["loai_thong_bao_lop"] = "danger";
            }
        }
        header("Location: quan_ly_lop_hoc.php");
        exit;
    }
}

// ── BỘ LỌC VÀ TÌM KIẾM (GET) ────────────────────────────────────────────────
$tu_khoa = trim((string) ($_GET["tu_khoa"] ?? ""));
$loc_khoi = trim((string) ($_GET["khoi_lop"] ?? ""));

// ── TRUY VẤN DANH SÁCH LỚP HỌC KÈM SĨ SỐ HỌC SINH VÀ SỐ KỲ THI ─────────────
$sql = "
    SELECT l.id, l.ten_lop, l.khoi_lop, l.nam_hoc,
           (SELECT COUNT(*) FROM nguoi_dung u WHERE u.lop_hoc_id = l.id AND u.vai_tro = 'hocsinh') AS so_hoc_sinh,
           (SELECT COUNT(*) FROM ky_thi k WHERE k.lop_hoc_id = l.id) AS so_ky_thi
    FROM lop_hoc l
    WHERE 1=1
";

$params = [];

if ($tu_khoa !== "") {
    $sql .= " AND (l.ten_lop LIKE :tu_khoa_ten OR l.nam_hoc LIKE :tu_khoa_nam)";
    $params["tu_khoa_ten"] = "%" . $tu_khoa . "%";
    $params["tu_khoa_nam"] = "%" . $tu_khoa . "%";
}

if (in_array($loc_khoi, ["10", "11", "12"], true)) {
    $sql .= " AND l.khoi_lop = :khoi_lop";
    $params["khoi_lop"] = $loc_khoi;
}

$sql .= " ORDER BY l.khoi_lop ASC, l.ten_lop ASC";

$loi_tai_du_lieu = false;
try {
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $danh_sach_lop = $stmt->fetchAll();

    // ── THỐNG KÊ KPIS TỪ CSDL ─────────────────────────────────────────────────
    $tong_so_lop = (int) $conn->query("SELECT COUNT(*) FROM lop_hoc")->fetchColumn();
    $so_lop_10 = (int) $conn->query("SELECT COUNT(*) FROM lop_hoc WHERE khoi_lop = '10'")->fetchColumn();
    $so_lop_11 = (int) $conn->query("SELECT COUNT(*) FROM lop_hoc WHERE khoi_lop = '11'")->fetchColumn();
    $so_lop_12 = (int) $conn->query("SELECT COUNT(*) FROM lop_hoc WHERE khoi_lop = '12'")->fetchColumn();
    $tong_so_hs_co_lop = (int) $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'hocsinh' AND lop_hoc_id IS NOT NULL")->fetchColumn();

    // Lấy số giáo viên đang chờ duyệt cho badge menu
    $so_gv_cho_duyet = (int) $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'giaovien' AND trang_thai_duyet = 'cho_duyet'")->fetchColumn();

    // Lấy danh sách toàn bộ học sinh để hỗ trợ Modal "Xem học sinh theo lớp"
    $stmt_all_hs = $conn->query(
        "SELECT id, ho_ten, ten_dang_nhap, email, lop_hoc_id
         FROM nguoi_dung
         WHERE vai_tro = 'hocsinh' AND lop_hoc_id IS NOT NULL
         ORDER BY ho_ten ASC"
    );
    $all_students = $stmt_all_hs->fetchAll();
    $hoc_sinh_theo_lop = [];
    foreach ($all_students as $hs) {
        $hoc_sinh_theo_lop[(int) $hs["lop_hoc_id"]][] = [
            "id" => (int) $hs["id"],
            "ho_ten" => (string) $hs["ho_ten"],
            "ten_dang_nhap" => (string) $hs["ten_dang_nhap"],
            "email" => (string) ($hs["email"] ?? ""),
        ];
    }
} catch (PDOException $e) {
    error_log("Error loading classes: " . $e->getMessage());
    $loi_tai_du_lieu = true;
    $danh_sach_lop = [];
    $tong_so_lop = 0;
    $so_lop_10 = 0;
    $so_lop_11 = 0;
    $so_lop_12 = 0;
    $tong_so_hs_co_lop = 0;
    $so_gv_cho_duyet = 0;
    $hoc_sinh_theo_lop = [];
}

$trang_hien_tai = "quan_ly_lop_hoc.php";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quản lý Lớp học | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <link rel="stylesheet" href="../tai_nguyen/css/_admin_header.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }        
        .stat-card-kpi {
            border: 1px solid #e7edf6;
            border-radius: 12px;
            background: #fff;
            padding: 16px;
            box-shadow: 0 2px 8px rgba(22, 53, 98, .03);
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 100%;
        }
        .stat-card-kpi .kpi-num {
            font-size: 24px;
            font-weight: 800;
            color: #102858;
            line-height: 1.1;
        }
        .stat-card-kpi .kpi-label {
            font-size: 12px;
            font-weight: 600;
            color: #687b9d;
            text-transform: uppercase;
            letter-spacing: .3px;
        }
        .stat-card-kpi .kpi-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            display: grid;
            place-items: center;
            font-size: 20px;
        }

        .filter-card {
            border: 1px solid #e7edf6;
            border-radius: 12px;
            background: #fff;
            padding: 18px;
            margin-bottom: 20px;
            box-shadow: 0 3px 12px rgba(22, 53, 98, .03);
        }

        .table-custom-card {
            border: 1px solid #e7edf6;
            border-radius: 12px;
            background: #fff;
            box-shadow: 0 4px 14px rgba(22, 53, 98, .04);
            overflow: hidden;
        }

        .class-code-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 10px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            background: #eef6ff;
            color: #0878f9;
            border: 1px solid #cce3fd;
        }

        .grade-pill-10 {
            background: #e0f2fe;
            color: #0284c7;
            border: 1px solid #bae6fd;
        }
        .grade-pill-11 {
            background: #ecfdf5;
            color: #059669;
            border: 1px solid #a7f3d0;
        }
        .grade-pill-12 {
            background: #fff7ed;
            color: #ea580c;
            border: 1px solid #ffedd5;
        }
    </style>
</head>
<body>
    <?php require __DIR__ . "/_header_admin.php"; ?>

    <!-- NỘI DUNG CHÍNH -->
    <main class="container page-container py-4">
        <!-- TIÊU ĐỀ TRANG VÀ THAO TÁC CHÍNH -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb small mb-1">
                        <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Bảng điều khiển</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Quản lý lớp học</li>
                    </ol>
                </nav>
                <h1 class="h5 fw-bold text-navy mb-0">
                    <i class="bi bi-diagram-3-fill me-2 text-primary" aria-hidden="true"></i>QUẢN LÝ LỚP HỌC THPT
                </h1>
                <p class="text-secondary small mb-0 mt-1">
                    Quản lý danh sách lớp học Khối 10, 11, 12, theo dõi sĩ số học sinh và phân bổ kỳ thi trực tuyến.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#modalThemLopHoc">
                    <i class="bi bi-plus-circle-fill me-1" aria-hidden="true"></i>Thêm lớp học mới
                </button>
                <a href="quan_ly_hoc_sinh.php" class="btn btn-outline-primary btn-sm fw-semibold">
                    <i class="bi bi-people me-1" aria-hidden="true"></i>Quản lý phân lớp học sinh
                </a>
            </div>
        </div>

        <!-- THÔNG BÁO FLASH -->
        <?php if ($thong_bao !== ""): ?>
            <div class="alert alert-<?= $escape($loai_thong_bao) ?> alert-dismissible fade show small shadow-sm" role="status">
                <i class="bi <?= $loai_thong_bao === "success" ? "bi-check-circle-fill" : "bi-exclamation-triangle-fill" ?> me-2" aria-hidden="true"></i>
                <?= $escape($thong_bao) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
            </div>
        <?php endif; ?>
        <?php if ($loi_tai_du_lieu): ?>
            <div class="alert alert-danger small shadow-sm" role="alert">
                Không thể tải dữ liệu lớp học lúc này. Vui lòng thử lại sau.
            </div>
        <?php endif; ?>

        <!-- 4 Ô THỐNG KÊ KPIS -->
        <section aria-labelledby="kpiHeading" class="mb-4">
            <h2 id="kpiHeading" class="visually-hidden">Thống kê lớp học</h2>
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <div class="stat-card-kpi">
                        <div>
                            <div class="kpi-label">Tổng số lớp</div>
                            <div class="kpi-num"><?= number_format($tong_so_lop, 0, ",", ".") ?></div>
                        </div>
                        <div class="kpi-icon bg-primary-subtle text-primary">
                            <i class="bi bi-diagram-3-fill" aria-hidden="true"></i>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stat-card-kpi">
                        <div>
                            <div class="kpi-label">Khối 10</div>
                            <div class="kpi-num text-info"><?= number_format($so_lop_10, 0, ",", ".") ?></div>
                        </div>
                        <div class="kpi-icon bg-info-subtle text-info">
                            <i class="bi bi-1-circle-fill" aria-hidden="true"></i>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stat-card-kpi">
                        <div>
                            <div class="kpi-label">Khối 11</div>
                            <div class="kpi-num text-success"><?= number_format($so_lop_11, 0, ",", ".") ?></div>
                        </div>
                        <div class="kpi-icon bg-success-subtle text-success">
                            <i class="bi bi-2-circle-fill" aria-hidden="true"></i>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stat-card-kpi">
                        <div>
                            <div class="kpi-label">Khối 12</div>
                            <div class="kpi-num text-warning"><?= number_format($so_lop_12, 0, ",", ".") ?></div>
                        </div>
                        <div class="kpi-icon bg-warning-subtle text-warning">
                            <i class="bi bi-3-circle-fill" aria-hidden="true"></i>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- THANH TÌM KIẾM VÀ BỘ LỌC -->
        <section class="filter-card" aria-label="Bộ lọc và tìm kiếm lớp học">
            <form method="GET" action="quan_ly_lop_hoc.php" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label for="tu_khoa" class="form-label small fw-semibold text-secondary mb-1">
                        <i class="bi bi-search me-1"></i>Tìm kiếm theo tên lớp / năm học
                    </label>
                    <input type="text" class="form-control form-control-sm" id="tu_khoa" name="tu_khoa"
                           placeholder="Ví dụ: 10A1, 11A2, 2026-2027..." value="<?= $escape($tu_khoa) ?>">
                </div>

                <div class="col-12 col-sm-6 col-md-4">
                    <label for="khoi_lop" class="form-label small fw-semibold text-secondary mb-1">
                        <i class="bi bi-funnel me-1"></i>Lọc theo khối lớp
                    </label>
                    <select class="form-select form-select-sm" id="khoi_lop" name="khoi_lop">
                        <option value="">-- Tất cả các khối (10, 11, 12) --</option>
                        <option value="10" <?= $loc_khoi === "10" ? "selected" : "" ?>>Khối 10 (Lớp 10)</option>
                        <option value="11" <?= $loc_khoi === "11" ? "selected" : "" ?>>Khối 11 (Lớp 11)</option>
                        <option value="12" <?= $loc_khoi === "12" ? "selected" : "" ?>>Khối 12 (Lớp 12)</option>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                        <i class="bi bi-filter me-1"></i>Lọc
                    </button>
                    <?php if ($tu_khoa !== "" || $loc_khoi !== ""): ?>
                        <a href="quan_ly_lop_hoc.php" class="btn btn-outline-secondary btn-sm" title="Xóa bộ lọc">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <!-- BẢNG DANH SÁCH LỚP HỌC -->
        <section class="table-custom-card" aria-labelledby="classListHeading">
            <div class="d-flex flex-wrap align-items-center justify-content-between p-3 border-bottom bg-light">
                <h2 id="classListHeading" class="h6 fw-bold mb-0 text-navy">
                    <i class="bi bi-card-list me-1 text-primary"></i>DANH SÁCH LỚP HỌC
                    <span class="badge text-bg-primary rounded-pill ms-2"><?= count($danh_sach_lop) ?></span>
                </h2>
                <div class="text-secondary small">
                    Dữ liệu thực tế từ MySQL · Tổng cộng <strong><?= $tong_so_hs_co_lop ?></strong> học sinh đã được phân lớp
                </div>
            </div>

            <?php if ($loi_tai_du_lieu): ?>
                <div class="text-center py-5 text-secondary">
                    <i class="bi bi-exclamation-triangle d-block fs-1 text-danger mb-2" aria-hidden="true"></i>
                    <p class="mb-0">Dữ liệu lớp học tạm thời không khả dụng.</p>
                </div>
            <?php elseif (empty($danh_sach_lop)): ?>
                <div class="text-center py-5 text-secondary">
                    <i class="bi bi-diagram-3 d-block fs-1 text-muted mb-2" aria-hidden="true"></i>
                    <p class="mb-0">Không tìm thấy lớp học nào phù hợp với điều kiện tìm kiếm.</p>
                    <small>Vui lòng thử điều chỉnh lại bộ lọc hoặc từ khóa.</small>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-secondary">
                            <tr>
                                <th scope="col" style="width: 45px;" class="text-center">STT</th>
                                <th scope="col" style="min-width: 150px;">Tên lớp</th>
                                <th scope="col" style="min-width: 120px;" class="text-center">Khối lớp</th>
                                <th scope="col" style="min-width: 130px;" class="text-center">Năm học</th>
                                <th scope="col" style="min-width: 150px;" class="text-center">Sĩ số học sinh</th>
                                <th scope="col" style="min-width: 140px;" class="text-center">Kỳ thi áp dụng</th>
                                <th scope="col" style="min-width: 180px;" class="text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($danh_sach_lop as $index => $lop): ?>
                                <?php
                                $lop_id = (int) $lop["id"];
                                $ten_lop = (string) $lop["ten_lop"];
                                $khoi = (string) $lop["khoi_lop"];
                                $nam = (string) $lop["nam_hoc"];
                                $so_hs = (int) $lop["so_hoc_sinh"];
                                $so_kt = (int) $lop["so_ky_thi"];
                                $grade_pill_class = "grade-pill-" . $khoi;
                                ?>
                                <tr>
                                    <td class="text-center text-secondary small"><?= $index + 1 ?></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="class-code-badge">
                                                <i class="bi bi-mortarboard-fill me-1"></i><?= $escape($ten_lop) ?>
                                            </span>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge rounded-pill px-3 py-1 fw-bold <?= $grade_pill_class ?>">
                                            Khối <?= $escape($khoi) ?>
                                        </span>
                                    </td>
                                    <td class="text-center text-secondary small fw-medium">
                                        <?= $escape($nam) ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($so_hs > 0): ?>
                                            <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 fw-semibold btn-xem-hs"
                                                    title="Xem danh sách học sinh lớp <?= $escape($ten_lop) ?>"
                                                    data-bs-toggle="modal" data-bs-target="#modalXemHocSinh"
                                                    data-id="<?= $lop_id ?>"
                                                    data-tenlop="<?= $escape($ten_lop) ?>"
                                                    data-khoi="<?= $escape($khoi) ?>">
                                                <i class="bi bi-people-fill me-1"></i><strong><?= $so_hs ?></strong> học sinh
                                            </button>
                                        <?php else: ?>
                                            <span class="badge bg-light text-secondary border small">
                                                0 học sinh
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($so_kt > 0): ?>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle small">
                                                <i class="bi bi-journal-check me-1"></i><strong><?= $so_kt ?></strong> kỳ thi
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-light text-muted border small">
                                                0 kỳ thi
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm" role="group" aria-label="Thao tác lớp học">
                                            <!-- Nút Xem học sinh -->
                                            <button type="button" class="btn btn-outline-info btn-xem-hs"
                                                    title="Xem danh sách học sinh của lớp"
                                                    data-bs-toggle="modal" data-bs-target="#modalXemHocSinh"
                                                    data-id="<?= $lop_id ?>"
                                                    data-tenlop="<?= $escape($ten_lop) ?>"
                                                    data-khoi="<?= $escape($khoi) ?>">
                                                <i class="bi bi-people-fill"></i>
                                            </button>
                                            <!-- Nút Sửa lớp học -->
                                            <button type="button" class="btn btn-outline-primary btn-sua-lop"
                                                    title="Chỉnh sửa thông tin lớp học"
                                                    data-bs-toggle="modal" data-bs-target="#modalSuaLopHoc"
                                                    data-id="<?= $lop_id ?>"
                                                    data-tenlop="<?= $escape($ten_lop) ?>"
                                                    data-khoi="<?= $escape($khoi) ?>"
                                                    data-namhoc="<?= $escape($nam) ?>"
                                                    data-sohs="<?= $so_hs ?>"
                                                    data-sokt="<?= $so_kt ?>">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                            <!-- Nút Xóa lớp học -->
                                            <?php if ($so_hs > 0 || $so_kt > 0): ?>
                                                <button type="button" class="btn btn-outline-secondary btn-xoa-co-rang-buoc"
                                                        title="Không thể xóa: Lớp đang có dữ liệu liên kết"
                                                        data-bs-toggle="modal" data-bs-target="#modalCanhBaoXoa"
                                                        data-tenlop="<?= $escape($ten_lop) ?>"
                                                        data-sohs="<?= $so_hs ?>"
                                                        data-sokt="<?= $so_kt ?>">
                                                    <i class="bi bi-trash3 text-muted"></i>
                                                </button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-outline-danger btn-xoa-lop"
                                                        title="Xóa lớp học"
                                                        data-bs-toggle="modal" data-bs-target="#modalXacNhanXoa"
                                                        data-id="<?= $lop_id ?>"
                                                        data-tenlop="<?= $escape($ten_lop) ?>"
                                                        data-khoi="<?= $escape($khoi) ?>"
                                                        data-namhoc="<?= $escape($nam) ?>">
                                                    <i class="bi bi-trash3"></i>
                                                </button>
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

        <!-- LƯU Ý VỀ TOÀN VẸN RÀNG BUỘC CSDL -->
        <div class="mt-4 p-3 bg-white border rounded-3 small text-secondary">
            <div class="d-flex align-items-start gap-2">
                <i class="bi bi-shield-check text-primary fs-5 mt-n1" aria-hidden="true"></i>
                <div>
                    <strong class="text-navy">Nguyên tắc bảo vệ dữ liệu lớp học và kỳ thi:</strong>
                    Hệ thống áp dụng ràng buộc khóa ngoại (Foreign Key) chặt chẽ giữa bảng <code>lop_hoc</code> với <code>nguoi_dung</code> (học sinh) và <code>ky_thi</code>. Chỉ những lớp học chưa có học sinh và chưa được gán kỳ thi nào mới được phép xóa. Nếu lớp đã có học sinh, vui lòng chuyển lớp cho học sinh tại trang <a href="quan_ly_hoc_sinh.php" class="text-primary fw-semibold">Quản lý học sinh</a> trước khi tiến hành xóa lớp.
                </div>
            </div>
        </div>
    </main>

    <!-- MODAL 1: THÊM LỚP HỌC MỚI -->
    <div class="modal fade" id="modalThemLopHoc" tabindex="-1" aria-labelledby="modalThemLopHocTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="quan_ly_lop_hoc.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="them">

                    <div class="modal-header bg-light">
                        <h2 class="modal-title h6 fw-bold mb-0 text-navy" id="modalThemLopHocTitle">
                            <i class="bi bi-plus-circle-fill me-1 text-primary"></i>THÊM LỚP HỌC MỚI
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="them_ten_lop" class="form-label small fw-semibold">Tên lớp học <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="them_ten_lop" name="ten_lop" required maxlength="50" placeholder="Ví dụ: 10A4, 11A5, 12A6">
                            <small class="text-secondary">Tên lớp phải là duy nhất trong toàn hệ thống.</small>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-12 col-md-6">
                                <label for="them_khoi_lop" class="form-label small fw-semibold">Khối lớp <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" id="them_khoi_lop" name="khoi_lop" required>
                                    <option value="10" selected>Khối 10 (Lớp 10)</option>
                                    <option value="11">Khối 11 (Lớp 11)</option>
                                    <option value="12">Khối 12 (Lớp 12)</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="them_nam_hoc" class="form-label small fw-semibold">Năm học <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="them_nam_hoc" name="nam_hoc" required maxlength="20" value="2026-2027">
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-primary btn-sm fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>Lưu lớp học
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL 2: CHỈNH SỬA LỚP HỌC -->
    <div class="modal fade" id="modalSuaLopHoc" tabindex="-1" aria-labelledby="modalSuaLopHocTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="quan_ly_lop_hoc.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="sua">
                    <input type="hidden" name="lop_hoc_id" id="sua_lop_hoc_id" value="">

                    <div class="modal-header bg-light">
                        <h2 class="modal-title h6 fw-bold mb-0 text-navy" id="modalSuaLopHocTitle">
                            <i class="bi bi-pencil-square me-1 text-primary"></i>CHỈNH SỬA LỚP HỌC
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <div id="sua_alert_rang_buoc" class="alert alert-info py-2 px-3 small d-none" role="note">
                            <i class="bi bi-info-circle-fill me-1"></i>Lớp học này đang có <strong id="sua_text_sohs">0</strong> học sinh và <strong id="sua_text_sokt">0</strong> kỳ thi liên kết.
                        </div>

                        <div class="mb-3">
                            <label for="sua_ten_lop" class="form-label small fw-semibold">Tên lớp học <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="sua_ten_lop" name="ten_lop" required maxlength="50">
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-12 col-md-6">
                                <label for="sua_khoi_lop" class="form-label small fw-semibold">Khối lớp <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" id="sua_khoi_lop" name="khoi_lop" required>
                                    <option value="10">Khối 10 (Lớp 10)</option>
                                    <option value="11">Khối 11 (Lớp 11)</option>
                                    <option value="12">Khối 12 (Lớp 12)</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="sua_nam_hoc" class="form-label small fw-semibold">Năm học <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="sua_nam_hoc" name="nam_hoc" required maxlength="20">
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-primary btn-sm fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>Cập nhật lớp học
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL 3: XEM DANH SÁCH HỌC SINH THUỘC LỚP -->
    <div class="modal fade" id="modalXemHocSinh" tabindex="-1" aria-labelledby="modalXemHocSinhTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-light">
                    <h2 class="modal-title h6 fw-bold mb-0 text-navy" id="modalXemHocSinhTitle">
                        <i class="bi bi-people-fill me-1 text-primary"></i>DANH SÁCH HỌC SINH: <span id="xem_ten_lop" class="text-primary">—</span>
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body p-0">
                    <div id="xem_loading" class="text-center py-4 text-secondary d-none">
                        <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                        Đang tải danh sách học sinh...
                    </div>
                    <div id="xem_khong_co_hs" class="text-center py-5 text-secondary d-none">
                        <i class="bi bi-person-x fs-1 text-muted d-block mb-2"></i>
                        <p class="mb-1">Lớp học này hiện chưa có học sinh nào được xếp vào.</p>
                        <small>Bạn có thể phân lớp cho học sinh trong trang Quản lý học sinh.</small>
                    </div>
                    <div id="xem_co_hs" class="table-responsive d-none">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small text-secondary">
                                <tr>
                                    <th style="width: 45px;" class="text-center">STT</th>
                                    <th>Họ và tên học sinh</th>
                                    <th>Tên đăng nhập</th>
                                    <th>Email</th>
                                </tr>
                            </thead>
                            <tbody id="xem_tbody_hs"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-light justify-content-between">
                    <div class="small text-secondary">
                        Sĩ số: <strong id="xem_tong_hs" class="text-navy">0</strong> học sinh
                    </div>
                    <div class="d-flex gap-2">
                        <a href="quan_ly_hoc_sinh.php" id="xem_btn_chuyen_trang" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-arrow-right-circle me-1"></i>Quản lý &amp; Phân lớp học sinh
                        </a>
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL 4: XÁC NHẬN XÓA LỚP HỌC (AN TOÀN) -->
    <div class="modal fade" id="modalXacNhanXoa" tabindex="-1" aria-labelledby="modalXacNhanXoaTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="quan_ly_lop_hoc.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="xoa">
                    <input type="hidden" name="lop_hoc_id" id="xoa_lop_hoc_id" value="">

                    <div class="modal-header bg-danger-subtle text-danger">
                        <h2 class="modal-title h6 fw-bold mb-0" id="modalXacNhanXoaTitle">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>XÁC NHẬN XÓA LỚP HỌC
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <p class="mb-2">Bạn có chắc chắn muốn xóa lớp học <strong id="xoa_text_tenlop" class="text-danger">—</strong> (Khối <span id="xoa_text_khoi">—</span> · Năm học <span id="xoa_text_namhoc">—</span>) không?</p>
                        <div class="alert alert-light border small text-secondary mb-0">
                            <i class="bi bi-check-circle-fill text-success me-1"></i>Lớp học này hiện không có học sinh và không có kỳ thi nào liên kết. Việc xóa diễn ra an toàn và không ảnh hưởng đến dữ liệu khác.
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-danger btn-sm fw-semibold">
                            <i class="bi bi-trash3 me-1"></i>Xác nhận xóa lớp
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL 5: CẢNH BÁO KHÔNG ĐƯỢC PHÉP XÓA VÌ CÓ RÀNG BUỘC DỮ LIỆU -->
    <div class="modal fade" id="modalCanhBaoXoa" tabindex="-1" aria-labelledby="modalCanhBaoXoaTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-warning-subtle text-warning-emphasis">
                    <h2 class="modal-title h6 fw-bold mb-0" id="modalCanhBaoXoaTitle">
                        <i class="bi bi-shield-lock-fill me-1"></i>KHÔNG THỂ XÓA LỚP HỌC NÀY
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">
                        Lớp học <strong id="cb_text_tenlop" class="text-primary">—</strong> hiện đang chứa dữ liệu liên kết:
                    </p>
                    <ul class="small mb-3">
                        <li>Số lượng học sinh: <strong id="cb_text_sohs" class="text-danger">0</strong> học sinh</li>
                        <li>Số lượng kỳ thi áp dụng: <strong id="cb_text_sokt" class="text-danger">0</strong> kỳ thi</li>
                    </ul>
                    <div class="alert alert-warning small mb-0">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        Để đảm bảo tính toàn vẹn cơ sở dữ liệu và bảo vệ lịch sử bài thi của học sinh, Quản trị viên không được phép xóa lớp này. Bạn cần chuyển học sinh sang lớp khác trước nếu muốn xóa.
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <a href="quan_ly_hoc_sinh.php" class="btn btn-primary btn-sm fw-semibold">
                        <i class="bi bi-arrow-right-circle me-1"></i>Đến Quản lý học sinh để chuyển lớp
                    </a>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đã hiểu</button>
                </div>
            </div>
        </div>
    </div>

    <!-- FOOTER HỆ THỐNG -->
    <footer class="site-footer mt-5">
        <div class="container page-container footer-content">
            <a class="brand-lockup footer-brand" href="index.php">
                <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy">
                    <strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong>
                    <small>TRƯỜNG TRUNG HỌC PHỔ THÔNG</small>
                </span>
            </a>
            <p class="mb-0">Khu vực quản trị hệ thống thi trắc nghiệm trực tuyến THPT.</p>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>

    <!-- DỮ LIỆU HỌC SINH THEO LỚP ĐƯỢC CHUẨN BỊ CHO JAVASCRIPT -->
    <script>
        const HOC_SINH_THEO_LOP = <?= json_encode($hoc_sinh_theo_lop, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // 1. Điền dữ liệu vào Modal Sửa lớp học
            document.querySelectorAll('.btn-sua-lop').forEach(function (button) {
                button.addEventListener('click', function () {
                    const id = this.getAttribute('data-id');
                    const tenlop = this.getAttribute('data-tenlop');
                    const khoi = this.getAttribute('data-khoi');
                    const namhoc = this.getAttribute('data-namhoc');
                    const sohs = parseInt(this.getAttribute('data-sohs') || '0', 10);
                    const sokt = parseInt(this.getAttribute('data-sokt') || '0', 10);

                    document.getElementById('sua_lop_hoc_id').value = id;
                    document.getElementById('sua_ten_lop').value = tenlop;
                    document.getElementById('sua_khoi_lop').value = khoi;
                    document.getElementById('sua_nam_hoc').value = namhoc;

                    const alertRangBuoc = document.getElementById('sua_alert_rang_buoc');
                    if (sohs > 0 || sokt > 0) {
                        document.getElementById('sua_text_sohs').textContent = sohs;
                        document.getElementById('sua_text_sokt').textContent = sokt;
                        alertRangBuoc.classList.remove('d-none');
                    } else {
                        alertRangBuoc.classList.add('d-none');
                    }
                });
            });

            // 2. Điền dữ liệu vào Modal Xem học sinh
            document.querySelectorAll('.btn-xem-hs').forEach(function (button) {
                button.addEventListener('click', function () {
                    const id = parseInt(this.getAttribute('data-id'), 10);
                    const tenlop = this.getAttribute('data-tenlop');
                    const khoi = this.getAttribute('data-khoi');

                    document.getElementById('xem_ten_lop').textContent = 'Lớp ' + tenlop + ' (Khối ' + khoi + ')';
                    document.getElementById('xem_btn_chuyen_trang').href = 'quan_ly_hoc_sinh.php?lop_hoc_id=' + id;

                    const dsHocSinh = HOC_SINH_THEO_LOP[id] || [];
                    document.getElementById('xem_tong_hs').textContent = dsHocSinh.length;

                    const divCoHs = document.getElementById('xem_co_hs');
                    const divKhongHs = document.getElementById('xem_khong_co_hs');
                    const tbodyHs = document.getElementById('xem_tbody_hs');
                    tbodyHs.innerHTML = '';

                    if (dsHocSinh.length === 0) {
                        divCoHs.classList.add('d-none');
                        divKhongHs.classList.remove('d-none');
                    } else {
                        divKhongHs.classList.add('d-none');
                        divCoHs.classList.remove('d-none');

                        dsHocSinh.forEach(function (hs, idx) {
                            const tr = document.createElement('tr');
                            tr.innerHTML = `
                                <td class="text-center text-secondary small">${idx + 1}</td>
                                <td>
                                    <div class="fw-bold text-navy">${escapeHtml(hs.ho_ten)}</div>
                                </td>
                                <td class="small text-secondary">${escapeHtml(hs.ten_dang_nhap)}</td>
                                <td class="small text-primary">${hs.email ? escapeHtml(hs.email) : '—'}</td>
                            `;
                            tbodyHs.appendChild(tr);
                        });
                    }
                });
            });

            // 3. Điền dữ liệu vào Modal Xác nhận xóa (khi lớp không có ràng buộc)
            document.querySelectorAll('.btn-xoa-lop').forEach(function (button) {
                button.addEventListener('click', function () {
                    const id = this.getAttribute('data-id');
                    const tenlop = this.getAttribute('data-tenlop');
                    const khoi = this.getAttribute('data-khoi');
                    const namhoc = this.getAttribute('data-namhoc');

                    document.getElementById('xoa_lop_hoc_id').value = id;
                    document.getElementById('xoa_text_tenlop').textContent = 'Lớp ' + tenlop;
                    document.getElementById('xoa_text_khoi').textContent = khoi;
                    document.getElementById('xoa_text_namhoc').textContent = namhoc;
                });
            });

            // 4. Điền dữ liệu vào Modal Cảnh báo không thể xóa (khi lớp có học sinh / kỳ thi)
            document.querySelectorAll('.btn-xoa-co-rang-buoc').forEach(function (button) {
                button.addEventListener('click', function () {
                    const tenlop = this.getAttribute('data-tenlop');
                    const sohs = this.getAttribute('data-sohs');
                    const sokt = this.getAttribute('data-sokt');

                    document.getElementById('cb_text_tenlop').textContent = 'Lớp ' + tenlop;
                    document.getElementById('cb_text_sohs').textContent = sohs;
                    document.getElementById('cb_text_sokt').textContent = sokt;
                });
            });

            function escapeHtml(text) {
                if (!text) return '';
                const map = {
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#039;'
                };
                return String(text).replace(/[&<>"']/g, function (m) { return map[m]; });
            }
        });
    </script>
</body>
</html>
