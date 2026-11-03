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
    !isset($_SESSION["csrf_quan_ly_mon_hoc"])
    || !is_string($_SESSION["csrf_quan_ly_mon_hoc"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_quan_ly_mon_hoc"]) !== 1
) {
    $_SESSION["csrf_quan_ly_mon_hoc"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_quan_ly_mon_hoc"];

$thong_bao = $_SESSION["thong_bao_mon"] ?? "";
$loai_thong_bao = $_SESSION["loai_thong_bao_mon"] ?? "info";
unset($_SESSION["thong_bao_mon"], $_SESSION["loai_thong_bao_mon"]);

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$read_string = static function (array $source, string $key): string {
    return isset($source[$key]) && is_string($source[$key]) ? trim($source[$key]) : "";
};
$set_flash = static function (string $message, string $type = "danger"): void {
    $_SESSION["thong_bao_mon"] = $message;
    $_SESSION["loai_thong_bao_mon"] = $type;
};

if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = $read_string($_POST, "hanh_dong");

    if (!is_string($token_gui_len) || !hash_equals($csrf_token, $token_gui_len)) {
        $set_flash("Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.");
        header("Location: quan_ly_mon_hoc.php");
        exit;
    }

    if ($hanh_dong === "them" || $hanh_dong === "sua") {
        $mon_hoc_id = null;
        if ($hanh_dong === "sua") {
            $mon_hoc_id = filter_var(
                $_POST["mon_hoc_id"] ?? "",
                FILTER_VALIDATE_INT,
                ["options" => ["min_range" => 1]]
            );
        }

        $ma_mon = strtoupper($read_string($_POST, "ma_mon"));
        $ten_mon = $read_string($_POST, "ten_mon");
        $mo_ta = $read_string($_POST, "mo_ta");

        if ($hanh_dong === "sua" && $mon_hoc_id === false) {
            $set_flash("Mã môn học cần cập nhật không hợp lệ.");
        } elseif ($ma_mon === "" || $ten_mon === "") {
            $set_flash("Vui lòng nhập mã môn và tên môn học.");
        } elseif (mb_strlen($ma_mon, "UTF-8") > 20) {
            $set_flash("Mã môn học không được vượt quá 20 ký tự.");
        } elseif (mb_strlen($ten_mon, "UTF-8") > 100) {
            $set_flash("Tên môn học không được vượt quá 100 ký tự.");
        } else {
            try {
                $sql_trung = "SELECT id FROM mon_hoc
                              WHERE (ma_mon = :ma_mon OR ten_mon = :ten_mon)";
                $params_trung = ["ma_mon" => $ma_mon, "ten_mon" => $ten_mon];
                if ($hanh_dong === "sua") {
                    $sql_trung .= " AND id <> :id";
                    $params_trung["id"] = $mon_hoc_id;
                }
                $sql_trung .= " LIMIT 1";
                $stmt_trung = $conn->prepare($sql_trung);
                $stmt_trung->execute($params_trung);

                if ($stmt_trung->fetch()) {
                    $set_flash("Mã môn hoặc tên môn đã tồn tại. Vui lòng kiểm tra lại.");
                } elseif ($hanh_dong === "them") {
                    $stmt = $conn->prepare(
                        "INSERT INTO mon_hoc (ma_mon, ten_mon, mo_ta)
                         VALUES (:ma_mon, :ten_mon, :mo_ta)"
                    );
                    $stmt->execute([
                        "ma_mon" => $ma_mon,
                        "ten_mon" => $ten_mon,
                        "mo_ta" => $mo_ta,
                    ]);
                    $set_flash("Đã thêm môn học thành công.", "success");
                } else {
                    $stmt = $conn->prepare(
                        "UPDATE mon_hoc
                         SET ma_mon = :ma_mon, ten_mon = :ten_mon, mo_ta = :mo_ta
                         WHERE id = :id"
                    );
                    $stmt->execute([
                        "ma_mon" => $ma_mon,
                        "ten_mon" => $ten_mon,
                        "mo_ta" => $mo_ta,
                        "id" => $mon_hoc_id,
                    ]);
                    if ($stmt->rowCount() === 0) {
                        $stmt_check = $conn->prepare("SELECT id FROM mon_hoc WHERE id = :id LIMIT 1");
                        $stmt_check->execute(["id" => $mon_hoc_id]);
                        if (!$stmt_check->fetch()) {
                            $set_flash("Môn học cần cập nhật không tồn tại.");
                        } else {
                            $set_flash("Thông tin môn học không thay đổi.", "info");
                        }
                    } else {
                        $set_flash("Đã cập nhật môn học thành công.", "success");
                    }
                }
            } catch (PDOException $e) {
                error_log("Error saving subject: " . $e->getMessage());
                $set_flash("Không thể lưu môn học lúc này. Vui lòng thử lại sau.");
            }
        }

        header("Location: quan_ly_mon_hoc.php");
        exit;
    }

    if ($hanh_dong === "xoa") {
        $mon_hoc_id = filter_var(
            $_POST["mon_hoc_id"] ?? "",
            FILTER_VALIDATE_INT,
            ["options" => ["min_range" => 1]]
        );

        if ($mon_hoc_id === false) {
            $set_flash("Mã môn học cần xóa không hợp lệ.");
        } else {
            try {
                $conn->beginTransaction();
                $stmt_mon = $conn->prepare("SELECT id, ten_mon FROM mon_hoc WHERE id = :id FOR UPDATE");
                $stmt_mon->execute(["id" => $mon_hoc_id]);
                $mon = $stmt_mon->fetch();

                if (!$mon) {
                    $conn->rollBack();
                    $set_flash("Môn học không tồn tại hoặc đã bị xóa trước đó.");
                } else {
                    $stmt_lien_ket = $conn->prepare(
                        "SELECT
                            (SELECT COUNT(*) FROM giao_vien_mon_hoc WHERE mon_hoc_id = :id_gv) AS so_giao_vien,
                            (SELECT COUNT(*) FROM cau_hoi WHERE mon_hoc_id = :id_cau_hoi) AS so_cau_hoi,
                            (SELECT COUNT(*) FROM de_thi WHERE mon_hoc_id = :id_de_thi) AS so_de_thi,
                            (SELECT COUNT(*) FROM ky_thi k
                             INNER JOIN de_thi d ON d.id = k.de_thi_id
                             WHERE d.mon_hoc_id = :id_ky_thi) AS so_ky_thi"
                    );
                    $stmt_lien_ket->execute([
                        "id_gv" => $mon_hoc_id,
                        "id_cau_hoi" => $mon_hoc_id,
                        "id_de_thi" => $mon_hoc_id,
                        "id_ky_thi" => $mon_hoc_id,
                    ]);
                    $lien_ket = $stmt_lien_ket->fetch();

                    if (
                        (int) $lien_ket["so_giao_vien"] > 0
                        || (int) $lien_ket["so_cau_hoi"] > 0
                        || (int) $lien_ket["so_de_thi"] > 0
                        || (int) $lien_ket["so_ky_thi"] > 0
                    ) {
                        $conn->rollBack();
                        $set_flash(
                            "Không thể xóa môn học vì đang có "
                            . (int) $lien_ket["so_giao_vien"] . " giáo viên được phân công, "
                            . (int) $lien_ket["so_cau_hoi"] . " câu hỏi, "
                            . (int) $lien_ket["so_de_thi"] . " đề thi và "
                            . (int) $lien_ket["so_ky_thi"] . " kỳ thi liên quan."
                        );
                    } else {
                        $stmt_xoa = $conn->prepare("DELETE FROM mon_hoc WHERE id = :id");
                        $stmt_xoa->execute(["id" => $mon_hoc_id]);
                        $conn->commit();
                        $set_flash("Đã xóa môn học \"" . (string) $mon["ten_mon"] . "\".", "success");
                    }
                }
            } catch (PDOException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                error_log("Error deleting subject: " . $e->getMessage());
                $set_flash("Không thể xóa môn học lúc này. Dữ liệu liên quan được giữ nguyên.");
            }
        }

        header("Location: quan_ly_mon_hoc.php");
        exit;
    }

    $set_flash("Thao tác môn học không hợp lệ.");
    header("Location: quan_ly_mon_hoc.php");
    exit;
}

$tu_khoa = $read_string($_GET, "tu_khoa");
$loc_ma_mon = strtoupper($read_string($_GET, "ma_mon"));
$loi_tai_du_lieu = false;
$danh_sach_mon = [];
$ma_mon_hien_co = [];
$giao_vien_theo_mon = [];
$tong_so_mon = 0;
$so_gv_cho_duyet = 0;

try {
    $stmt_ma = $conn->query("SELECT ma_mon FROM mon_hoc ORDER BY ma_mon ASC");
    $ma_mon_hien_co = array_column($stmt_ma->fetchAll(), "ma_mon");

    $sql = "
        SELECT m.id, m.ma_mon, m.ten_mon, m.mo_ta, m.ngay_tao,
               (SELECT COUNT(DISTINCT gm.giao_vien_id)
                FROM giao_vien_mon_hoc gm
                INNER JOIN nguoi_dung u ON u.id = gm.giao_vien_id AND u.vai_tro = 'giaovien'
                WHERE gm.mon_hoc_id = m.id) AS so_giao_vien,
               (SELECT COUNT(*) FROM cau_hoi q WHERE q.mon_hoc_id = m.id) AS so_cau_hoi,
               (SELECT COUNT(*) FROM de_thi d WHERE d.mon_hoc_id = m.id) AS so_de_thi,
               (SELECT COUNT(*) FROM ky_thi k
                INNER JOIN de_thi d ON d.id = k.de_thi_id
                WHERE d.mon_hoc_id = m.id) AS so_ky_thi
        FROM mon_hoc m
        WHERE 1 = 1
    ";
    $params = [];
    if ($tu_khoa !== "") {
        $sql .= " AND (m.ma_mon LIKE :tu_khoa_ma OR m.ten_mon LIKE :tu_khoa_ten OR m.mo_ta LIKE :tu_khoa_mo_ta)";
        $tu_khoa_like = "%" . $tu_khoa . "%";
        $params["tu_khoa_ma"] = $tu_khoa_like;
        $params["tu_khoa_ten"] = $tu_khoa_like;
        $params["tu_khoa_mo_ta"] = $tu_khoa_like;
    }
    if ($loc_ma_mon !== "" && in_array($loc_ma_mon, $ma_mon_hien_co, true)) {
        $sql .= " AND m.ma_mon = :loc_ma_mon";
        $params["loc_ma_mon"] = $loc_ma_mon;
    }
    $sql .= " ORDER BY m.ten_mon ASC, m.id ASC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $danh_sach_mon = $stmt->fetchAll();

    $stmt_giao_vien = $conn->query(
        "SELECT gm.mon_hoc_id, u.id, u.ho_ten, u.ten_dang_nhap
         FROM giao_vien_mon_hoc gm
         INNER JOIN nguoi_dung u ON u.id = gm.giao_vien_id
         WHERE u.vai_tro = 'giaovien'
         ORDER BY u.ho_ten ASC, u.id ASC"
    );
    foreach ($stmt_giao_vien->fetchAll() as $giao_vien) {
        $giao_vien_theo_mon[(int) $giao_vien["mon_hoc_id"]][] = $giao_vien;
    }
    $tong_so_mon = (int) $conn->query("SELECT COUNT(*) FROM mon_hoc")->fetchColumn();
    $so_gv_cho_duyet = (int) $conn->query(
        "SELECT COUNT(*) FROM nguoi_dung
         WHERE vai_tro = 'giaovien' AND trang_thai_duyet = 'cho_duyet'"
    )->fetchColumn();
} catch (PDOException $e) {
    error_log("Error loading subjects: " . $e->getMessage());
    $loi_tai_du_lieu = true;
    $danh_sach_mon = [];
    $giao_vien_theo_mon = [];
    $tong_so_mon = 0;
    $so_gv_cho_duyet = 0;
}

$trang_hien_tai = "quan_ly_mon_hoc.php";
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quản lý Môn học | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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
        .subject-code { display: inline-flex; align-items: center; padding: 4px 9px; border-radius: 8px; background: #eef6ff; color: #0878f9; border: 1px solid #cce3fd; font-weight: 700; white-space: nowrap; }
    </style>
</head>
<body>
    <?php require __DIR__ . "/_header_admin.php"; ?>

    <main class="container page-container py-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb small mb-1">
                        <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Bảng điều khiển</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Quản lý môn học</li>
                    </ol>
                </nav>
                <h1 class="h5 fw-bold text-navy mb-0"><i class="bi bi-book-half me-2 text-primary" aria-hidden="true"></i>QUẢN LÝ MÔN HỌC</h1>
            </div>
            <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#modalThemMon">
                <i class="bi bi-plus-circle-fill me-1" aria-hidden="true"></i>Thêm môn học
            </button>
        </div>

        <?php if ($thong_bao !== ""): ?>
            <div class="alert alert-<?= $escape($loai_thong_bao) ?> alert-dismissible fade show small shadow-sm" role="status">
                <i class="bi <?= $loai_thong_bao === "success" ? "bi-check-circle-fill" : "bi-info-circle-fill" ?> me-2" aria-hidden="true"></i>
                <?= $escape($thong_bao) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
            </div>
        <?php endif; ?>
        <?php if ($loi_tai_du_lieu): ?>
            <div class="alert alert-danger small shadow-sm" role="alert">Không thể tải dữ liệu môn học lúc này. Vui lòng thử lại sau.</div>
        <?php endif; ?>

        <section class="mb-4" aria-label="Thống kê môn học">
            <div class="card border-0 shadow-sm">
                <div class="card-body d-flex align-items-center justify-content-between">
                    <div><div class="small text-secondary fw-semibold">TỔNG SỐ MÔN HỌC</div><div class="fs-3 fw-bold text-primary"><?= number_format($tong_so_mon, 0, ",", ".") ?></div></div>
                    <div class="rounded-3 bg-primary-subtle text-primary p-3 fs-4"><i class="bi bi-journals" aria-hidden="true"></i></div>
                </div>
            </div>
        </section>

        <section class="filter-card" aria-label="Tìm kiếm và lọc môn học">
            <form method="GET" action="quan_ly_mon_hoc.php" class="row g-2 align-items-end">
                <div class="col-12 col-md-7">
                    <label for="tu_khoa" class="form-label small fw-semibold text-secondary mb-1">Tìm theo mã môn, tên môn hoặc mô tả</label>
                    <input type="search" class="form-control form-control-sm" id="tu_khoa" name="tu_khoa" value="<?= $escape($tu_khoa) ?>" placeholder="Nhập mã hoặc tên môn học...">
                </div>
                <div class="col-12 col-sm-7 col-md-3">
                    <label for="ma_mon" class="form-label small fw-semibold text-secondary mb-1">Lọc theo mã môn</label>
                    <select class="form-select form-select-sm" id="ma_mon" name="ma_mon">
                        <option value="">Tất cả môn học</option>
                        <?php foreach ($ma_mon_hien_co as $ma): ?>
                            <option value="<?= $escape($ma) ?>" <?= $loc_ma_mon === $ma ? "selected" : "" ?>><?= $escape($ma) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-sm-5 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="bi bi-search me-1" aria-hidden="true"></i>Tìm</button>
                    <?php if ($tu_khoa !== "" || $loc_ma_mon !== ""): ?>
                        <a href="quan_ly_mon_hoc.php" class="btn btn-outline-secondary btn-sm" title="Xóa bộ lọc"><i class="bi bi-arrow-counterclockwise"></i></a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <section class="table-custom-card" aria-labelledby="subjectListHeading">
            <div class="d-flex flex-wrap align-items-center justify-content-between p-3 border-bottom bg-light">
                <h2 id="subjectListHeading" class="h6 fw-bold mb-0 text-navy"><i class="bi bi-card-list me-1 text-primary" aria-hidden="true"></i>DANH SÁCH MÔN HỌC <span class="badge text-bg-primary rounded-pill ms-2"><?= count($danh_sach_mon) ?></span></h2>
                <small class="text-secondary">Dữ liệu trực tiếp từ MySQL</small>
            </div>
            <?php if ($loi_tai_du_lieu): ?>
                <div class="text-center py-5 text-secondary"><i class="bi bi-exclamation-triangle fs-1 d-block text-danger mb-2" aria-hidden="true"></i>Dữ liệu môn học tạm thời không khả dụng.</div>
            <?php elseif (!$danh_sach_mon): ?>
                <div class="text-center py-5 text-secondary"><i class="bi bi-journals fs-1 d-block text-primary opacity-50 mb-2" aria-hidden="true"></i>Không tìm thấy môn học phù hợp với điều kiện lọc.</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-secondary">
                            <tr>
                                <th scope="col" class="text-center">STT</th>
                                <th scope="col">Mã môn</th>
                                <th scope="col">Tên môn học</th>
                                <th scope="col">Giáo viên được phân công</th>
                                <th scope="col" class="text-center">Câu hỏi</th>
                                <th scope="col" class="text-center">Đề thi</th>
                                <th scope="col" class="text-center">Kỳ thi</th>
                                <th scope="col" class="text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($danh_sach_mon as $index => $mon): ?>
                                <?php
                                $mon_id = (int) $mon["id"];
                                $giao_vien_mon = $giao_vien_theo_mon[$mon_id] ?? [];
                                $co_lien_ket = (int) $mon["so_giao_vien"] > 0
                                    || (int) $mon["so_cau_hoi"] > 0
                                    || (int) $mon["so_de_thi"] > 0
                                    || (int) $mon["so_ky_thi"] > 0;
                                ?>
                                <tr>
                                    <td class="text-center text-secondary"><?= $index + 1 ?></td>
                                    <td><span class="subject-code"><?= $escape($mon["ma_mon"]) ?></span></td>
                                    <td>
                                        <strong class="text-dark"><?= $escape($mon["ten_mon"]) ?></strong>
                                        <?php if (trim((string) ($mon["mo_ta"] ?? "")) !== ""): ?>
                                            <small class="d-block text-secondary"><?= nl2br($escape($mon["mo_ta"])) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($giao_vien_mon): ?>
                                            <ul class="list-unstyled mb-0 small">
                                                <?php foreach ($giao_vien_mon as $giao_vien): ?>
                                                    <li><i class="bi bi-person-check text-primary me-1" aria-hidden="true"></i><?= $escape($giao_vien["ho_ten"]) ?> <span class="text-secondary">(<?= $escape($giao_vien["ten_dang_nhap"]) ?>)</span></li>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php else: ?>
                                            <span class="text-secondary small">Chưa phân công</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center"><?= (int) $mon["so_cau_hoi"] ?></td>
                                    <td class="text-center"><?= (int) $mon["so_de_thi"] ?></td>
                                    <td class="text-center"><?= (int) $mon["so_ky_thi"] ?></td>
                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm" role="group" aria-label="Thao tác môn học">
                                            <button type="button" class="btn btn-outline-primary btn-sua-mon"
                                                    data-bs-toggle="modal" data-bs-target="#modalSuaMon"
                                                    data-id="<?= $mon_id ?>" data-ma="<?= $escape($mon["ma_mon"]) ?>"
                                                    data-ten="<?= $escape($mon["ten_mon"]) ?>" data-mota="<?= $escape($mon["mo_ta"] ?? "") ?>"
                                                    title="Sửa môn học"><i class="bi bi-pencil-square" aria-hidden="true"></i></button>
                                            <?php if ($co_lien_ket): ?>
                                                <button type="button" class="btn btn-outline-secondary" disabled
                                                        title="Không thể xóa vì môn học đang có dữ liệu liên quan"><i class="bi bi-shield-lock" aria-hidden="true"></i></button>
                                            <?php else: ?>
                                                <button type="button" class="btn btn-outline-danger btn-xoa-mon"
                                                        data-bs-toggle="modal" data-bs-target="#modalXoaMon"
                                                        data-id="<?= $mon_id ?>" data-ten="<?= $escape($mon["ten_mon"]) ?>"
                                                        title="Xóa môn học"><i class="bi bi-trash3" aria-hidden="true"></i></button>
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

    <div class="modal fade" id="modalThemMon" tabindex="-1" aria-labelledby="modalThemMonTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="quan_ly_mon_hoc.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="them">
                    <div class="modal-header bg-light"><h2 class="modal-title h6 fw-bold text-navy" id="modalThemMonTitle"><i class="bi bi-plus-circle-fill me-1 text-primary"></i>THÊM MÔN HỌC</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                    <div class="modal-body">
                        <div class="mb-3"><label for="them_ma_mon" class="form-label small fw-semibold">Mã môn <span class="text-danger">*</span></label><input class="form-control" id="them_ma_mon" name="ma_mon" maxlength="20" required></div>
                        <div class="mb-3"><label for="them_ten_mon" class="form-label small fw-semibold">Tên môn học <span class="text-danger">*</span></label><input class="form-control" id="them_ten_mon" name="ten_mon" maxlength="100" required></div>
                        <div><label for="them_mo_ta" class="form-label small fw-semibold">Mô tả</label><textarea class="form-control" id="them_mo_ta" name="mo_ta" rows="3"></textarea></div>
                    </div>
                    <div class="modal-footer bg-light"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy</button><button type="submit" class="btn btn-primary btn-sm fw-semibold">Lưu môn học</button></div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalSuaMon" tabindex="-1" aria-labelledby="modalSuaMonTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="quan_ly_mon_hoc.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="sua">
                    <input type="hidden" name="mon_hoc_id" id="sua_mon_hoc_id">
                    <div class="modal-header bg-light"><h2 class="modal-title h6 fw-bold text-navy" id="modalSuaMonTitle"><i class="bi bi-pencil-square me-1 text-primary"></i>SỬA MÔN HỌC</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                    <div class="modal-body">
                        <div class="mb-3"><label for="sua_ma_mon" class="form-label small fw-semibold">Mã môn <span class="text-danger">*</span></label><input class="form-control" id="sua_ma_mon" name="ma_mon" maxlength="20" required></div>
                        <div class="mb-3"><label for="sua_ten_mon" class="form-label small fw-semibold">Tên môn học <span class="text-danger">*</span></label><input class="form-control" id="sua_ten_mon" name="ten_mon" maxlength="100" required></div>
                        <div><label for="sua_mo_ta" class="form-label small fw-semibold">Mô tả</label><textarea class="form-control" id="sua_mo_ta" name="mo_ta" rows="3"></textarea></div>
                    </div>
                    <div class="modal-footer bg-light"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy</button><button type="submit" class="btn btn-primary btn-sm fw-semibold">Cập nhật</button></div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalXoaMon" tabindex="-1" aria-labelledby="modalXoaMonTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="quan_ly_mon_hoc.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="xoa">
                    <input type="hidden" name="mon_hoc_id" id="xoa_mon_hoc_id">
                    <div class="modal-header bg-danger-subtle"><h2 class="modal-title h6 fw-bold text-danger" id="modalXoaMonTitle"><i class="bi bi-exclamation-triangle-fill me-1"></i>XÁC NHẬN XÓA</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                    <div class="modal-body">Bạn có chắc muốn xóa môn học <strong id="xoa_ten_mon" class="text-danger"></strong>? Máy chủ sẽ kiểm tra dữ liệu liên quan trước khi xóa.</div>
                    <div class="modal-footer bg-light"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy</button><button type="submit" class="btn btn-danger btn-sm fw-semibold">Xác nhận xóa</button></div>
                </form>
            </div>
        </div>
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
            document.querySelectorAll('.btn-sua-mon').forEach(function (button) {
                button.addEventListener('click', function () {
                    document.getElementById('sua_mon_hoc_id').value = this.getAttribute('data-id');
                    document.getElementById('sua_ma_mon').value = this.getAttribute('data-ma');
                    document.getElementById('sua_ten_mon').value = this.getAttribute('data-ten');
                    document.getElementById('sua_mo_ta').value = this.getAttribute('data-mota');
                });
            });
            document.querySelectorAll('.btn-xoa-mon').forEach(function (button) {
                button.addEventListener('click', function () {
                    document.getElementById('xoa_mon_hoc_id').value = this.getAttribute('data-id');
                    document.getElementById('xoa_ten_mon').textContent = this.getAttribute('data-ten');
                });
            });
        });
    </script>
</body>
</html>
