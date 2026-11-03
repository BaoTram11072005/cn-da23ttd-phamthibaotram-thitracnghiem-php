<?php
session_start();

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
    error_log($e->getMessage());
    http_response_code(500);
    exit("Không thể xác minh quyền quản trị lúc này.");
}

if (
    !isset($_SESSION["csrf_duyet_giao_vien"])
    || !is_string($_SESSION["csrf_duyet_giao_vien"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_duyet_giao_vien"]) !== 1
) {
    $_SESSION["csrf_duyet_giao_vien"] = bin2hex(random_bytes(32));
}

$thong_bao = $_SESSION["thong_bao_duyet_giao_vien"] ?? "";
unset($_SESSION["thong_bao_duyet_giao_vien"]);
$loi_tai_du_lieu = false;
$giao_vien_cho_duyet = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $teacher_id_raw = $_POST["teacher_id"] ?? null;
    $action = $_POST["action"] ?? "";
    $teacher_id = filter_var(
        is_string($teacher_id_raw) ? $teacher_id_raw : null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );

    if (
        !is_string($token_gui_len)
        || !hash_equals($_SESSION["csrf_duyet_giao_vien"], $token_gui_len)
    ) {
        $thong_bao = "Yêu cầu không hợp lệ. Vui lòng tải lại trang và thử lại.";
    } elseif (
        $teacher_id === false
        || !is_string($action)
        || !in_array($action, ["duyet", "tu_choi"], true)
    ) {
        $thong_bao = "Thông tin phê duyệt không hợp lệ.";
    } else {
        $new_status = $action === "duyet" ? "da_duyet" : "tu_choi";
        try {
            $stmt = $conn->prepare(
                "UPDATE nguoi_dung
                 SET trang_thai_duyet = :trang_thai_duyet
                 WHERE id = :id
                   AND vai_tro = 'giaovien'
                   AND trang_thai_duyet = 'cho_duyet'"
            );
            $stmt->execute([
                "trang_thai_duyet" => $new_status,
                "id" => $teacher_id
            ]);

            if ($stmt->rowCount() === 1) {
                $_SESSION["thong_bao_duyet_giao_vien"] = $action === "duyet"
                    ? "Đã phê duyệt tài khoản giáo viên."
                    : "Đã từ chối tài khoản giáo viên.";
                header("Location: duyet_giao_vien.php");
                exit;
            }

            $thong_bao = "Tài khoản không còn trong danh sách chờ duyệt hoặc không tồn tại.";
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $thong_bao = "Không thể cập nhật trạng thái tài khoản lúc này. Vui lòng thử lại sau.";
        }
    }
}

try {
    $stmt = $conn->query(
        "SELECT u.id, u.ho_ten, u.ten_dang_nhap, u.email, u.ngay_tao, u.trang_thai_duyet,
                GROUP_CONCAT(DISTINCT m.ten_mon ORDER BY m.ten_mon SEPARATOR ', ') AS cac_mon
         FROM nguoi_dung AS u
         LEFT JOIN giao_vien_mon_hoc AS gm ON gm.giao_vien_id = u.id
         LEFT JOIN mon_hoc AS m ON m.id = gm.mon_hoc_id
         WHERE u.vai_tro = 'giaovien'
           AND u.trang_thai_duyet = 'cho_duyet'
         GROUP BY u.id, u.ho_ten, u.ten_dang_nhap, u.email, u.ngay_tao, u.trang_thai_duyet
         ORDER BY u.ngay_tao ASC, u.id ASC"
    );
    $giao_vien_cho_duyet = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    $loi_tai_du_lieu = true;
}

$trang_hien_tai = "duyet_giao_vien.php";
$so_gv_cho_duyet = count($giao_vien_cho_duyet);
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Duyệt giáo viên | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <link rel="stylesheet" href="../tai_nguyen/css/_admin_header.css">
    <style>
    </style>
</head>
<body>
    <?php require __DIR__ . "/_header_admin.php"; ?>
        </div>
    </div>

    <main class="container page-container py-5">
        <section class="content-panel" aria-labelledby="approvalTitle">
            <div class="panel-heading">
                <h1 id="approvalTitle" class="h5 mb-0"><i class="bi bi-person-check-fill me-2" aria-hidden="true"></i>DUYỆT TÀI KHOẢN GIÁO VIÊN</h1>
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <span class="badge rounded-pill text-bg-primary px-3 py-2">
                        <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i><?= count($giao_vien_cho_duyet) ?> chờ duyệt
                    </span>
                    <span class="text-secondary small">Xin chào, <?= htmlspecialchars((string) ($_SESSION["ho_ten"] ?? ""), ENT_QUOTES, "UTF-8") ?></span>
                </div>
            </div>

            <?php if ($thong_bao !== ""): ?>
                <div class="alert alert-info small" role="status"><?= htmlspecialchars($thong_bao, ENT_QUOTES, "UTF-8") ?></div>
            <?php endif; ?>

            <?php if ($loi_tai_du_lieu): ?>
                <div class="alert alert-danger small" role="alert">
                    Không thể tải danh sách chờ duyệt. Hãy kiểm tra cấu trúc cơ sở dữ liệu và thử lại.
                </div>
            <?php elseif (count($giao_vien_cho_duyet) === 0): ?>
                <div class="text-center py-5 text-secondary" role="status">
                    <i class="bi bi-check2-circle d-block fs-1 text-primary mb-3" aria-hidden="true"></i>
                    Hiện không có tài khoản giáo viên nào đang chờ duyệt.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th scope="col">Giáo viên</th>
                                <th scope="col">Tên đăng nhập / Email</th>
                                <th scope="col">Môn đăng ký</th>
                                <th scope="col">Trạng thái</th>
                                <th scope="col">Ngày đăng ký</th>
                                <th scope="col">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($giao_vien_cho_duyet as $giao_vien): ?>
                                <tr>
                                    <td><?= htmlspecialchars($giao_vien["ho_ten"], ENT_QUOTES, "UTF-8") ?></td>
                                    <td>
                                        <div><?= htmlspecialchars($giao_vien["ten_dang_nhap"], ENT_QUOTES, "UTF-8") ?></div>
                                        <small class="text-secondary"><?= htmlspecialchars($giao_vien["email"] ?? "", ENT_QUOTES, "UTF-8") ?></small>
                                    </td>
                                    <td><?= htmlspecialchars($giao_vien["cac_mon"] ?? "Chưa có môn", ENT_QUOTES, "UTF-8") ?></td>
                                    <td>
                                        <span class="badge rounded-pill text-bg-warning">
                                            <?= $giao_vien["trang_thai_duyet"] === "cho_duyet" ? "Chờ phê duyệt" : htmlspecialchars($giao_vien["trang_thai_duyet"], ENT_QUOTES, "UTF-8") ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($giao_vien["ngay_tao"], ENT_QUOTES, "UTF-8") ?></td>
                                    <td>
                                        <form method="POST" action="duyet_giao_vien.php" class="d-flex flex-wrap gap-2">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION["csrf_duyet_giao_vien"], ENT_QUOTES, "UTF-8") ?>">
                                            <input type="hidden" name="teacher_id" value="<?= (int) $giao_vien["id"] ?>">
                                            <button class="btn btn-success btn-sm" type="submit" name="action" value="duyet">
                                                <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Phê duyệt
                                            </button>
                                            <button class="btn btn-outline-danger btn-sm" type="submit" name="action" value="tu_choi">
                                                <i class="bi bi-x-lg me-1" aria-hidden="true"></i>Từ chối
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
