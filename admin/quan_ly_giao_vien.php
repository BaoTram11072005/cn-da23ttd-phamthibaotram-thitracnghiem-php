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
require_once __DIR__ . "/../include/ho_tro_dat_lai_mat_khau.php";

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
    !isset($_SESSION["csrf_quan_ly_giao_vien"])
    || !is_string($_SESSION["csrf_quan_ly_giao_vien"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_quan_ly_giao_vien"]) !== 1
) {
    $_SESSION["csrf_quan_ly_giao_vien"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_quan_ly_giao_vien"];

// 3. Lấy thông báo flash
$thong_bao = $_SESSION["thong_bao_gv"] ?? "";
$loai_thong_bao = $_SESSION["loai_thong_bao_gv"] ?? "info";
unset($_SESSION["thong_bao_gv"], $_SESSION["loai_thong_bao_gv"]);

// Chỉ dùng cho nhánh cấp mã: hiển thị ngay trong phản hồi POST, không lưu vào session.
$thong_bao_truc_tiep = "";
$ket_qua_cap_ma = null;

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};

// 4. Lấy danh sách toàn bộ môn học để phục vụ form và lọc
try {
    $stmt_mon = $conn->query("SELECT id, ma_mon, ten_mon FROM mon_hoc ORDER BY ten_mon ASC");
    $danh_sach_mon = $stmt_mon->fetchAll();
    $tap_hop_mon_hop_le = array_column($danh_sach_mon, "id");
} catch (PDOException $e) {
    error_log("Error loading subjects: " . $e->getMessage());
    $danh_sach_mon = [];
    $tap_hop_mon_hop_le = [];
}

// ── XỬ LÝ POST (THÊM / SỬA / PHÂN CÔNG MÔN HỌC) ─────────────────────────────
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = $_POST["hanh_dong"] ?? "";

    if (!is_string($token_gui_len) || !hash_equals($csrf_token, $token_gui_len)) {
        $_SESSION["thong_bao_gv"] = "Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.";
        $_SESSION["loai_thong_bao_gv"] = "danger";
        header("Location: quan_ly_giao_vien.php");
        exit;
    }

    // Helper: trích xuất danh sách ID môn học hợp lệ từ POST
    $trich_xuat_mon_hoc_ids = static function ($raw_ids, array $valid_ids): array {
        if (!is_array($raw_ids)) {
            return [];
        }
        $result = [];
        foreach ($raw_ids as $val) {
            $int_val = filter_var($val, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
            if ($int_val !== false && in_array($int_val, $valid_ids, true)) {
                $result[] = $int_val;
            }
        }
        return array_values(array_unique($result));
    };

    // ─────────────────────────────────────────────────────────────────────────
    // THAO TÁC 1: THÊM GIÁO VIÊN MỚI
    // ─────────────────────────────────────────────────────────────────────────
    if ($hanh_dong === "them") {
        $ho_ten = trim((string) ($_POST["ho_ten"] ?? ""));
        $ten_dang_nhap = trim((string) ($_POST["ten_dang_nhap"] ?? ""));
        $email = trim((string) ($_POST["email"] ?? ""));
        $mat_khau = (string) ($_POST["mat_khau"] ?? "");
        $trang_thai_duyet = (string) ($_POST["trang_thai_duyet"] ?? "da_duyet");
        $mon_hoc_ids = $trich_xuat_mon_hoc_ids($_POST["mon_hoc_ids"] ?? [], $tap_hop_mon_hop_le);

        if (!in_array($trang_thai_duyet, ["da_duyet", "cho_duyet", "tu_choi"], true)) {
            $trang_thai_duyet = "da_duyet";
        }

        if ($ho_ten === "" || $ten_dang_nhap === "" || $email === "" || $mat_khau === "") {
            $_SESSION["thong_bao_gv"] = "Vui lòng điền đầy đủ tất cả các trường thông tin bắt buộc.";
            $_SESSION["loai_thong_bao_gv"] = "danger";
        } elseif (mb_strlen($ho_ten, "UTF-8") > 100) {
            $_SESSION["thong_bao_gv"] = "Họ tên giáo viên không được vượt quá 100 ký tự.";
            $_SESSION["loai_thong_bao_gv"] = "danger";
        } elseif (mb_strlen($ten_dang_nhap, "UTF-8") > 50) {
            $_SESSION["thong_bao_gv"] = "Tên đăng nhập không được vượt quá 50 ký tự.";
            $_SESSION["loai_thong_bao_gv"] = "danger";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION["thong_bao_gv"] = "Địa chỉ email không đúng định dạng chuẩn.";
            $_SESSION["loai_thong_bao_gv"] = "danger";
        } elseif (strlen($mat_khau) < 6) {
            $_SESSION["thong_bao_gv"] = "Mật khẩu ban đầu phải có độ dài từ 6 ký tự trở lên.";
            $_SESSION["loai_thong_bao_gv"] = "danger";
        } else {
            try {
                // Kiểm tra trùng tên đăng nhập
                $stmt = $conn->prepare("SELECT id FROM nguoi_dung WHERE ten_dang_nhap = :ten_dang_nhap LIMIT 1");
                $stmt->execute(["ten_dang_nhap" => $ten_dang_nhap]);
                if ($stmt->fetch()) {
                    $_SESSION["thong_bao_gv"] = "Tên đăng nhập đã tồn tại trong hệ thống. Vui lòng chọn tên khác.";
                    $_SESSION["loai_thong_bao_gv"] = "danger";
                } else {
                    // Kiểm tra trùng email
                    $stmt = $conn->prepare("SELECT id FROM nguoi_dung WHERE email = :email LIMIT 1");
                    $stmt->execute(["email" => $email]);
                    if ($stmt->fetch()) {
                        $_SESSION["thong_bao_gv"] = "Địa chỉ email đã được sử dụng bởi một tài khoản khác.";
                        $_SESSION["loai_thong_bao_gv"] = "danger";
                    } else {
                        // Bắt đầu transaction thêm tài khoản và phân công môn học
                        $conn->beginTransaction();

                        $mat_khau_hash = password_hash($mat_khau, PASSWORD_DEFAULT);
                        $stmt_insert = $conn->prepare(
                            "INSERT INTO nguoi_dung (ho_ten, ten_dang_nhap, email, mat_khau, vai_tro, trang_thai_duyet)
                             VALUES (:ho_ten, :ten_dang_nhap, :email, :mat_khau, 'giaovien', :trang_thai_duyet)"
                        );
                        $stmt_insert->bindValue(":ho_ten", $ho_ten, PDO::PARAM_STR);
                        $stmt_insert->bindValue(":ten_dang_nhap", $ten_dang_nhap, PDO::PARAM_STR);
                        $stmt_insert->bindValue(":email", $email, PDO::PARAM_STR);
                        $stmt_insert->bindValue(":mat_khau", $mat_khau_hash, PDO::PARAM_STR);
                        $stmt_insert->bindValue(":trang_thai_duyet", $trang_thai_duyet, PDO::PARAM_STR);
                        $stmt_insert->execute();

                        $new_teacher_id = (int) $conn->lastInsertId();

                        // Phân công môn học nếu có
                        if (!empty($mon_hoc_ids)) {
                            $stmt_gvmh = $conn->prepare(
                                "INSERT INTO giao_vien_mon_hoc (giao_vien_id, mon_hoc_id)
                                 VALUES (:giao_vien_id, :mon_hoc_id)"
                            );
                            foreach ($mon_hoc_ids as $m_id) {
                                $stmt_gvmh->execute([
                                    "giao_vien_id" => $new_teacher_id,
                                    "mon_hoc_id" => $m_id,
                                ]);
                            }
                        }

                        $conn->commit();

                        $so_mon = count($mon_hoc_ids);
                        $_SESSION["thong_bao_gv"] = "Đã thêm thành công tài khoản giáo viên: {$ho_ten} (" . ($so_mon > 0 ? "được phân công {$so_mon} môn học" : "chưa phân công môn học") . ").";
                        $_SESSION["loai_thong_bao_gv"] = "success";
                    }
                }
            } catch (PDOException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                error_log("Error adding teacher: " . $e->getMessage());
                $_SESSION["thong_bao_gv"] = "Không thể thêm giáo viên lúc này. Chi tiết lỗi đã được ghi nhật ký hệ thống.";
                $_SESSION["loai_thong_bao_gv"] = "danger";
            }
        }
        header("Location: quan_ly_giao_vien.php");
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // THAO TÁC 2: CHỈNH SỬA THÔNG TIN & PHÂN CÔNG MÔN HỌC
    // ─────────────────────────────────────────────────────────────────────────
    if ($hanh_dong === "sua") {
        $teacher_id_raw = $_POST["giao_vien_id"] ?? null;
        $teacher_id = filter_var($teacher_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);

        $ho_ten = trim((string) ($_POST["ho_ten"] ?? ""));
        $email = trim((string) ($_POST["email"] ?? ""));
        $trang_thai_duyet = (string) ($_POST["trang_thai_duyet"] ?? "da_duyet");
        $mat_khau_moi = (string) ($_POST["mat_khau_moi"] ?? "");
        $mon_hoc_ids = $trich_xuat_mon_hoc_ids($_POST["mon_hoc_ids"] ?? [], $tap_hop_mon_hop_le);

        if (!in_array($trang_thai_duyet, ["da_duyet", "cho_duyet", "tu_choi"], true)) {
            $trang_thai_duyet = "da_duyet";
        }

        if ($teacher_id === false) {
            $_SESSION["thong_bao_gv"] = "Mã giáo viên không hợp lệ.";
            $_SESSION["loai_thong_bao_gv"] = "danger";
        } elseif ($ho_ten === "" || $email === "") {
            $_SESSION["thong_bao_gv"] = "Họ tên và email giáo viên không được để trống.";
            $_SESSION["loai_thong_bao_gv"] = "danger";
        } elseif (mb_strlen($ho_ten, "UTF-8") > 100) {
            $_SESSION["thong_bao_gv"] = "Họ tên không được vượt quá 100 ký tự.";
            $_SESSION["loai_thong_bao_gv"] = "danger";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION["thong_bao_gv"] = "Địa chỉ email không đúng định dạng.";
            $_SESSION["loai_thong_bao_gv"] = "danger";
        } elseif ($mat_khau_moi !== "" && strlen($mat_khau_moi) < 6) {
            $_SESSION["thong_bao_gv"] = "Mật khẩu mới nếu thay đổi phải có ít nhất 6 ký tự.";
            $_SESSION["loai_thong_bao_gv"] = "danger";
        } else {
            try {
                // Kiểm tra xem giáo viên có tồn tại hay không
                $stmt = $conn->prepare("SELECT id FROM nguoi_dung WHERE id = :id AND vai_tro = 'giaovien' LIMIT 1");
                $stmt->execute(["id" => $teacher_id]);
                if (!$stmt->fetch()) {
                    $_SESSION["thong_bao_gv"] = "Tài khoản giáo viên không tồn tại trong hệ thống.";
                    $_SESSION["loai_thong_bao_gv"] = "danger";
                } else {
                    // Kiểm tra email có trùng với tài khoản khác không
                    $stmt = $conn->prepare("SELECT id FROM nguoi_dung WHERE email = :email AND id != :id LIMIT 1");
                    $stmt->execute(["email" => $email, "id" => $teacher_id]);
                    if ($stmt->fetch()) {
                        $_SESSION["thong_bao_gv"] = "Địa chỉ email đã được sử dụng bởi một tài khoản khác.";
                        $_SESSION["loai_thong_bao_gv"] = "danger";
                    } else {
                        // Bắt đầu transaction cập nhật thông tin và danh sách môn học
                        $conn->beginTransaction();

                        if ($mat_khau_moi !== "") {
                            $hash = password_hash($mat_khau_moi, PASSWORD_DEFAULT);
                            $stmt_up = $conn->prepare(
                                "UPDATE nguoi_dung
                                 SET ho_ten = :ho_ten,
                                     email = :email,
                                     trang_thai_duyet = :trang_thai_duyet,
                                     mat_khau = :mat_khau
                                 WHERE id = :id AND vai_tro = 'giaovien'"
                            );
                            $stmt_up->execute([
                                "ho_ten" => $ho_ten,
                                "email" => $email,
                                "trang_thai_duyet" => $trang_thai_duyet,
                                "mat_khau" => $hash,
                                "id" => $teacher_id,
                            ]);
                        } else {
                            $stmt_up = $conn->prepare(
                                "UPDATE nguoi_dung
                                 SET ho_ten = :ho_ten,
                                     email = :email,
                                     trang_thai_duyet = :trang_thai_duyet
                                 WHERE id = :id AND vai_tro = 'giaovien'"
                            );
                            $stmt_up->execute([
                                "ho_ten" => $ho_ten,
                                "email" => $email,
                                "trang_thai_duyet" => $trang_thai_duyet,
                                "id" => $teacher_id,
                            ]);
                        }

                        // Cập nhật phân công môn học trong bảng giao_vien_mon_hoc
                        $stmt_del = $conn->prepare("DELETE FROM giao_vien_mon_hoc WHERE giao_vien_id = :id");
                        $stmt_del->execute(["id" => $teacher_id]);

                        if (!empty($mon_hoc_ids)) {
                            $stmt_ins = $conn->prepare(
                                "INSERT INTO giao_vien_mon_hoc (giao_vien_id, mon_hoc_id)
                                 VALUES (:giao_vien_id, :mon_hoc_id)"
                            );
                            foreach ($mon_hoc_ids as $m_id) {
                                $stmt_ins->execute([
                                    "giao_vien_id" => $teacher_id,
                                    "mon_hoc_id" => $m_id,
                                ]);
                            }
                        }

                        $conn->commit();

                        $_SESSION["thong_bao_gv"] = "Đã cập nhật thành công thông tin và phân công môn học cho giáo viên: {$ho_ten}.";
                        $_SESSION["loai_thong_bao_gv"] = "success";
                    }
                }
            } catch (PDOException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                error_log("Error updating teacher: " . $e->getMessage());
                $_SESSION["thong_bao_gv"] = "Không thể cập nhật giáo viên lúc này. Chi tiết lỗi đã được ghi lại.";
                $_SESSION["loai_thong_bao_gv"] = "danger";
            }
        }
        header("Location: quan_ly_giao_vien.php");
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // THAO TÁC 3: PHÂN CÔNG MÔN HỌC NHANH (CHUYÊN BIỆT)
    // ─────────────────────────────────────────────────────────────────────────
    if ($hanh_dong === "phan_cong_mon") {
        $teacher_id_raw = $_POST["giao_vien_id"] ?? null;
        $teacher_id = filter_var($teacher_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        $mon_hoc_ids = $trich_xuat_mon_hoc_ids($_POST["mon_hoc_ids"] ?? [], $tap_hop_mon_hop_le);

        if ($teacher_id === false) {
            $_SESSION["thong_bao_gv"] = "Mã giáo viên không hợp lệ.";
            $_SESSION["loai_thong_bao_gv"] = "danger";
        } else {
            try {
                $stmt = $conn->prepare("SELECT ho_ten FROM nguoi_dung WHERE id = :id AND vai_tro = 'giaovien' LIMIT 1");
                $stmt->execute(["id" => $teacher_id]);
                $gv = $stmt->fetch();
                if (!$gv) {
                    $_SESSION["thong_bao_gv"] = "Tài khoản giáo viên không tồn tại.";
                    $_SESSION["loai_thong_bao_gv"] = "danger";
                } else {
                    $conn->beginTransaction();

                    $stmt_del = $conn->prepare("DELETE FROM giao_vien_mon_hoc WHERE giao_vien_id = :id");
                    $stmt_del->execute(["id" => $teacher_id]);

                    if (!empty($mon_hoc_ids)) {
                        $stmt_ins = $conn->prepare(
                            "INSERT INTO giao_vien_mon_hoc (giao_vien_id, mon_hoc_id)
                             VALUES (:giao_vien_id, :mon_hoc_id)"
                        );
                        foreach ($mon_hoc_ids as $m_id) {
                            $stmt_ins->execute([
                                "giao_vien_id" => $teacher_id,
                                "mon_hoc_id" => $m_id,
                            ]);
                        }
                    }

                    $conn->commit();

                    $so_mon = count($mon_hoc_ids);
                    $_SESSION["thong_bao_gv"] = "Đã cập nhật phân công môn học thành công cho giáo viên {$gv['ho_ten']} ({$so_mon} môn học).";
                    $_SESSION["loai_thong_bao_gv"] = "success";
                }
            } catch (PDOException $e) {
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
                error_log("Error assigning subjects: " . $e->getMessage());
                $_SESSION["thong_bao_gv"] = "Không thể phân công môn học lúc này. Vui lòng thử lại sau.";
                $_SESSION["loai_thong_bao_gv"] = "danger";
            }
        }
        header("Location: quan_ly_giao_vien.php");
        exit;
    }

    // 4. Cấp mã đặt lại mật khẩu. Mã chỉ hiện trong chính phản hồi POST này:
    //    không redirect, không ghi session, không ghi log, nên F5 sẽ cấp mã mới chứ không lặp lại mã cũ.
    if ($hanh_dong === "cap_ma") {
        $gv_can_cap = filter_var($_POST["giao_vien_id"] ?? "", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);

        if (!$gv_can_cap) {
            $thong_bao_truc_tiep = "Mã giáo viên không hợp lệ. Chưa có mã nào được cấp.";
        } else {
            if (!headers_sent()) {
                header("Cache-Control: private, no-store, max-age=0, must-revalidate");
                header("Pragma: no-cache");
                header("Expires: 0");
            }

            try {
                $ghi_chu = isset($_POST["ghi_chu_xac_minh"]) && is_string($_POST["ghi_chu_xac_minh"])
                    ? trim($_POST["ghi_chu_xac_minh"])
                    : "";

                $ket_qua = dmk_cap_ma($conn, $gv_can_cap, (int) $admin["id"], $ghi_chu === "" ? null : $ghi_chu);

                if ($ket_qua["thanh_cong"]) {
                    $ket_qua_cap_ma = $ket_qua;
                    try {
                        dmk_don_ve_sinh($conn);
                    } catch (Throwable $e) {
                        error_log("Don ve sinh yeu cau dat lai mat khau (gv) that bai: " . $e->getMessage());
                    }
                } else {
                    switch ($ket_qua["ma_loi"]) {
                        case "qua_nong":
                            $thong_bao_truc_tiep = "Vừa cấp mã cho tài khoản này. Hãy chờ khoảng "
                                . (int) $ket_qua["so_dong_nho_con_lai"] . " giây rồi cấp lại (mã cũ vẫn còn hiệu lực).";
                            break;
                        case "khong_cap_ma_cho_admin":
                            $thong_bao_truc_tiep = "Giao diện này không cấp mã cho tài khoản quản trị. Tài khoản Admin phải xử lý theo quy trình riêng của bộ phận kỹ thuật.";
                            break;
                        case "khong_tim_thay_tai_khoan":
                            $thong_bao_truc_tiep = "Tài khoản cần cấp mã không tồn tại. Chưa có mã nào được tạo.";
                            break;
                        default:
                            $thong_bao_truc_tiep = "Chưa cấp được mã lúc này. Vui lòng thử lại sau.";
                            break;
                    }
                }
            } catch (Throwable $e) {
                error_log("Cap ma dat lai mat khau (giao vien) that bai: " . $e->getMessage());
                $thong_bao_truc_tiep = "Chưa cấp được mã lúc này. Vui lòng thử lại sau.";
            }
        }
    }
}

// ── BỘ LỌC VÀ TÌM KIẾM (GET) ────────────────────────────────────────────────
$tu_khoa = trim((string) ($_GET["tu_khoa"] ?? ""));
$loc_trang_thai = trim((string) ($_GET["trang_thai"] ?? ""));
$loc_mon_hoc = trim((string) ($_GET["mon_hoc"] ?? ""));

$loc_mon_id = null;
if ($loc_mon_hoc !== "" && $loc_mon_hoc !== "chua_phan_mon") {
    $loc_mon_id = filter_var($loc_mon_hoc, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    if ($loc_mon_id === false) {
        $loc_mon_id = null;
    }
}

// ── TRUY VẤN DANH SÁCH GIÁO VIÊN ─────────────────────────────────────────────
$sql = "
    SELECT u.id, u.ho_ten, u.anh_dai_dien, u.ten_dang_nhap, u.email, u.trang_thai_duyet, u.ngay_tao,
           GROUP_CONCAT(DISTINCT m.ten_mon ORDER BY m.ten_mon SEPARATOR ', ') AS danh_sach_mon,
           GROUP_CONCAT(DISTINCT m.id ORDER BY m.id SEPARATOR ',') AS danh_sach_mon_id,
           (SELECT COUNT(*) FROM de_thi dt WHERE dt.giao_vien_id = u.id) AS so_de_thi,
           (SELECT COUNT(*) FROM cau_hoi ch WHERE ch.giao_vien_id = u.id) AS so_cau_hoi
    FROM nguoi_dung u
    LEFT JOIN giao_vien_mon_hoc gvmh ON gvmh.giao_vien_id = u.id
    LEFT JOIN mon_hoc m ON m.id = gvmh.mon_hoc_id
    WHERE u.vai_tro = 'giaovien'
";

$params = [];

if ($tu_khoa !== "") {
    $sql .= " AND (u.ho_ten LIKE :tk1 OR u.email LIKE :tk2 OR u.ten_dang_nhap LIKE :tk3)";
    $gia_tri_tu_khoa = "%" . $tu_khoa . "%";
    $params["tk1"] = $gia_tri_tu_khoa;
    $params["tk2"] = $gia_tri_tu_khoa;
    $params["tk3"] = $gia_tri_tu_khoa;
}

if (in_array($loc_trang_thai, ["da_duyet", "cho_duyet", "tu_choi"], true)) {
    $sql .= " AND u.trang_thai_duyet = :trang_thai";
    $params["trang_thai"] = $loc_trang_thai;
}

if ($loc_mon_id !== null) {
    $sql .= " AND EXISTS (SELECT 1 FROM giao_vien_mon_hoc gvmh2 WHERE gvmh2.giao_vien_id = u.id AND gvmh2.mon_hoc_id = :loc_mon_id)";
    $params["loc_mon_id"] = $loc_mon_id;
} elseif ($loc_mon_hoc === "chua_phan_mon") {
    $sql .= " AND NOT EXISTS (SELECT 1 FROM giao_vien_mon_hoc gvmh2 WHERE gvmh2.giao_vien_id = u.id)";
}

$sql .= " GROUP BY u.id, u.ho_ten, u.ten_dang_nhap, u.email, u.trang_thai_duyet, u.ngay_tao
          ORDER BY (u.trang_thai_duyet = 'cho_duyet') DESC, u.id DESC";

try {
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $danh_sach_giao_vien = $stmt->fetchAll();

    // ── THỐNG KÊ NHANH (KPIS) TỪ CSDL ─────────────────────────────────────────
    $tong_so_gv = (int) $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'giaovien'")->fetchColumn();
    $so_gv_da_duyet = (int) $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'giaovien' AND trang_thai_duyet = 'da_duyet'")->fetchColumn();
    $so_gv_cho_duyet = (int) $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'giaovien' AND trang_thai_duyet = 'cho_duyet'")->fetchColumn();
    $so_gv_tu_choi = (int) $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'giaovien' AND trang_thai_duyet = 'tu_choi'")->fetchColumn();
    $so_gv_da_phan_mon = (int) $conn->query(
    "SELECT COUNT(DISTINCT giao_vien_id) 
         FROM giao_vien_mon_hoc gvmh
         INNER JOIN nguoi_dung u ON u.id = gvmh.giao_vien_id
         WHERE u.vai_tro = 'giaovien'"
    )->fetchColumn();
} catch (PDOException $e) {
    error_log("Error loading teachers list: " . $e->getMessage());
    $danh_sach_giao_vien = [];
    $tong_so_gv = 0;
    $so_gv_da_duyet = 0;
    $so_gv_cho_duyet = 0;
    $so_gv_tu_choi = 0;
    $so_gv_da_phan_mon = 0;
}

// Hàm hiển thị badge trạng thái
$tao_badge_trang_thai = static function (string $trang_thai): array {
    switch ($trang_thai) {
        case "da_duyet":
            return ["Đã phê duyệt", "badge bg-success-subtle text-success border border-success-subtle"];
        case "cho_duyet":
            return ["Chờ phê duyệt", "badge bg-warning-subtle text-warning-emphasis border border-warning-subtle"];
        case "tu_choi":
            return ["Đã từ chối", "badge bg-danger-subtle text-danger border border-danger-subtle"];
        default:
            return ["Chưa xác định", "badge bg-secondary-subtle text-secondary border border-secondary-subtle"];
    }
};

$trang_hien_tai = "quan_ly_giao_vien.php";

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
    <title>Quản lý Giáo viên | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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

        .avatar-initial {
            display: inline-grid;
            width: 38px;
            height: 38px;
            place-items: center;
            border-radius: 50%;
            background: #e0f2fe;
            color: #0284c7;
            font-weight: 700;
            font-size: 14px;
            border: 1px solid #bae6fd;
            flex-shrink: 0;
        }

        .avatar-initial.profile-avatar-image {
            display: block;
            object-fit: cover;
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

        .subject-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 8px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            background: #eef6ff;
            color: #0d6efd;
            border: 1px solid #cce3fd;
            margin: 2px;
            white-space: nowrap;
        }

        .subject-checkbox-box {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 8px 12px;
            background: #f8fafc;
            transition: all .15s ease;
            height: 100%;
        }
        .subject-checkbox-box:hover {
            border-color: #93c5fd;
            background: #eff6ff;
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
                        <li class="breadcrumb-item active" aria-current="page">Quản lý giáo viên</li>
                    </ol>
                </nav>
                <h1 class="h5 fw-bold text-navy mb-0">
                    <i class="bi bi-person-badge-fill me-2 text-primary" aria-hidden="true"></i>QUẢN LÝ TÀI KHOẢN GIÁO VIÊN &amp; PHÂN CÔNG MÔN HỌC
                </h1>
                <p class="text-secondary small mb-0 mt-1">
                    Quản lý danh sách giáo viên, phân công môn giảng dạy, theo dõi học liệu đề thi và trạng thái phê duyệt.
                </p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#modalThemGiaoVien">
                    <i class="bi bi-person-plus-fill me-1" aria-hidden="true"></i>Thêm giáo viên mới
                </button>
                <a href="duyet_giao_vien.php" class="btn btn-outline-warning text-dark btn-sm fw-semibold">
                    <i class="bi bi-person-check-fill me-1" aria-hidden="true"></i>Duyệt giáo viên
                    <?php if ($so_gv_cho_duyet > 0): ?>
                        <span class="badge text-bg-danger ms-1"><?= $so_gv_cho_duyet ?> chờ duyệt</span>
                    <?php endif; ?>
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
        <?php if ($thong_bao_truc_tiep !== ""): ?>
            <div class="alert alert-danger alert-dismissible fade show small shadow-sm" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i><?= $escape($thong_bao_truc_tiep) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button>
            </div>
        <?php endif; ?>
        <?php if ($ket_qua_cap_ma !== null): ?>
            <section class="reveal-card mb-3" id="panelMaCap" role="alert" aria-live="assertive">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                    <div>
                        <p class="reveal-eyebrow mb-1">MÃ KHÔI PHỤC — CHỈ HIỆN MỘT LẦN</p>
                        <h2 class="h6 fw-bold text-navy mb-0">Cấp cho: <?= $escape($ket_qua_cap_ma["ho_ten"]) ?></h2>
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm btn-an-ma text-nowrap">
                        <i class="bi bi-eye-slash me-1" aria-hidden="true"></i>Ẩn mã
                    </button>
                </div>

                <div class="reveal-code"><?= $escape($ket_qua_cap_ma["ma"]) ?></div>

                <ul class="reveal-notes">
                    <li>Hết hạn lúc <strong><?= $escape(dmk_hien_thi_gio($ket_qua_cap_ma["thoi_gian_het_han"])) ?></strong> (30 phút kể từ khi cấp) và chỉ dùng được <strong>đúng một lần</strong>.</li>
                    <li>Đọc trực tiếp cho giáo viên. Không chụp màn hình, không gửi mã qua tin nhắn hay email.</li>
                    <li>Tải lại trang này sẽ <strong>cấp mã mới và mã đang hiển thị bị vô hiệu hóa</strong>. Bấm "Ẩn mã" ngay sau khi đọc xong.</li>
                    <li>Giáo viên nhập mã ở trang đặt lại mật khẩu và tự đặt mật khẩu mới — bạn không biết mật khẩu đó.</li>
                </ul>
            </section>
        <?php endif; ?>

        <!-- CẢNH BÁO NẾU CÓ GIÁO VIÊN CHỜ DUYỆT -->
        <?php if ($so_gv_cho_duyet > 0): ?>
            <div class="alert alert-warning border-warning-subtle shadow-sm d-flex flex-wrap align-items-center justify-content-between gap-2 p-3 mb-4 rounded-3" role="status">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-hourglass-split fs-5 text-warning-emphasis" aria-hidden="true"></i>
                    <span>Có <strong><?= $so_gv_cho_duyet ?></strong> giáo viên mới đăng ký đang chờ phê duyệt để kích hoạt tài khoản.</span>
                </div>
                <a class="btn btn-warning btn-sm fw-bold px-3" href="duyet_giao_vien.php">
                    <i class="bi bi-arrow-right-circle-fill me-1" aria-hidden="true"></i>Xem và Duyệt ngay
                </a>
            </div>
        <?php endif; ?>

        <!-- 4 Ô THỐNG KÊ NHANH (KPIS) -->
        <section aria-labelledby="kpiHeading" class="mb-4">
            <h2 id="kpiHeading" class="visually-hidden">Thống kê nhanh giáo viên</h2>
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <div class="stat-card-kpi">
                        <div>
                            <div class="kpi-label">Tổng số giáo viên</div>
                            <div class="kpi-num"><?= number_format($tong_so_gv, 0, ",", ".") ?></div>
                        </div>
                        <div class="kpi-icon bg-primary-subtle text-primary">
                            <i class="bi bi-person-badge-fill" aria-hidden="true"></i>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stat-card-kpi">
                        <div>
                            <div class="kpi-label">Đã phê duyệt</div>
                            <div class="kpi-num text-success"><?= number_format($so_gv_da_duyet, 0, ",", ".") ?></div>
                        </div>
                        <div class="kpi-icon bg-success-subtle text-success">
                            <i class="bi bi-check2-circle" aria-hidden="true"></i>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stat-card-kpi">
                        <div>
                            <div class="kpi-label">Chờ phê duyệt</div>
                            <div class="kpi-num text-warning"><?= number_format($so_gv_cho_duyet, 0, ",", ".") ?></div>
                        </div>
                        <div class="kpi-icon bg-warning-subtle text-warning">
                            <i class="bi bi-hourglass-split" aria-hidden="true"></i>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-3">
                    <div class="stat-card-kpi">
                        <div>
                            <div class="kpi-label">Đã phân công môn</div>
                            <div class="kpi-num text-info"><?= number_format($so_gv_da_phan_mon, 0, ",", ".") ?></div>
                        </div>
                        <div class="kpi-icon bg-info-subtle text-info">
                            <i class="bi bi-book-half" aria-hidden="true"></i>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- THANH TÌM KIẾM VÀ BỘ LỌC -->
        <section class="filter-card" aria-label="Bộ lọc và tìm kiếm">
            <form method="GET" action="quan_ly_giao_vien.php" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="tu_khoa" class="form-label small fw-semibold text-secondary mb-1">
                        <i class="bi bi-search me-1"></i>Tìm kiếm giáo viên
                    </label>
                    <input type="text" class="form-control form-control-sm" id="tu_khoa" name="tu_khoa"
                           placeholder="Nhập họ tên, email hoặc username..." value="<?= $escape($tu_khoa) ?>">
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label for="trang_thai" class="form-label small fw-semibold text-secondary mb-1">
                        <i class="bi bi-shield-check me-1"></i>Trạng thái tài khoản
                    </label>
                    <select class="form-select form-select-sm" id="trang_thai" name="trang_thai">
                        <option value="">-- Tất cả trạng thái --</option>
                        <option value="da_duyet" <?= $loc_trang_thai === "da_duyet" ? "selected" : "" ?>>Đã phê duyệt</option>
                        <option value="cho_duyet" <?= $loc_trang_thai === "cho_duyet" ? "selected" : "" ?>>Chờ phê duyệt</option>
                        <option value="tu_choi" <?= $loc_trang_thai === "tu_choi" ? "selected" : "" ?>>Đã từ chối</option>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-3">
                    <label for="mon_hoc" class="form-label small fw-semibold text-secondary mb-1">
                        <i class="bi bi-book me-1"></i>Môn học phân công
                    </label>
                    <select class="form-select form-select-sm" id="mon_hoc" name="mon_hoc">
                        <option value="">-- Tất cả môn học --</option>
                        <option value="chua_phan_mon" <?= $loc_mon_hoc === "chua_phan_mon" ? "selected" : "" ?>>[!] Chưa phân công môn</option>
                        <?php foreach ($danh_sach_mon as $mon): ?>
                            <option value="<?= (int) $mon["id"] ?>" <?= (string) $mon["id"] === $loc_mon_hoc ? "selected" : "" ?>>
                                <?= $escape($mon["ten_mon"]) ?> (<?= $escape($mon["ma_mon"]) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                        <i class="bi bi-funnel-fill me-1"></i>Lọc
                    </button>
                    <?php if ($tu_khoa !== "" || $loc_trang_thai !== "" || $loc_mon_hoc !== ""): ?>
                        <a href="quan_ly_giao_vien.php" class="btn btn-outline-secondary btn-sm" title="Xóa bộ lọc">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <!-- BẢNG DANH SÁCH GIÁO VIÊN -->
        <section class="table-custom-card" aria-labelledby="teacherListHeading">
            <div class="d-flex flex-wrap align-items-center justify-content-between p-3 border-bottom bg-light">
                <h2 id="teacherListHeading" class="h6 fw-bold mb-0 text-navy">
                    <i class="bi bi-card-list me-1 text-primary"></i>DANH SÁCH GIÁO VIÊN
                    <span class="badge text-bg-primary rounded-pill ms-2"><?= count($danh_sach_giao_vien) ?></span>
                </h2>
                <div class="text-secondary small">
                    Hiển thị thông tin thực tế từ MySQL · Sử dụng phân quyền Admin
                </div>
            </div>

            <?php if (empty($danh_sach_giao_vien)): ?>
                <div class="text-center py-5 text-secondary">
                    <i class="bi bi-person-x d-block fs-1 text-muted mb-2" aria-hidden="true"></i>
                    <p class="mb-0">Không tìm thấy giáo viên nào phù hợp với điều kiện tìm kiếm.</p>
                    <small>Vui lòng thử điều chỉnh lại bộ lọc hoặc từ khóa.</small>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light small text-secondary">
                            <tr>
                                <th scope="col" style="width: 45px;" class="text-center">STT</th>
                                <th scope="col" style="min-width: 220px;">Giáo viên</th>
                                <th scope="col" style="min-width: 180px;">Email liên hệ</th>
                                <th scope="col" style="min-width: 220px;">Môn học phân công</th>
                                <th scope="col" style="min-width: 130px;" class="text-center">Học liệu đã tạo</th>
                                <th scope="col" style="min-width: 130px;" class="text-center">Trạng thái</th>
                                <th scope="col" style="min-width: 120px;" class="text-center">Ngày tạo</th>
                                <th scope="col" style="min-width: 160px;" class="text-end">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($danh_sach_giao_vien as $index => $gv): ?>
                                <?php
                                $badge_info = $tao_badge_trang_thai((string) $gv["trang_thai_duyet"]);
                                $ten_hien_thi_avatar = mb_strtoupper(trim((string) $gv["ho_ten"]), "UTF-8");
                                $so_de = (int) ($gv["so_de_thi"] ?? 0);
                                $so_ch = (int) ($gv["so_cau_hoi"] ?? 0);
                                $cac_mon_array = !empty($gv["danh_sach_mon"]) ? explode(", ", $gv["danh_sach_mon"]) : [];
                                $mon_ids_string = (string) ($gv["danh_sach_mon_id"] ?? "");
                                ?>
                                <tr>
                                    <td class="text-center text-secondary small"><?= $index + 1 ?></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <?= hien_thi_avatar_giao_vien(
                                                isset($gv["anh_dai_dien"]) ? (string) $gv["anh_dai_dien"] : null,
                                                $ten_hien_thi_avatar,
                                                "avatar-initial"
                                            ) ?>
                                            <div>
                                                <div class="fw-bold text-navy"><?= $escape($gv["ho_ten"]) ?></div>
                                                <div class="text-secondary small">
                                                    <i class="bi bi-person me-1"></i><?= $escape($gv["ten_dang_nhap"]) ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if (!empty($gv["email"])): ?>
                                            <a href="mailto:<?= $escape($gv["email"]) ?>" class="text-decoration-none small text-primary">
                                                <i class="bi bi-envelope me-1"></i><?= $escape($gv["email"]) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted small">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (empty($cac_mon_array)): ?>
                                            <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle small">
                                                <i class="bi bi-exclamation-circle me-1"></i>Chưa phân công môn
                                            </span>
                                        <?php else: ?>
                                            <div class="d-flex flex-wrap align-items-center">
                                                <?php foreach ($cac_mon_array as $ten_mon): ?>
                                                    <span class="subject-badge">
                                                        <i class="bi bi-journal-bookmark me-1"></i><?= $escape($ten_mon) ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-inline-flex flex-column gap-1 small">
                                            <span class="badge bg-light text-dark border" title="Số đề thi đã biên soạn">
                                                <i class="bi bi-file-earmark-text me-1 text-primary"></i><strong><?= $so_de ?></strong> đề thi
                                            </span>
                                            <span class="badge bg-light text-dark border" title="Số câu hỏi đã tạo trong ngân hàng">
                                                <i class="bi bi-question-circle me-1 text-success"></i><strong><?= $so_ch ?></strong> câu hỏi
                                            </span>
                                        </div>
                                    </td>
                                    <td class="text-center">
                                        <span class="<?= $badge_info[1] ?> px-2 py-1 small">
                                            <?= $badge_info[0] ?>
                                        </span>
                                        <?php if ($gv["trang_thai_duyet"] === "cho_duyet"): ?>
                                            <div class="mt-1">
                                                <a href="duyet_giao_vien.php" class="btn btn-warning btn-xs py-0 px-2 fw-semibold" style="font-size: 11px;">
                                                    <i class="bi bi-check2"></i> Duyệt ngay
                                                </a>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center text-secondary small">
                                        <?= !empty($gv["ngay_tao"]) ? date("d/m/Y", strtotime($gv["ngay_tao"])) : "—" ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm" role="group" aria-label="Thao tác giáo viên">
                                            <!-- Nút Phân công môn học -->
                                            <button type="button" class="btn btn-outline-info btn-phan-cong"
                                                    title="Phân công môn học giảng dạy"
                                                    data-bs-toggle="modal" data-bs-target="#modalPhanCongMon"
                                                    data-id="<?= (int) $gv["id"] ?>"
                                                    data-hoten="<?= $escape($gv["ho_ten"]) ?>"
                                                    data-subjects="<?= $escape($mon_ids_string) ?>">
                                                <i class="bi bi-book-fill"></i>
                                            </button>
                                            <!-- Nút Chỉnh sửa thông tin -->
                                            <button type="button" class="btn btn-outline-primary btn-sua-gv"
                                                    title="Chỉnh sửa thông tin giáo viên"
                                                    data-bs-toggle="modal" data-bs-target="#modalSuaGiaoVien"
                                                    data-id="<?= (int) $gv["id"] ?>"
                                                    data-hoten="<?= $escape($gv["ho_ten"]) ?>"
                                                    data-username="<?= $escape($gv["ten_dang_nhap"]) ?>"
                                                    data-email="<?= $escape($gv["email"] ?? "") ?>"
                                                    data-trangthai="<?= $escape($gv["trang_thai_duyet"]) ?>"
                                                    data-subjects="<?= $escape($mon_ids_string) ?>"
                                                    data-sode="<?= $so_de ?>"
                                                    data-socauhoi="<?= $so_ch ?>">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                            <!-- Nút Cấp mã đặt lại mật khẩu -->
                                            <button type="button" class="btn btn-outline-warning btn-cap-ma"
                                                    title="Cấp mã đặt lại mật khẩu, chỉ dùng sau khi đã xác minh danh tính trực tiếp"
                                                    data-bs-toggle="modal" data-bs-target="#modalCapMaDatLaiMatKhau"
                                                    data-id="<?= (int) $gv["id"] ?>"
                                                    data-hoten="<?= $escape($gv["ho_ten"]) ?>"
                                                    data-username="<?= $escape($gv["ten_dang_nhap"]) ?>">
                                                <i class="bi bi-key-fill"></i>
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

        <!-- LƯU Ý VỀ PHÂN QUYỀN VÀ BẢO VỆ DỮ LIỆU -->
        <div class="mt-4 p-3 bg-white border rounded-3 small text-secondary">
            <div class="d-flex align-items-start gap-2">
                <i class="bi bi-shield-check text-primary fs-5 mt-n1" aria-hidden="true"></i>
                <div>
                    <strong class="text-navy">Nguyên tắc bảo vệ dữ liệu và ngân hàng đề thi:</strong>
                    Để bảo toàn tính toàn vẹn của ngân hàng câu hỏi, đề thi và kết quả làm bài của học sinh THPT, tài khoản giáo viên không bị xóa vĩnh viễn khỏi CSDL. Nếu giáo viên chuyển công tác hoặc tạm dừng giảng dạy, Quản trị viên vui lòng chuyển trạng thái sang <strong>"Đã từ chối"</strong> để vô hiệu hóa quyền đăng nhập của tài khoản đó.
                </div>
            </div>
        </div>
    </main>

    <!-- MODAL 1: THÊM GIÁO VIÊN MỚI -->
    <div class="modal fade" id="modalThemGiaoVien" tabindex="-1" aria-labelledby="modalThemGiaoVienTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="quan_ly_giao_vien.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="them">

                    <div class="modal-header bg-light">
                        <h2 class="modal-title h6 fw-bold mb-0 text-navy" id="modalThemGiaoVienTitle">
                            <i class="bi bi-person-plus-fill me-1 text-primary"></i>THÊM TÀI KHOẢN GIÁO VIÊN MỚI
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label for="them_ho_ten" class="form-label small fw-semibold">Họ và tên giáo viên <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="them_ho_ten" name="ho_ten" required maxlength="100" placeholder="Ví dụ: Nguyễn Văn A">
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="them_ten_dang_nhap" class="form-label small fw-semibold">Tên đăng nhập <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="them_ten_dang_nhap" name="ten_dang_nhap" required maxlength="50" placeholder="Ví dụ: gv_nguyenvana">
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label for="them_email" class="form-label small fw-semibold">Địa chỉ Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control form-control-sm" id="them_email" name="email" required maxlength="100" placeholder="email@truongthpt.edu.vn">
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="them_mat_khau" class="form-label small fw-semibold">Mật khẩu ban đầu <span class="text-danger">*</span></label>
                                <input type="password" class="form-control form-control-sm" id="them_mat_khau" name="mat_khau" required minlength="6" placeholder="Tối thiểu 6 ký tự">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="them_trang_thai_duyet" class="form-label small fw-semibold">Trạng thái tài khoản ban đầu</label>
                            <select class="form-select form-select-sm" id="them_trang_thai_duyet" name="trang_thai_duyet">
                                <option value="da_duyet" selected>Đã phê duyệt (Có thể đăng nhập ngay)</option>
                                <option value="cho_duyet">Chờ phê duyệt (Cần duyệt sau)</option>
                                <option value="tu_choi">Từ chối (Tạm khóa tài khoản)</option>
                            </select>
                        </div>

                        <!-- PHÂN CÔNG MÔN HỌC BAN ĐẦU -->
                        <div class="mb-2">
                            <label class="form-label small fw-semibold text-primary d-flex align-items-center justify-content-between">
                                <span><i class="bi bi-book-half me-1"></i>Phân công môn học giảng dạy</span>
                                <small class="text-secondary fw-normal">Có thể chọn một hoặc nhiều môn</small>
                            </label>
                            <div class="row g-2 p-2 border rounded-3 bg-light">
                                <?php foreach ($danh_sach_mon as $mon): ?>
                                    <div class="col-12 col-sm-6 col-md-4">
                                        <div class="subject-checkbox-box">
                                            <div class="form-check form-check-inline m-0">
                                                <input class="form-check-input" type="checkbox" name="mon_hoc_ids[]"
                                                       id="them_mon_<?= (int) $mon["id"] ?>" value="<?= (int) $mon["id"] ?>">
                                                <label class="form-check-label small fw-medium" for="them_mon_<?= (int) $mon["id"] ?>">
                                                    <?= $escape($mon["ten_mon"]) ?>
                                                    <span class="text-secondary" style="font-size: 10px;">(<?= $escape($mon["ma_mon"]) ?>)</span>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-primary btn-sm fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>Lưu tài khoản giáo viên
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL 2: CHỈNH SỬA THÔNG TIN & PHÂN CÔNG MÔN HỌC -->
    <div class="modal fade" id="modalSuaGiaoVien" tabindex="-1" aria-labelledby="modalSuaGiaoVienTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="quan_ly_giao_vien.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="sua">
                    <input type="hidden" name="giao_vien_id" id="sua_giao_vien_id" value="">

                    <div class="modal-header bg-light">
                        <h2 class="modal-title h6 fw-bold mb-0 text-navy" id="modalSuaGiaoVienTitle">
                            <i class="bi bi-pencil-square me-1 text-primary"></i>CHỈNH SỬA THÔNG TIN GIÁO VIÊN
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <!-- CẢNH BÁO NẾU GIÁO VIÊN ĐÃ CÓ HỌC LIỆU -->
                        <div id="sua_alert_hoclieu" class="alert alert-info py-2 px-3 small d-none" role="note">
                            <i class="bi bi-info-circle-fill me-1"></i>Giáo viên này hiện đã có <strong id="sua_text_sode">0</strong> đề thi và <strong id="sua_text_socauhoi">0</strong> câu hỏi trong hệ thống.
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label for="sua_ten_dang_nhap" class="form-label small fw-semibold text-secondary">Tên đăng nhập (Cố định)</label>
                                <input type="text" class="form-control form-control-sm bg-light" id="sua_ten_dang_nhap" readonly>
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="sua_email" class="form-label small fw-semibold">Địa chỉ Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control form-control-sm" id="sua_email" name="email" required maxlength="100">
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-md-6">
                                <label for="sua_ho_ten" class="form-label small fw-semibold">Họ và tên giáo viên <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="sua_ho_ten" name="ho_ten" required maxlength="100">
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="sua_trang_thai_duyet" class="form-label small fw-semibold">Trạng thái tài khoản</label>
                                <select class="form-select form-select-sm" id="sua_trang_thai_duyet" name="trang_thai_duyet">
                                    <option value="da_duyet">Đã phê duyệt (Được phép đăng nhập)</option>
                                    <option value="cho_duyet">Chờ phê duyệt</option>
                                    <option value="tu_choi">Đã từ chối (Vô hiệu hóa quyền truy cập)</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="sua_mat_khau_moi" class="form-label small fw-semibold">Đặt lại mật khẩu mới (Nếu cần)</label>
                            <input type="password" class="form-control form-control-sm" id="sua_mat_khau_moi" name="mat_khau_moi" minlength="6" placeholder="Để trống nếu giữ nguyên mật khẩu cũ">
                            <small class="text-secondary">Chỉ nhập khi giáo viên quên mật khẩu hoặc yêu cầu cấp lại.</small>
                        </div>

                        <!-- CẬP NHẬT PHÂN CÔNG MÔN HỌC -->
                        <div class="mb-2">
                            <label class="form-label small fw-semibold text-primary d-flex align-items-center justify-content-between">
                                <span><i class="bi bi-book-half me-1"></i>Phân công môn học giảng dạy</span>
                                <small class="text-secondary fw-normal">Đánh dấu chọn các môn giáo viên phụ trách</small>
                            </label>
                            <div class="row g-2 p-2 border rounded-3 bg-light">
                                <?php foreach ($danh_sach_mon as $mon): ?>
                                    <div class="col-12 col-sm-6 col-md-4">
                                        <div class="subject-checkbox-box">
                                            <div class="form-check form-check-inline m-0">
                                                <input class="form-check-input sua-mon-checkbox" type="checkbox" name="mon_hoc_ids[]"
                                                       id="sua_mon_<?= (int) $mon["id"] ?>" value="<?= (int) $mon["id"] ?>">
                                                <label class="form-check-label small fw-medium" for="sua_mon_<?= (int) $mon["id"] ?>">
                                                    <?= $escape($mon["ten_mon"]) ?>
                                                    <span class="text-secondary" style="font-size: 10px;">(<?= $escape($mon["ma_mon"]) ?>)</span>
                                                </label>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-primary btn-sm fw-semibold">
                            <i class="bi bi-check2-circle me-1"></i>Cập nhật thông tin
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL 3: PHÂN CÔNG MÔN HỌC NHANH -->
    <div class="modal fade" id="modalPhanCongMon" tabindex="-1" aria-labelledby="modalPhanCongMonTitle" aria-hidden="true">
        <div class="modal-dialog modal-md modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="quan_ly_giao_vien.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="phan_cong_mon">
                    <input type="hidden" name="giao_vien_id" id="pc_giao_vien_id" value="">

                    <div class="modal-header bg-light">
                        <h2 class="modal-title h6 fw-bold mb-0 text-navy" id="modalPhanCongMonTitle">
                            <i class="bi bi-book-fill me-1 text-info"></i>PHÂN CÔNG MÔN HỌC GIẢNG DẠY
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <div class="p-2 mb-3 bg-light border rounded-3 small">
                            Giáo viên: <strong class="text-primary" id="pc_ten_giao_vien">—</strong>
                        </div>

                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <span class="small fw-semibold text-secondary">Chọn các môn học phụ trách:</span>
                            <div class="btn-group btn-group-sm">
                                <button type="button" class="btn btn-outline-secondary py-0 px-2" style="font-size: 11px;" id="btn_chon_tat_ca_pc">Chọn tất cả</button>
                                <button type="button" class="btn btn-outline-secondary py-0 px-2" style="font-size: 11px;" id="btn_bo_chon_pc">Bỏ chọn</button>
                            </div>
                        </div>

                        <div class="row g-2 p-2 border rounded-3 bg-light">
                            <?php foreach ($danh_sach_mon as $mon): ?>
                                <div class="col-12 col-sm-6">
                                    <div class="subject-checkbox-box">
                                        <div class="form-check m-0">
                                            <input class="form-check-input pc-mon-checkbox" type="checkbox" name="mon_hoc_ids[]"
                                                   id="pc_mon_<?= (int) $mon["id"] ?>" value="<?= (int) $mon["id"] ?>">
                                            <label class="form-check-label small fw-medium" for="pc_mon_<?= (int) $mon["id"] ?>">
                                                <?= $escape($mon["ten_mon"]) ?>
                                                <span class="text-secondary" style="font-size: 10px;">(<?= $escape($mon["ma_mon"]) ?>)</span>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-info btn-sm text-white fw-semibold">
                            <i class="bi bi-save2 me-1"></i>Lưu phân công môn học
                        </button>
                    </div>
                </form>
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

    <!-- MODAL: CẤP MÃ ĐẶT LẠI MẬT KHẨU -->
    <div class="modal fade" id="modalCapMaDatLaiMatKhau" tabindex="-1" aria-labelledby="modalCapMaTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="post" action="quan_ly_giao_vien.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="cap_ma">
                    <input type="hidden" name="giao_vien_id" id="cap_ma_giao_vien_id" value="">

                    <div class="modal-header border-0 pb-0">
                        <h2 class="modal-title h6 fw-bold text-navy" id="modalCapMaTitle">
                            <i class="bi bi-key-fill me-2 text-warning" aria-hidden="true"></i>Cấp mã đặt lại mật khẩu
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body pt-2">
                        <p class="small text-secondary mb-2">Tài khoản nhận mã:</p>
                        <div class="bg-light border rounded-3 p-3 mb-3 small">
                            <div><span class="fw-semibold">Họ tên:</span> <span id="cap_ma_text_hoten" class="text-navy fw-bold"></span></div>
                            <div><span class="fw-semibold">Tên đăng nhập:</span> <span id="cap_ma_text_tendangnhap" class="font-monospace"></span></div>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" id="cap_ma_da_xac_minh" required>
                            <label class="form-check-label small" for="cap_ma_da_xac_minh">
                                Tôi đã <strong>xác minh danh tính trực tiếp</strong> với giáo viên này (thẻ công chức hoặc quyết định của nhà trường) trước khi cấp mã.
                            </label>
                        </div>

                        <label class="form-label small fw-semibold text-secondary mb-1" for="cap_ma_ghi_chu">
                            Ghi chú cách xác minh <span class="fw-normal text-muted">(không bắt buộc)</span>
                        </label>
                        <textarea class="form-control form-control-sm" id="cap_ma_ghi_chu" name="ghi_chu_xac_minh" rows="2"
                                  maxlength="255" placeholder="Ví dụ: Xác minh qua hiệu trưởng."></textarea>
                        <p class="small text-muted mt-2 mb-0">
                            Không ghi số căn cước hay bất kỳ mật khẩu nào vào ô này. Ghi chú chỉ lưu nội bộ, không hiển thị cho giáo viên.
                        </p>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-warning btn-sm fw-semibold">
                            <i class="bi bi-key me-1" aria-hidden="true"></i>Cấp mã và hiển thị một lần
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // 1. Điền dữ liệu vào Modal Chỉnh sửa thông tin giáo viên
            document.querySelectorAll('.btn-sua-gv').forEach(function (button) {
                button.addEventListener('click', function () {
                    const id = this.getAttribute('data-id');
                    const hoten = this.getAttribute('data-hoten');
                    const username = this.getAttribute('data-username');
                    const email = this.getAttribute('data-email');
                    const trangthai = this.getAttribute('data-trangthai');
                    const subjectsStr = this.getAttribute('data-subjects') || '';
                    const sode = parseInt(this.getAttribute('data-sode') || '0', 10);
                    const socauhoi = parseInt(this.getAttribute('data-socauhoi') || '0', 10);

                    document.getElementById('sua_giao_vien_id').value = id;
                    document.getElementById('sua_ho_ten').value = hoten;
                    document.getElementById('sua_ten_dang_nhap').value = username;
                    document.getElementById('sua_email').value = email;
                    document.getElementById('sua_trang_thai_duyet').value = trangthai;
                    document.getElementById('sua_mat_khau_moi').value = '';

                    const alertHocLieu = document.getElementById('sua_alert_hoclieu');
                    if (sode > 0 || socauhoi > 0) {
                        document.getElementById('sua_text_sode').textContent = sode;
                        document.getElementById('sua_text_socauhoi').textContent = socauhoi;
                        alertHocLieu.classList.remove('d-none');
                    } else {
                        alertHocLieu.classList.add('d-none');
                    }

                    // Reset và check các môn học của giáo viên
                    const subjectIds = subjectsStr.split(',').filter(Boolean);
                    document.querySelectorAll('.sua-mon-checkbox').forEach(function (cb) {
                        cb.checked = subjectIds.includes(cb.value);
                    });
                });
            });

            // 2. Điền dữ liệu vào Modal Phân công môn học nhanh
            document.querySelectorAll('.btn-phan-cong').forEach(function (button) {
                button.addEventListener('click', function () {
                    const id = this.getAttribute('data-id');
                    const hoten = this.getAttribute('data-hoten');
                    const subjectsStr = this.getAttribute('data-subjects') || '';

                    document.getElementById('pc_giao_vien_id').value = id;
                    document.getElementById('pc_ten_giao_vien').textContent = hoten;

                    const subjectIds = subjectsStr.split(',').filter(Boolean);
                    document.querySelectorAll('.pc-mon-checkbox').forEach(function (cb) {
                        cb.checked = subjectIds.includes(cb.value);
                    });
                });
            });

            // 3. Phím tắt Chọn tất cả / Bỏ chọn trong modal Phân công môn học
            const btnChonTatCa = document.getElementById('btn_chon_tat_ca_pc');
            if (btnChonTatCa) {
                btnChonTatCa.addEventListener('click', function () {
                    document.querySelectorAll('.pc-mon-checkbox').forEach(function (cb) {
                        cb.checked = true;
                    });
                });
            }

            const btnBoChon = document.getElementById('btn_bo_chon_pc');
            if (btnBoChon) {
                btnBoChon.addEventListener('click', function () {
                    document.querySelectorAll('.pc-mon-checkbox').forEach(function (cb) {
                        cb.checked = false;
                    });
                });
            }

            // 4. Điền dữ liệu vào Modal Cấp mã đặt lại mật khẩu
            document.querySelectorAll('.btn-cap-ma').forEach(function (button) {
                button.addEventListener('click', function () {
                    document.getElementById('cap_ma_giao_vien_id').value = this.getAttribute('data-id');
                    document.getElementById('cap_ma_text_hoten').textContent = this.getAttribute('data-hoten');
                    document.getElementById('cap_ma_text_tendangnhap').textContent = this.getAttribute('data-username');
                    document.getElementById('cap_ma_da_xac_minh').checked = false;
                    document.getElementById('cap_ma_ghi_chu').value = '';
                });
            });

            document.querySelectorAll('.btn-an-ma').forEach(function (button) {
                button.addEventListener('click', function () {
                    document.getElementById('panelMaCap').classList.add('d-none');
                });
            });
        });
    </script>
</body>
</html>
