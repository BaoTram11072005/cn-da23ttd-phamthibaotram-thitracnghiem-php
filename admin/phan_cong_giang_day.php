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
    !isset($_SESSION["csrf_phan_cong_giang_day"])
    || !is_string($_SESSION["csrf_phan_cong_giang_day"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_phan_cong_giang_day"]) !== 1
) {
    $_SESSION["csrf_phan_cong_giang_day"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_phan_cong_giang_day"];

// 3. Flash message helper
$thong_bao = $_SESSION["thong_bao_pc"] ?? "";
$loai_thong_bao = $_SESSION["loai_thong_bao_pc"] ?? "info";
unset($_SESSION["thong_bao_pc"], $_SESSION["loai_thong_bao_pc"]);

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$read_int = static function (array $source, string $key): ?int {
    $val = filter_var($source[$key] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    return $val === false ? null : $val;
};

// 4. XỬ LÝ POST (THÊM / SỬA / XÓA PHÂN CÔNG)
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = trim((string) ($_POST["hanh_dong"] ?? ""));

    if (!is_string($token_gui_len) || !hash_equals($csrf_token, $token_gui_len)) {
        $_SESSION["thong_bao_pc"] = "Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.";
        $_SESSION["loai_thong_bao_pc"] = "danger";
        header("Location: phan_cong_giang_day.php");
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // THAO TÁC 1: THÊM MỚI PHÂN CÔNG
    // ─────────────────────────────────────────────────────────────────────────
    if ($hanh_dong === "them") {
        $lop_hoc_id = $read_int($_POST, "lop_hoc_id");
        $mon_hoc_id = $read_int($_POST, "mon_hoc_id");
        $giao_vien_id = $read_int($_POST, "giao_vien_id");

        if ($lop_hoc_id === null || $mon_hoc_id === null || $giao_vien_id === null) {
            $_SESSION["thong_bao_pc"] = "Vui lòng chọn đầy đủ Lớp học, Môn học và Giáo viên phụ trách.";
            $_SESSION["loai_thong_bao_pc"] = "danger";
        } else {
            try {
                // Kiểm tra lớp học tồn tại
                $stmt_lop = $conn->prepare("SELECT id, ten_lop FROM lop_hoc WHERE id = :id LIMIT 1");
                $stmt_lop->execute(["id" => $lop_hoc_id]);
                $lop = $stmt_lop->fetch();

                // Kiểm tra môn học tồn tại
                $stmt_mon = $conn->prepare("SELECT id, ten_mon FROM mon_hoc WHERE id = :id LIMIT 1");
                $stmt_mon->execute(["id" => $mon_hoc_id]);
                $mon = $stmt_mon->fetch();

                if (!$lop) {
                    $_SESSION["thong_bao_pc"] = "Lớp học được chọn không tồn tại.";
                    $_SESSION["loai_thong_bao_pc"] = "danger";
                } elseif (!$mon) {
                    $_SESSION["thong_bao_pc"] = "Môn học được chọn không tồn tại.";
                    $_SESSION["loai_thong_bao_pc"] = "danger";
                } else {
                    // Kiểm tra giáo viên: vai_tro = 'giaovien', trang_thai_duyet = 'da_duyet', và có trong giao_vien_mon_hoc
                    $stmt_gv = $conn->prepare(
                        "SELECT u.id, u.ho_ten
                         FROM nguoi_dung u
                         INNER JOIN giao_vien_mon_hoc gm ON gm.giao_vien_id = u.id
                         WHERE u.id = :giao_vien_id
                           AND u.vai_tro = 'giaovien'
                           AND u.trang_thai_duyet = 'da_duyet'
                           AND gm.mon_hoc_id = :mon_hoc_id
                         LIMIT 1"
                    );
                    $stmt_gv->execute([
                        "giao_vien_id" => $giao_vien_id,
                        "mon_hoc_id" => $mon_hoc_id,
                    ]);
                    $gv = $stmt_gv->fetch();

                    if (!$gv) {
                        $_SESSION["thong_bao_pc"] = "Giáo viên không hợp lệ: phải có tài khoản giáo viên đã phê duyệt và đã được cấp chuyên môn cho môn học này.";
                        $_SESSION["loai_thong_bao_pc"] = "danger";
                    } else {
                        // Kiểm tra lớp + môn đã được phân công chưa (tránh trùng)
                        $stmt_check = $conn->prepare(
                            "SELECT pc.id, u.ho_ten AS ten_gv_cu
                             FROM phan_cong_giang_day pc
                             INNER JOIN nguoi_dung u ON u.id = pc.giao_vien_id
                             WHERE pc.lop_hoc_id = :lop_hoc_id AND pc.mon_hoc_id = :mon_hoc_id
                             LIMIT 1"
                        );
                        $stmt_check->execute([
                            "lop_hoc_id" => $lop_hoc_id,
                            "mon_hoc_id" => $mon_hoc_id,
                        ]);
                        $da_phan_cong = $stmt_check->fetch();

                        if ($da_phan_cong) {
                            $_SESSION["thong_bao_pc"] = "Môn \"{$mon['ten_mon']}\" tại lớp \"{$lop['ten_lop']}\" đã được phân công cho giáo viên {$da_phan_cong['ten_gv_cu']}. Vui lòng chỉnh sửa nếu muốn đổi giáo viên.";
                            $_SESSION["loai_thong_bao_pc"] = "warning";
                        } else {
                            $stmt_ins = $conn->prepare(
                                "INSERT INTO phan_cong_giang_day (giao_vien_id, lop_hoc_id, mon_hoc_id, ngay_phan_cong)
                                 VALUES (:giao_vien_id, :lop_hoc_id, :mon_hoc_id, NOW())"
                            );
                            $stmt_ins->execute([
                                "giao_vien_id" => $giao_vien_id,
                                "lop_hoc_id" => $lop_hoc_id,
                                "mon_hoc_id" => $mon_hoc_id,
                            ]);

                            $_SESSION["thong_bao_pc"] = "Phân công thành công: Giáo viên \"{$gv['ho_ten']}\" giảng dạy môn \"{$mon['ten_mon']}\" tại lớp \"{$lop['ten_lop']}\".";
                            $_SESSION["loai_thong_bao_pc"] = "success";
                        }
                    }
                }
            } catch (PDOException $e) {
                error_log("Error adding assignment: " . $e->getMessage());
                $_SESSION["thong_bao_pc"] = "Không thể thực hiện phân công lúc này. Chi tiết lỗi đã được ghi nhật ký hệ thống.";
                $_SESSION["loai_thong_bao_pc"] = "danger";
            }
        }
        header("Location: phan_cong_giang_day.php");
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // THAO TÁC 2: CHỈNH SỬA / ĐỔI GIÁO VIÊN
    // ─────────────────────────────────────────────────────────────────────────
    if ($hanh_dong === "sua") {
        $phan_cong_id = $read_int($_POST, "phan_cong_id");
        $giao_vien_moi_id = $read_int($_POST, "giao_vien_id");

        if ($phan_cong_id === null || $giao_vien_moi_id === null) {
            $_SESSION["thong_bao_pc"] = "Thông tin chỉnh sửa phân công không hợp lệ.";
            $_SESSION["loai_thong_bao_pc"] = "danger";
        } else {
            try {
                // Kiểm tra bản ghi phân công hiện tại
                $stmt_pc = $conn->prepare(
                    "SELECT pc.id, pc.lop_hoc_id, pc.mon_hoc_id, l.ten_lop, m.ten_mon
                     FROM phan_cong_giang_day pc
                     INNER JOIN lop_hoc l ON l.id = pc.lop_hoc_id
                     INNER JOIN mon_hoc m ON m.id = pc.mon_hoc_id
                     WHERE pc.id = :id
                     LIMIT 1"
                );
                $stmt_pc->execute(["id" => $phan_cong_id]);
                $pc_hien_tai = $stmt_pc->fetch();

                if (!$pc_hien_tai) {
                    $_SESSION["thong_bao_pc"] = "Bản ghi phân công không tồn tại hoặc đã bị xóa trước đó.";
                    $_SESSION["loai_thong_bao_pc"] = "danger";
                } else {
                    // Kiểm tra giáo viên mới có hợp lệ với môn học của bản ghi này không
                    $stmt_gv = $conn->prepare(
                        "SELECT u.id, u.ho_ten
                         FROM nguoi_dung u
                         INNER JOIN giao_vien_mon_hoc gm ON gm.giao_vien_id = u.id
                         WHERE u.id = :giao_vien_id
                           AND u.vai_tro = 'giaovien'
                           AND u.trang_thai_duyet = 'da_duyet'
                           AND gm.mon_hoc_id = :mon_hoc_id
                         LIMIT 1"
                    );
                    $stmt_gv->execute([
                        "giao_vien_id" => $giao_vien_moi_id,
                        "mon_hoc_id" => $pc_hien_tai["mon_hoc_id"],
                    ]);
                    $gv_moi = $stmt_gv->fetch();

                    if (!$gv_moi) {
                        $_SESSION["thong_bao_pc"] = "Giáo viên mới không hợp lệ: phải có tài khoản giáo viên đã phê duyệt và phụ trách chuyên môn môn {$pc_hien_tai['ten_mon']}.";
                        $_SESSION["loai_thong_bao_pc"] = "danger";
                    } else {
                        $stmt_up = $conn->prepare(
                            "UPDATE phan_cong_giang_day
                             SET giao_vien_id = :giao_vien_id, ngay_phan_cong = NOW()
                             WHERE id = :id"
                        );
                        $stmt_up->execute([
                            "giao_vien_id" => $giao_vien_moi_id,
                            "id" => $phan_cong_id,
                        ]);

                        $_SESSION["thong_bao_pc"] = "Cập nhật thành công: Đã chuyển giáo viên phụ trách môn \"{$pc_hien_tai['ten_mon']}\" tại lớp \"{$pc_hien_tai['ten_lop']}\" sang thầy/cô \"{$gv_moi['ho_ten']}\".";
                        $_SESSION["loai_thong_bao_pc"] = "success";
                    }
                }
            } catch (PDOException $e) {
                error_log("Error updating assignment: " . $e->getMessage());
                $_SESSION["thong_bao_pc"] = "Không thể cập nhật phân công lúc này. Chi tiết lỗi đã được ghi nhật ký hệ thống.";
                $_SESSION["loai_thong_bao_pc"] = "danger";
            }
        }
        header("Location: phan_cong_giang_day.php");
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // THAO TÁC 3: XÓA PHÂN CÔNG GIẢNG DẠY
    // ─────────────────────────────────────────────────────────────────────────
    if ($hanh_dong === "xoa") {
        $phan_cong_id = $read_int($_POST, "phan_cong_id");

        if ($phan_cong_id === null) {
            $_SESSION["thong_bao_pc"] = "Mã phân công cần xóa không hợp lệ.";
            $_SESSION["loai_thong_bao_pc"] = "danger";
        } else {
            try {
                $stmt_pc = $conn->prepare(
                    "SELECT pc.id, l.ten_lop, m.ten_mon, u.ho_ten
                     FROM phan_cong_giang_day pc
                     INNER JOIN lop_hoc l ON l.id = pc.lop_hoc_id
                     INNER JOIN mon_hoc m ON m.id = pc.mon_hoc_id
                     INNER JOIN nguoi_dung u ON u.id = pc.giao_vien_id
                     WHERE pc.id = :id
                     LIMIT 1"
                );
                $stmt_pc->execute(["id" => $phan_cong_id]);
                $pc_info = $stmt_pc->fetch();

                if (!$pc_info) {
                    $_SESSION["thong_bao_pc"] = "Bản ghi phân công không tồn tại hoặc đã được xóa.";
                    $_SESSION["loai_thong_bao_pc"] = "warning";
                } else {
                    $stmt_del = $conn->prepare("DELETE FROM phan_cong_giang_day WHERE id = :id");
                    $stmt_del->execute(["id" => $phan_cong_id]);

                    $_SESSION["thong_bao_pc"] = "Đã hủy phân công giáo viên \"{$pc_info['ho_ten']}\" giảng dạy môn \"{$pc_info['ten_mon']}\" tại lớp \"{$pc_info['ten_lop']}\".";
                    $_SESSION["loai_thong_bao_pc"] = "success";
                }
            } catch (PDOException $e) {
                error_log("Error deleting assignment: " . $e->getMessage());
                $_SESSION["thong_bao_pc"] = "Không thể hủy phân công lúc này. Vui lòng thử lại sau.";
                $_SESSION["loai_thong_bao_pc"] = "danger";
            }
        }
        header("Location: phan_cong_giang_day.php");
        exit;
    }
}

// 5. BỘ LỌC VÀ TRUY VẤN (GET)
$loc_khoi = trim((string) ($_GET["khoi_lop"] ?? ""));
$loc_lop_id = $read_int($_GET, "lop_hoc_id");
$loc_mon_id = $read_int($_GET, "mon_hoc_id");
$loc_gv_id = $read_int($_GET, "giao_vien_id");
$tu_khoa = trim((string) ($_GET["tu_khoa"] ?? ""));

$loi_tai_du_lieu = false;
$danh_sach_phan_cong = [];
$danh_sach_lop = [];
$danh_sach_mon = [];
$danh_sach_gv = [];
$gv_theo_mon = [];

try {
    // 5.1. Danh mục Lớp học để phục vụ form và lọc
    $stmt_lop = $conn->query(
        "SELECT id, ten_lop, khoi_lop, nam_hoc
         FROM lop_hoc
         ORDER BY CAST(khoi_lop AS UNSIGNED) ASC, ten_lop ASC"
    );
    $danh_sach_lop = $stmt_lop->fetchAll();

    // 5.2. Danh mục Môn học
    $stmt_mon = $conn->query("SELECT id, ma_mon, ten_mon FROM mon_hoc ORDER BY ten_mon ASC");
    $danh_sach_mon = $stmt_mon->fetchAll();

    // 5.3. Danh sách Giáo viên đã phê duyệt
    $stmt_gv = $conn->query(
        "SELECT id, ho_ten, email
         FROM nguoi_dung
         WHERE vai_tro = 'giaovien' AND trang_thai_duyet = 'da_duyet'
         ORDER BY ho_ten ASC"
    );
    $danh_sach_gv = $stmt_gv->fetchAll();

    // 5.4. Bản đồ Giáo viên theo Môn học (hỗ trợ dropdown lọc động theo chuyên môn)
    $stmt_map = $conn->query(
        "SELECT gm.mon_hoc_id, u.id AS giao_vien_id, u.ho_ten, u.email
         FROM giao_vien_mon_hoc gm
         INNER JOIN nguoi_dung u ON u.id = gm.giao_vien_id
         WHERE u.vai_tro = 'giaovien' AND u.trang_thai_duyet = 'da_duyet'
         ORDER BY u.ho_ten ASC"
    );
    while ($row = $stmt_map->fetch()) {
        $gv_theo_mon[(int) $row["mon_hoc_id"]][] = [
            "id" => (int) $row["giao_vien_id"],
            "ho_ten" => (string) $row["ho_ten"],
            "email" => (string) ($row["email"] ?? ""),
        ];
    }

    // 5.5. Số lượng giáo viên chờ duyệt (hiển thị badge header)
    $so_gv_cho_duyet = (int) $conn->query(
        "SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'giaovien' AND trang_thai_duyet = 'cho_duyet'"
    )->fetchColumn();

    // 5.6. Thống kê nhanh KPIs
    $tong_so_pc = (int) $conn->query("SELECT COUNT(*) FROM phan_cong_giang_day")->fetchColumn();
    $so_lop_co_gv = (int) $conn->query("SELECT COUNT(DISTINCT lop_hoc_id) FROM phan_cong_giang_day")->fetchColumn();
    $so_gv_dung_lop = (int) $conn->query("SELECT COUNT(DISTINCT giao_vien_id) FROM phan_cong_giang_day")->fetchColumn();
    $so_mon_giang_day = (int) $conn->query("SELECT COUNT(DISTINCT mon_hoc_id) FROM phan_cong_giang_day")->fetchColumn();

    // 5.7. Xây dựng câu truy vấn danh sách phân công kèm bộ lọc
    $sql = "
        SELECT pc.id, pc.ngay_phan_cong,
               l.id AS lop_id, l.ten_lop, l.khoi_lop, l.nam_hoc,
               m.id AS mon_id, m.ma_mon, m.ten_mon,
               u.id AS gv_id, u.ho_ten AS ten_giao_vien, u.email AS email_giao_vien
        FROM phan_cong_giang_day pc
        INNER JOIN lop_hoc l ON l.id = pc.lop_hoc_id
        INNER JOIN mon_hoc m ON m.id = pc.mon_hoc_id
        INNER JOIN nguoi_dung u ON u.id = pc.giao_vien_id
        WHERE 1=1
    ";
    $params = [];

    if (in_array($loc_khoi, ["10", "11", "12"], true)) {
        $sql .= " AND l.khoi_lop = :khoi_lop";
        $params["khoi_lop"] = $loc_khoi;
    }

    if ($loc_lop_id !== null) {
        $sql .= " AND l.id = :lop_hoc_id";
        $params["lop_hoc_id"] = $loc_lop_id;
    }

    if ($loc_mon_id !== null) {
        $sql .= " AND m.id = :mon_hoc_id";
        $params["mon_hoc_id"] = $loc_mon_id;
    }

    if ($loc_gv_id !== null) {
        $sql .= " AND u.id = :giao_vien_id";
        $params["giao_vien_id"] = $loc_gv_id;
    }

    if ($tu_khoa !== "") {
        $sql .= " AND (u.ho_ten LIKE :tk1 OR l.ten_lop LIKE :tk2 OR m.ten_mon LIKE :tk3 OR m.ma_mon LIKE :tk4)";
        $gia_tri_tu_khoa = "%" . $tu_khoa . "%";
        $params["tk1"] = $gia_tri_tu_khoa;
        $params["tk2"] = $gia_tri_tu_khoa;
        $params["tk3"] = $gia_tri_tu_khoa;
        $params["tk4"] = $gia_tri_tu_khoa;
    }

    $sql .= " ORDER BY CAST(l.khoi_lop AS UNSIGNED) ASC, l.ten_lop ASC, m.ten_mon ASC";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $danh_sach_phan_cong = $stmt->fetchAll();

} catch (PDOException $e) {
    error_log("Error loading assignments: " . $e->getMessage());
    $loi_tai_du_lieu = true;
    $tong_so_pc = 0;
    $so_lop_co_gv = 0;
    $so_gv_dung_lop = 0;
    $so_mon_giang_day = 0;
    $so_gv_cho_duyet = 0;
}

$trang_hien_tai = "phan_cong_giang_day.php";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Phân công giảng dạy | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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
        .table-custom-card .table th, .table-custom-card .table td { padding: 11px 14px; vertical-align: middle; }
        .badge-grade { font-size: 11px; font-weight: 700; padding: 4px 8px; border-radius: 6px; }
        .badge-grade-10 { background-color: #e0f2fe; color: #0369a1; }
        .badge-grade-11 { background-color: #fef3c7; color: #92400e; }
        .badge-grade-12 { background-color: #fce7f3; color: #9d174d; }
        .subject-badge { display: inline-flex; align-items: center; padding: 3px 8px; border-radius: 6px; background: #eef2ff; color: #4338ca; font-weight: 600; font-size: 12px; }
        .stat-card { border: 0; border-radius: 12px; box-shadow: 0 4px 12px rgba(22, 53, 98, .04); transition: transform .15s ease; }
        .stat-card:hover { transform: translateY(-2px); }
    </style>
</head>
<body>
    <?php require __DIR__ . "/_header_admin.php"; ?>

    <main class="container page-container py-4">
        <!-- TIÊU ĐỀ TRANG VÀ NÚT TÁC VỤ -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb small mb-1">
                        <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Bảng điều khiển</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Phân công giảng dạy</li>
                    </ol>
                </nav>
                <h1 class="h5 fw-bold text-navy mb-0">
                    <i class="bi bi-person-lines-fill me-2 text-primary" aria-hidden="true"></i>PHÂN CÔNG GIẢNG DẠY
                </h1>
            </div>
            <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#modalThemPhanCong">
                <i class="bi bi-plus-circle-fill me-1" aria-hidden="true"></i>Thêm phân công mới
            </button>
        </div>

        <!-- THÔNG BÁO FLASH -->
        <?php if ($thong_bao !== ""): ?>
            <div class="alert alert-<?= $escape($loai_thong_bao) ?> alert-dismissible fade show small shadow-sm" role="status">
                <i class="bi <?= $loai_thong_bao === "success" ? "bi-check-circle-fill" : "bi-info-circle-fill" ?> me-2" aria-hidden="true"></i>
                <?= $escape($thong_bao) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
            </div>
        <?php endif; ?>
        <?php if ($loi_tai_du_lieu): ?>
            <div class="alert alert-danger small shadow-sm" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>Không thể tải dữ liệu phân công lúc này. Vui lòng thử lại sau.
            </div>
        <?php endif; ?>

        <!-- THỐNG KÊ NHANH -->
        <section class="row g-3 mb-4" aria-label="Thống kê phân công giảng dạy">
            <div class="col-6 col-md-3">
                <div class="card stat-card h-100">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <div class="small text-secondary fw-semibold">TỔNG PHÂN CÔNG</div>
                            <div class="fs-4 fw-bold text-primary"><?= number_format($tong_so_pc, 0, ",", ".") ?></div>
                        </div>
                        <div class="rounded-3 bg-primary-subtle text-primary p-3 fs-5"><i class="bi bi-clipboard2-check-fill" aria-hidden="true"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card h-100">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <div class="small text-secondary fw-semibold">LỚP ĐÃ CÓ GV</div>
                            <div class="fs-4 fw-bold text-success"><?= number_format($so_lop_co_gv, 0, ",", ".") ?> / <?= count($danh_sach_lop) ?></div>
                        </div>
                        <div class="rounded-3 bg-success-subtle text-success p-3 fs-5"><i class="bi bi-diagram-3-fill" aria-hidden="true"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card h-100">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <div class="small text-secondary fw-semibold">GV ĐỨNG LỚP</div>
                            <div class="fs-4 fw-bold text-info"><?= number_format($so_gv_dung_lop, 0, ",", ".") ?></div>
                        </div>
                        <div class="rounded-3 bg-info-subtle text-info p-3 fs-5"><i class="bi bi-person-badge-fill" aria-hidden="true"></i></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="card stat-card h-100">
                    <div class="card-body d-flex align-items-center justify-content-between">
                        <div>
                            <div class="small text-secondary fw-semibold">MÔN ĐÃ PHÂN CÔNG</div>
                            <div class="fs-4 fw-bold text-warning"><?= number_format($so_mon_giang_day, 0, ",", ".") ?> / <?= count($danh_sach_mon) ?></div>
                        </div>
                        <div class="rounded-3 bg-warning-subtle text-warning p-3 fs-5"><i class="bi bi-book-half" aria-hidden="true"></i></div>
                    </div>
                </div>
            </div>
        </section>

        <!-- BỘ LỌC TÌM KIẾM -->
        <section class="filter-card" aria-label="Tìm kiếm và lọc phân công">
            <form method="GET" action="phan_cong_giang_day.php" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label for="tu_khoa" class="form-label small fw-semibold text-secondary mb-1">Tìm kiếm nhanh</label>
                    <input type="search" class="form-control form-control-sm" id="tu_khoa" name="tu_khoa" value="<?= $escape($tu_khoa) ?>" placeholder="Tên GV, lớp, môn học...">
                </div>
                <div class="col-6 col-sm-4 col-md-2">
                    <label for="khoi_lop" class="form-label small fw-semibold text-secondary mb-1">Khối lớp</label>
                    <select class="form-select form-select-sm" id="khoi_lop" name="khoi_lop">
                        <option value="">Tất cả khối</option>
                        <option value="10" <?= $loc_khoi === "10" ? "selected" : "" ?>>Khối 10</option>
                        <option value="11" <?= $loc_khoi === "11" ? "selected" : "" ?>>Khối 11</option>
                        <option value="12" <?= $loc_khoi === "12" ? "selected" : "" ?>>Khối 12</option>
                    </select>
                </div>
                <div class="col-6 col-sm-4 col-md-2">
                    <label for="lop_hoc_id" class="form-label small fw-semibold text-secondary mb-1">Lớp học</label>
                    <select class="form-select form-select-sm" id="lop_hoc_id" name="lop_hoc_id">
                        <option value="">Tất cả các lớp</option>
                        <?php foreach ($danh_sach_lop as $l): ?>
                            <option value="<?= (int) $l["id"] ?>" <?= $loc_lop_id === (int) $l["id"] ? "selected" : "" ?>>
                                <?= $escape($l["ten_lop"]) ?> (K<?= $escape($l["khoi_lop"]) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-sm-4 col-md-2">
                    <label for="mon_hoc_id" class="form-label small fw-semibold text-secondary mb-1">Môn học</label>
                    <select class="form-select form-select-sm" id="mon_hoc_id" name="mon_hoc_id">
                        <option value="">Tất cả môn học</option>
                        <?php foreach ($danh_sach_mon as $m): ?>
                            <option value="<?= (int) $m["id"] ?>" <?= $loc_mon_id === (int) $m["id"] ? "selected" : "" ?>>
                                <?= $escape($m["ten_mon"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-sm-8 col-md-2">
                    <label for="giao_vien_id" class="form-label small fw-semibold text-secondary mb-1">Giáo viên</label>
                    <select class="form-select form-select-sm" id="giao_vien_id" name="giao_vien_id">
                        <option value="">Tất cả giáo viên</option>
                        <?php foreach ($danh_sach_gv as $g): ?>
                            <option value="<?= (int) $g["id"] ?>" <?= $loc_gv_id === (int) $g["id"] ? "selected" : "" ?>>
                                <?= $escape($g["ho_ten"]) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-sm-4 col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1" title="Tìm kiếm"><i class="bi bi-search" aria-hidden="true"></i> Lọc</button>
                    <?php if ($tu_khoa !== "" || $loc_khoi !== "" || $loc_lop_id !== null || $loc_mon_id !== null || $loc_gv_id !== null): ?>
                        <a href="phan_cong_giang_day.php" class="btn btn-outline-secondary btn-sm" title="Xóa bộ lọc"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <!-- BẢNG DANH SÁCH PHÂN CÔNG -->
        <section class="table-custom-card" aria-labelledby="assignmentListHeading">
            <div class="d-flex flex-wrap align-items-center justify-content-between p-3 border-bottom bg-light">
                <h2 id="assignmentListHeading" class="h6 fw-bold mb-0 text-navy">
                    <i class="bi bi-card-checklist me-1 text-primary" aria-hidden="true"></i>DANH SÁCH PHÂN CÔNG GIẢNG DẠY
                    <span class="badge text-bg-primary rounded-pill ms-2"><?= count($danh_sach_phan_cong) ?></span>
                </h2>
                <small class="text-secondary">Dữ liệu phân công trực tiếp từ MySQL</small>
            </div>

            <?php if ($loi_tai_du_lieu): ?>
                <div class="text-center py-5 text-secondary">
                    <i class="bi bi-exclamation-triangle fs-1 d-block text-danger mb-2" aria-hidden="true"></i>
                    Dữ liệu phân công tạm thời không khả dụng.
                </div>
            <?php elseif (empty($danh_sach_phan_cong)): ?>
                <div class="text-center py-5 text-secondary">
                    <i class="bi bi-inbox fs-1 d-block text-primary opacity-50 mb-2" aria-hidden="true"></i>
                    Chưa có dữ liệu phân công giảng dạy nào<?= ($tu_khoa !== "" || $loc_khoi !== "" || $loc_lop_id !== null || $loc_mon_id !== null || $loc_gv_id !== null) ? " phù hợp với bộ lọc." : ". Hãy bấm \"Thêm phân công mới\" để bắt đầu." ?>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-secondary">
                            <tr>
                                <th class="text-center" style="width: 50px;">STT</th>
                                <th>LỚP HỌC</th>
                                <th class="text-center" style="width: 90px;">KHỐI</th>
                                <th>MÔN HỌC</th>
                                <th>GIÁO VIÊN PHỤ TRÁCH</th>
                                <th class="text-center" style="width: 120px;">NĂM HỌC</th>
                                <th class="text-center" style="width: 150px;">NGÀY PHÂN CÔNG</th>
                                <th class="text-end" style="width: 130px;">THAO TÁC</th>
                            </tr>
                        </thead>
                        <tbody class="small">
                            <?php foreach ($danh_sach_phan_cong as $idx => $row): ?>
                                <tr>
                                    <td class="text-center text-secondary fw-semibold"><?= $idx + 1 ?></td>
                                    <td>
                                        <strong class="text-navy"><?= $escape($row["ten_lop"]) ?></strong>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge-grade badge-grade-<?= $escape($row["khoi_lop"]) ?>">
                                            Khối <?= $escape($row["khoi_lop"]) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="subject-badge">
                                            <i class="bi bi-book me-1"></i><?= $escape($row["ten_mon"]) ?>
                                        </span>
                                        <small class="text-secondary ms-1">(<?= $escape($row["ma_mon"]) ?>)</small>
                                    </td>
                                    <td>
                                        <span class="fw-semibold text-dark"><?= $escape($row["ten_giao_vien"]) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="text-secondary"><?= $escape($row["nam_hoc"]) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <span class="text-secondary"><?= date("d/m/Y H:i", strtotime($row["ngay_phan_cong"])) ?></span>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm">
                                            <button type="button"
                                                    class="btn btn-outline-primary btn-sua-pc"
                                                    data-id="<?= (int) $row["id"] ?>"
                                                    data-lop="<?= $escape($row["ten_lop"]) ?>"
                                                    data-mon-id="<?= (int) $row["mon_id"] ?>"
                                                    data-mon-ten="<?= $escape($row["ten_mon"]) ?>"
                                                    data-gv-id="<?= (int) $row["gv_id"] ?>"
                                                    title="Chỉnh sửa giáo viên">
                                                <i class="bi bi-pencil-square" aria-hidden="true"></i> Sửa
                                            </button>
                                            <button type="button"
                                                    class="btn btn-outline-danger btn-xoa-pc"
                                                    data-id="<?= (int) $row["id"] ?>"
                                                    data-lop="<?= $escape($row["ten_lop"]) ?>"
                                                    data-mon="<?= $escape($row["ten_mon"]) ?>"
                                                    data-gv="<?= $escape($row["ten_giao_vien"]) ?>"
                                                    title="Hủy phân công">
                                                <i class="bi bi-trash" aria-hidden="true"></i> Xóa
                                            </button>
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

    <!-- ======================================================================= -->
    <!-- MODAL 1: THÊM PHÂN CÔNG GIẢNG DẠY MỚI                                   -->
    <!-- ======================================================================= -->
    <div class="modal fade" id="modalThemPhanCong" tabindex="-1" aria-labelledby="modalThemPhanCongTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="phan_cong_giang_day.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="them">

                    <div class="modal-header bg-light">
                        <h2 class="modal-title h6 fw-bold mb-0 text-navy" id="modalThemPhanCongTitle">
                            <i class="bi bi-plus-circle-fill me-1 text-primary"></i>THÊM PHÂN CÔNG GIẢNG DẠY
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <!-- Chọn Lớp học -->
                        <div class="mb-3">
                            <label for="them_lop_hoc_id" class="form-label small fw-semibold">Lớp học <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm" id="them_lop_hoc_id" name="lop_hoc_id" required>
                                <option value="">-- Chọn lớp học --</option>
                                <?php foreach ($danh_sach_lop as $l): ?>
                                    <option value="<?= (int) $l["id"] ?>">
                                        <?= $escape($l["ten_lop"]) ?> (Khối <?= $escape($l["khoi_lop"]) ?> · Năm học <?= $escape($l["nam_hoc"]) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Chọn Môn học -->
                        <div class="mb-3">
                            <label for="them_mon_hoc_id" class="form-label small fw-semibold">Môn học <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm" id="them_mon_hoc_id" name="mon_hoc_id" required>
                                <option value="">-- Chọn môn học trước --</option>
                                <?php foreach ($danh_sach_mon as $m): ?>
                                    <option value="<?= (int) $m["id"] ?>"><?= $escape($m["ten_mon"]) ?> (<?= $escape($m["ma_mon"]) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text small text-muted">Chọn môn học để hệ thống hiển thị danh sách giáo viên có chuyên môn môn đó.</div>
                        </div>

                        <!-- Chọn Giáo viên (Tự động lọc theo chuyên môn môn học) -->
                        <div class="mb-3">
                            <label for="them_giao_vien_id" class="form-label small fw-semibold">Giáo viên phụ trách <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm" id="them_giao_vien_id" name="giao_vien_id" required disabled>
                                <option value="">-- Vui lòng chọn môn học trước --</option>
                            </select>
                            <div id="them_gv_hint" class="form-text small text-info">
                                <i class="bi bi-info-circle me-1"></i>Chỉ giáo viên đã được Admin duyệt và cấp chuyên môn môn này mới hiển thị.
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-primary btn-sm fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>Lưu phân công
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- MODAL 2: CHỈNH SỬA / ĐỔI GIÁO VIÊN PHÂN CÔNG                            -->
    <!-- ======================================================================= -->
    <div class="modal fade" id="modalSuaPhanCong" tabindex="-1" aria-labelledby="modalSuaPhanCongTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="phan_cong_giang_day.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="sua">
                    <input type="hidden" name="phan_cong_id" id="sua_phan_cong_id" value="">

                    <div class="modal-header bg-light">
                        <h2 class="modal-title h6 fw-bold mb-0 text-navy" id="modalSuaPhanCongTitle">
                            <i class="bi bi-pencil-square me-1 text-primary"></i>ĐỔI GIÁO VIÊN GIẢNG DẠY
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <div class="p-3 mb-3 bg-light border rounded-3 small">
                            <div class="mb-1">Lớp học: <strong class="text-navy" id="sua_hien_thi_lop">—</strong></div>
                            <div>Môn học: <strong class="text-primary" id="sua_hien_thi_mon">—</strong></div>
                        </div>

                        <div class="mb-3">
                            <label for="sua_giao_vien_id" class="form-label small fw-semibold">Chọn giáo viên mới <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm" id="sua_giao_vien_id" name="giao_vien_id" required>
                                <option value="">-- Chọn giáo viên --</option>
                            </select>
                            <div class="form-text small text-info">
                                <i class="bi bi-info-circle me-1"></i>Chỉ hiển thị các giáo viên có chuyên môn môn học này.
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-primary btn-sm fw-semibold">
                            <i class="bi bi-save2 me-1"></i>Lưu thay đổi
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ======================================================================= -->
    <!-- MODAL 3: XÁC NHẬN HỦY PHÂN CÔNG                                         -->
    <!-- ======================================================================= -->
    <div class="modal fade" id="modalXoaPhanCong" tabindex="-1" aria-labelledby="modalXoaPhanCongTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="phan_cong_giang_day.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="xoa">
                    <input type="hidden" name="phan_cong_id" id="xoa_phan_cong_id" value="">

                    <div class="modal-header bg-danger-subtle text-danger-emphasis">
                        <h2 class="modal-title h6 fw-bold mb-0" id="modalXoaPhanCongTitle">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>XÁC NHẬN HỦY PHÂN CÔNG
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body small">
                        <p class="mb-2">Bạn có chắc chắn muốn hủy phân công giảng dạy sau:</p>
                        <div class="p-3 bg-light border rounded-3 mb-3">
                            <div>Lớp học: <strong class="text-navy" id="xoa_hien_thi_lop">—</strong></div>
                            <div>Môn học: <strong class="text-primary" id="xoa_hien_thi_mon">—</strong></div>
                            <div>Giáo viên phụ trách: <strong class="text-dark" id="xoa_hien_thi_gv">—</strong></div>
                        </div>
                        <div class="text-muted fst-italic">
                            <i class="bi bi-shield-check text-success me-1"></i>Thao tác này chỉ hủy phân công, <strong>hoàn toàn không xóa</strong> tài khoản giáo viên, lớp học hoặc môn học.
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-danger btn-sm fw-semibold">
                            <i class="bi bi-trash-fill me-1"></i>Xác nhận hủy
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- SCRIPTS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Bản đồ dữ liệu giáo viên theo môn học (từ PHP)
        const gvTheoMon = <?= json_encode($gv_theo_mon, JSON_UNESCAPED_UNICODE) ?>;

        // Hàm cập nhật dropdown giáo viên theo môn học
        function capNhatDropdownGV(monHocId, selectElem, selectedGvId = null) {
            selectElem.innerHTML = '';
            const danhSach = gvTheoMon[monHocId] || [];

            if (danhSach.length === 0) {
                const opt = document.createElement('option');
                opt.value = '';
                opt.textContent = '-- Chưa có giáo viên nào phụ trách môn này --';
                selectElem.appendChild(opt);
                selectElem.disabled = true;
                return;
            }

            selectElem.disabled = false;
            const optDefault = document.createElement('option');
            optDefault.value = '';
            optDefault.textContent = '-- Chọn giáo viên phụ trách (' + danhSach.length + ' giáo viên) --';
            selectElem.appendChild(optDefault);

            danhSach.forEach(function (gv) {
                const opt = document.createElement('option');
                opt.value = gv.id;
                opt.textContent = gv.ho_ten + (gv.email ? ' (' + gv.email + ')' : '');
                if (selectedGvId && parseInt(gv.id, 10) === parseInt(selectedGvId, 10)) {
                    opt.selected = true;
                }
                selectElem.appendChild(opt);
            });
        }

        // Sự kiện khi đổi Môn học ở modal Thêm
        const themMonSelect = document.getElementById('them_mon_hoc_id');
        const themGvSelect = document.getElementById('them_giao_vien_id');
        if (themMonSelect && themGvSelect) {
            themMonSelect.addEventListener('change', function () {
                const monId = parseInt(this.value, 10);
                if (monId > 0) {
                    capNhatDropdownGV(monId, themGvSelect);
                } else {
                    themGvSelect.innerHTML = '<option value="">-- Vui lòng chọn môn học trước --</option>';
                    themGvSelect.disabled = true;
                }
            });
        }

        // Sự kiện mở modal Sửa
        const modalSuaElem = document.getElementById('modalSuaPhanCong');
        const bsModalSua = modalSuaElem ? new bootstrap.Modal(modalSuaElem) : null;
        document.querySelectorAll('.btn-sua-pc').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const lopTen = this.getAttribute('data-lop');
                const monId = parseInt(this.getAttribute('data-mon-id'), 10);
                const monTen = this.getAttribute('data-mon-ten');
                const gvId = parseInt(this.getAttribute('data-gv-id'), 10);

                document.getElementById('sua_phan_cong_id').value = id;
                document.getElementById('sua_hien_thi_lop').textContent = lopTen;
                document.getElementById('sua_hien_thi_mon').textContent = monTen;

                const suaGvSelect = document.getElementById('sua_giao_vien_id');
                capNhatDropdownGV(monId, suaGvSelect, gvId);

                if (bsModalSua) {
                    bsModalSua.show();
                }
            });
        });

        // Sự kiện mở modal Xóa
        const modalXoaElem = document.getElementById('modalXoaPhanCong');
        const bsModalXoa = modalXoaElem ? new bootstrap.Modal(modalXoaElem) : null;
        document.querySelectorAll('.btn-xoa-pc').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const lopTen = this.getAttribute('data-lop');
                const monTen = this.getAttribute('data-mon');
                const gvTen = this.getAttribute('data-gv');

                document.getElementById('xoa_phan_cong_id').value = id;
                document.getElementById('xoa_hien_thi_lop').textContent = lopTen;
                document.getElementById('xoa_hien_thi_mon').textContent = monTen;
                document.getElementById('xoa_hien_thi_gv').textContent = gvTen;

                if (bsModalXoa) {
                    bsModalXoa.show();
                }
            });
        });
    </script>
</body>
</html>
