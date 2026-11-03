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
require_once __DIR__ . "/../include/ho_tro_dat_lai_mat_khau.php";

$ho_ten_admin = (string) ($_SESSION["ho_ten"] ?? "Quản trị viên");

// Xác thực lại quyền admin trong CSDL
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

// Khởi tạo CSRF token
if (
    !isset($_SESSION["csrf_quan_ly_hoc_sinh"])
    || !is_string($_SESSION["csrf_quan_ly_hoc_sinh"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_quan_ly_hoc_sinh"]) !== 1
) {
    $_SESSION["csrf_quan_ly_hoc_sinh"] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION["csrf_quan_ly_hoc_sinh"];

$thong_bao = $_SESSION["thong_bao_hs"] ?? "";
$loai_thong_bao = $_SESSION["loai_thong_bao_hs"] ?? "info";
unset($_SESSION["thong_bao_hs"], $_SESSION["loai_thong_bao_hs"]);

// Chỉ dùng cho nhánh cấp mã: hiển thị ngay trong phản hồi POST, không lưu vào session.
$thong_bao_truc_tiep = "";
$ket_qua_cap_ma = null;

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};

// ── XỬ LÝ POST (THÊM / SỬA / PHÂN LỚP) ──────────────────────────────────
if (($_SERVER["REQUEST_METHOD"] ?? "") === "POST") {
    $token_gui_len = $_POST["csrf_token"] ?? "";
    $hanh_dong = $_POST["hanh_dong"] ?? "";

    if (!is_string($token_gui_len) || !hash_equals($csrf_token, $token_gui_len)) {
        $_SESSION["thong_bao_hs"] = "Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng thử lại.";
        $_SESSION["loai_thong_bao_hs"] = "danger";
        header("Location: quan_ly_hoc_sinh.php");
        exit;
    }

    // 1. Thêm học sinh mới
    if ($hanh_dong === "them") {
        $ho_ten = trim($_POST["ho_ten"] ?? "");
        $ten_dang_nhap = trim($_POST["ten_dang_nhap"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $mat_khau = $_POST["mat_khau"] ?? "";
        $lop_hoc_id_raw = $_POST["lop_hoc_id"] ?? "";

        $lop_hoc_id_hop_le = is_string($lop_hoc_id_raw)
            && ($lop_hoc_id_raw === "" || filter_var($lop_hoc_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) !== false);
        $lop_hoc_id = $lop_hoc_id_raw === ""
            ? null
            : ($lop_hoc_id_hop_le ? (int) $lop_hoc_id_raw : null);

        if (!$lop_hoc_id_hop_le) {
            $_SESSION["thong_bao_hs"] = "Mã lớp học không hợp lệ. Vui lòng chọn lại lớp.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } elseif ($ho_ten === "" || $ten_dang_nhap === "" || $email === "" || $mat_khau === "") {
            $_SESSION["thong_bao_hs"] = "Vui lòng nhập đầy đủ tất cả các trường bắt buộc.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } elseif (mb_strlen($ho_ten, "UTF-8") > 100) {
            $_SESSION["thong_bao_hs"] = "Họ tên không được vượt quá 100 ký tự.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } elseif (mb_strlen($ten_dang_nhap, "UTF-8") > 50) {
            $_SESSION["thong_bao_hs"] = "Tên đăng nhập không được vượt quá 50 ký tự.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION["thong_bao_hs"] = "Địa chỉ email không đúng định dạng.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } elseif (strlen($mat_khau) < 6) {
            $_SESSION["thong_bao_hs"] = "Mật khẩu ban đầu phải có ít nhất 6 ký tự.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } else {
            try {
                if ($lop_hoc_id !== null) {
                    $stmt_lop = $conn->prepare("SELECT id FROM lop_hoc WHERE id = :id LIMIT 1");
                    $stmt_lop->execute(["id" => $lop_hoc_id]);
                    if (!$stmt_lop->fetch()) {
                        $_SESSION["thong_bao_hs"] = "Lớp học đã chọn không tồn tại. Vui lòng chọn lại lớp.";
                        $_SESSION["loai_thong_bao_hs"] = "danger";
                        header("Location: quan_ly_hoc_sinh.php");
                        exit;
                    }
                }

                // Kiểm tra trùng tên đăng nhập
                $stmt = $conn->prepare("SELECT id FROM nguoi_dung WHERE ten_dang_nhap = :ten_dang_nhap LIMIT 1");
                $stmt->execute(["ten_dang_nhap" => $ten_dang_nhap]);
                if ($stmt->fetch()) {
                    $_SESSION["thong_bao_hs"] = "Tên đăng nhập đã được sử dụng. Vui lòng chọn tên khác.";
                    $_SESSION["loai_thong_bao_hs"] = "danger";
                } else {
                    // Kiểm tra trùng email
                    $stmt = $conn->prepare("SELECT id FROM nguoi_dung WHERE email = :email LIMIT 1");
                    $stmt->execute(["email" => $email]);
                    if ($stmt->fetch()) {
                        $_SESSION["thong_bao_hs"] = "Địa chỉ email đã được sử dụng bởi một tài khoản khác.";
                        $_SESSION["loai_thong_bao_hs"] = "danger";
                    } else {
                        // Thêm mới tài khoản học sinh
                        $mat_khau_hash = password_hash($mat_khau, PASSWORD_DEFAULT);
                        $stmt = $conn->prepare(
                            "INSERT INTO nguoi_dung (ho_ten, ten_dang_nhap, email, mat_khau, vai_tro, lop_hoc_id, trang_thai_duyet)
                             VALUES (:ho_ten, :ten_dang_nhap, :email, :mat_khau, 'hocsinh', :lop_hoc_id, 'da_duyet')"
                        );
                        $stmt->bindValue(":ho_ten", $ho_ten, PDO::PARAM_STR);
                        $stmt->bindValue(":ten_dang_nhap", $ten_dang_nhap, PDO::PARAM_STR);
                        $stmt->bindValue(":email", $email, PDO::PARAM_STR);
                        $stmt->bindValue(":mat_khau", $mat_khau_hash, PDO::PARAM_STR);
                        $stmt->bindValue(":lop_hoc_id", $lop_hoc_id, $lop_hoc_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                        $stmt->execute();

                        $_SESSION["thong_bao_hs"] = "Thêm mới học sinh \"{$ho_ten}\" thành công!";
                        $_SESSION["loai_thong_bao_hs"] = "success";
                    }
                }
            } catch (PDOException $e) {
                error_log("Error adding student: " . $e->getMessage());
                $_SESSION["thong_bao_hs"] = "Lỗi hệ thống khi thêm học sinh. Vui lòng thử lại.";
                $_SESSION["loai_thong_bao_hs"] = "danger";
            }
        }
        header("Location: quan_ly_hoc_sinh.php");
        exit;
    }

    // 2. Chỉnh sửa thông tin / Phân lớp học sinh
    if ($hanh_dong === "sua") {
        $hoc_sinh_id = filter_var($_POST["hoc_sinh_id"] ?? "", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
        $ho_ten = trim($_POST["ho_ten"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $mat_khau_moi = $_POST["mat_khau_moi"] ?? "";
        $lop_hoc_id_raw = $_POST["lop_hoc_id"] ?? "";

        $lop_hoc_id_hop_le = is_string($lop_hoc_id_raw)
            && ($lop_hoc_id_raw === "" || filter_var($lop_hoc_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]) !== false);
        $lop_hoc_id = $lop_hoc_id_raw === ""
            ? null
            : ($lop_hoc_id_hop_le ? (int) $lop_hoc_id_raw : null);

        if (!$hoc_sinh_id) {
            $_SESSION["thong_bao_hs"] = "Không tìm thấy thông tin học sinh cần chỉnh sửa.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } elseif (!$lop_hoc_id_hop_le) {
            $_SESSION["thong_bao_hs"] = "Mã lớp học không hợp lệ. Phân lớp hiện tại không bị thay đổi.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } elseif ($ho_ten === "" || $email === "") {
            $_SESSION["thong_bao_hs"] = "Họ tên và email không được để trống.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } elseif (mb_strlen($ho_ten, "UTF-8") > 100) {
            $_SESSION["thong_bao_hs"] = "Họ tên không được vượt quá 100 ký tự.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION["thong_bao_hs"] = "Địa chỉ email không đúng định dạng.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } elseif ($mat_khau_moi !== "" && strlen($mat_khau_moi) < 6) {
            $_SESSION["thong_bao_hs"] = "Mật khẩu mới phải có ít nhất 6 ký tự.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
        } else {
            try {
                if ($lop_hoc_id !== null) {
                    $stmt_lop = $conn->prepare("SELECT id FROM lop_hoc WHERE id = :id LIMIT 1");
                    $stmt_lop->execute(["id" => $lop_hoc_id]);
                    if (!$stmt_lop->fetch()) {
                        $_SESSION["thong_bao_hs"] = "Lớp học đã chọn không tồn tại. Phân lớp hiện tại không bị thay đổi.";
                        $_SESSION["loai_thong_bao_hs"] = "danger";
                        header("Location: quan_ly_hoc_sinh.php");
                        exit;
                    }
                }

                // Kiểm tra tài khoản có tồn tại và đúng vai trò hocsinh
                $stmt = $conn->prepare("SELECT id FROM nguoi_dung WHERE id = :id AND vai_tro = 'hocsinh' LIMIT 1");
                $stmt->execute(["id" => $hoc_sinh_id]);
                if (!$stmt->fetch()) {
                    $_SESSION["thong_bao_hs"] = "Tài khoản học sinh không tồn tại.";
                    $_SESSION["loai_thong_bao_hs"] = "danger";
                } else {
                    // Kiểm tra email có bị trùng với tài khoản khác không
                    $stmt = $conn->prepare("SELECT id FROM nguoi_dung WHERE email = :email AND id <> :id LIMIT 1");
                    $stmt->execute(["email" => $email, "id" => $hoc_sinh_id]);
                    if ($stmt->fetch()) {
                        $_SESSION["thong_bao_hs"] = "Email đã được sử dụng bởi một tài khoản khác.";
                        $_SESSION["loai_thong_bao_hs"] = "danger";
                    } else {
                        if ($mat_khau_moi !== "") {
                            $mat_khau_hash = password_hash($mat_khau_moi, PASSWORD_DEFAULT);
                            $stmt = $conn->prepare(
                                "UPDATE nguoi_dung
                                 SET ho_ten = :ho_ten, email = :email, lop_hoc_id = :lop_hoc_id, mat_khau = :mat_khau
                                 WHERE id = :id AND vai_tro = 'hocsinh'"
                            );
                            $stmt->bindValue(":mat_khau", $mat_khau_hash, PDO::PARAM_STR);
                        } else {
                            $stmt = $conn->prepare(
                                "UPDATE nguoi_dung
                                 SET ho_ten = :ho_ten, email = :email, lop_hoc_id = :lop_hoc_id
                                 WHERE id = :id AND vai_tro = 'hocsinh'"
                            );
                        }
                        $stmt->bindValue(":ho_ten", $ho_ten, PDO::PARAM_STR);
                        $stmt->bindValue(":email", $email, PDO::PARAM_STR);
                        $stmt->bindValue(":lop_hoc_id", $lop_hoc_id, $lop_hoc_id === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
                        $stmt->bindValue(":id", $hoc_sinh_id, PDO::PARAM_INT);
                        $stmt->execute();

                        $_SESSION["thong_bao_hs"] = "Đã cập nhật thông tin học sinh \"{$ho_ten}\" thành công!";
                        $_SESSION["loai_thong_bao_hs"] = "success";
                    }
                }
            } catch (PDOException $e) {
                error_log("Error updating student: " . $e->getMessage());
                $_SESSION["thong_bao_hs"] = "Lỗi hệ thống khi cập nhật học sinh. Vui lòng thử lại.";
                $_SESSION["loai_thong_bao_hs"] = "danger";
            }
        }
        header("Location: quan_ly_hoc_sinh.php");
        exit;
    }

    // 3. Xóa học sinh (chỉ xóa tài khoản học sinh chưa có bài làm)
    if ($hanh_dong === "xoa") {
        $hoc_sinh_id = filter_var($_POST["hoc_sinh_id"] ?? "", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);

        if (!$hoc_sinh_id) {
            $_SESSION["thong_bao_hs"] = "Mã học sinh cần xóa không hợp lệ. Không có tài khoản nào bị xóa.";
            $_SESSION["loai_thong_bao_hs"] = "danger";
            header("Location: quan_ly_hoc_sinh.php");
            exit;
        }

        $thong_bao_xoa = "Không thể xóa học sinh lúc này. Vui lòng thử lại sau.";
        $loai_thong_bao_xoa = "danger";

        try {
            $conn->beginTransaction();

            // Khóa dòng và kiểm tra lại quyền trong CSDL, không tin dữ liệu gửi lên từ form
            $stmt = $conn->prepare(
                "SELECT ho_ten, vai_tro FROM nguoi_dung WHERE id = :id LIMIT 1 FOR UPDATE"
            );
            $stmt->execute(["id" => $hoc_sinh_id]);
            $hoc_sinh = $stmt->fetch();

            if (!$hoc_sinh) {
                $thong_bao_xoa = "Tài khoản cần xóa không tồn tại hoặc đã bị xóa trước đó. Không có dữ liệu nào bị thay đổi.";
            } elseif ((string) $hoc_sinh["vai_tro"] !== "hocsinh") {
                $thong_bao_xoa = "Chức năng này chỉ xóa được tài khoản học sinh. Giáo viên và quản trị viên phải xử lý ở trang quản lý riêng.";
            } else {
                $stmt_bai = $conn->prepare("SELECT COUNT(*) FROM bai_lam WHERE hoc_sinh_id = :id");
                $stmt_bai->execute(["id" => $hoc_sinh_id]);
                $so_bai_lam = (int) $stmt_bai->fetchColumn();

                if ($so_bai_lam > 0) {
                    $thong_bao_xoa = "Không thể xóa học sinh đã tham gia kỳ thi vì cần bảo toàn lịch sử và kết quả thi.";
                } else {
                    $stmt_xoa = $conn->prepare("DELETE FROM nguoi_dung WHERE id = :id AND vai_tro = 'hocsinh'");
                    $stmt_xoa->execute(["id" => $hoc_sinh_id]);
                    $so_dong_bi_xoa = $stmt_xoa->rowCount();

                    if ($so_dong_bi_xoa !== 1) {
                        $thong_bao_xoa = "Xóa không thành công (hệ thống ghi nhận {$so_dong_bi_xoa} dòng bị ảnh hưởng, mong đợi đúng 1 dòng). Toàn bộ thay đổi đã được hoàn tác, dữ liệu vẫn an toàn.";
                    } else {
                        $conn->commit();
                        $thong_bao_xoa = "Đã xóa học sinh \"" . $hoc_sinh["ho_ten"] . "\" khỏi hệ thống. Tài khoản này chưa làm bài thi nào nên lịch sử và kết quả thi của các học sinh khác không bị ảnh hưởng.";
                        $loai_thong_bao_xoa = "success";
                    }
                }
            }
        } catch (PDOException $e) {
            error_log("Error deleting student: " . $e->getMessage());
            $thong_bao_xoa = "Không thể xóa học sinh lúc này. Dữ liệu có thể đang được liên kết với kỳ thi hoặc bài làm. Vui lòng thử lại sau.";
            $loai_thong_bao_xoa = "danger";
        }

        if ($conn->inTransaction()) {
            $conn->rollBack();
        }

        $_SESSION["thong_bao_hs"] = $thong_bao_xoa;
        $_SESSION["loai_thong_bao_hs"] = $loai_thong_bao_xoa;
        header("Location: quan_ly_hoc_sinh.php");
        exit;
    }

    // 4. Cấp mã đặt lại mật khẩu. Mã chỉ hiện trong chính phản hồi POST này:
    //    không redirect, không ghi session, không ghi log, nên F5 sẽ cấp mã mới chứ không lặp lại mã cũ.
    if ($hanh_dong === "cap_ma") {
        $hs_can_cap = filter_var($_POST["hoc_sinh_id"] ?? "", FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);

        if (!$hs_can_cap) {
            $thong_bao_truc_tiep = "Mã học sinh không hợp lệ. Chưa có mã nào được cấp.";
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

                $ket_qua = dmk_cap_ma($conn, $hs_can_cap, (int) $admin["id"], $ghi_chu === "" ? null : $ghi_chu);

                if ($ket_qua["thanh_cong"]) {
                    $ket_qua_cap_ma = $ket_qua;
                    try {
                        dmk_don_ve_sinh($conn);
                    } catch (Throwable $e) {
                        error_log("Don ve sinh yeu cau dat lai mat khau (hs) that bai: " . $e->getMessage());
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
                error_log("Cap ma dat lai mat khau (hoc sinh) that bai: " . $e->getMessage());
                $thong_bao_truc_tiep = "Chưa cấp được mã lúc này. Vui lòng thử lại sau.";
            }
        }
    }
}

// ── ĐỌC THAM SỐ BỘ LỌC & TÌM KIẾM ───────────────────────────────────────
$tu_khoa = trim($_GET["tu_khoa"] ?? "");
$lop_hoc_id_raw = $_GET["lop_hoc_id"] ?? "";

if ($lop_hoc_id_raw === "chua_xep") {
    $trang_thai_lop = "chua_xep";
    $lop_loc = null;
} else {
    $lop_loc = filter_var($lop_hoc_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    $lop_loc = $lop_loc === false ? null : $lop_loc;
    $trang_thai_lop = "";
}

$loi_tai_lop = false;
$loi_tai_hoc_sinh = false;

// Đọc danh sách lớp học để phục vụ bộ lọc và dropdown phân lớp
try {
    $stmt = $conn->query("SELECT id, ten_lop, khoi_lop, nam_hoc FROM lop_hoc ORDER BY CAST(khoi_lop AS UNSIGNED), ten_lop");
    $danh_sach_lop = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error loading classes: " . $e->getMessage());
    $loi_tai_lop = true;
    $danh_sach_lop = [];
}

// Xây dựng câu truy vấn danh sách học sinh
$sql = "SELECT u.id, u.ho_ten, u.ten_dang_nhap, u.email, u.lop_hoc_id, u.ngay_tao,
               l.ten_lop, l.khoi_lop, l.nam_hoc,
               (SELECT COUNT(*) FROM bai_lam bl WHERE bl.hoc_sinh_id = u.id) AS so_bai_thi
        FROM nguoi_dung u
        LEFT JOIN lop_hoc l ON l.id = u.lop_hoc_id
        WHERE u.vai_tro = 'hocsinh'";

$params = [];

if ($tu_khoa !== "") {
    $sql .= " AND (u.ho_ten LIKE :tu_khoa_hoten OR u.email LIKE :tu_khoa_email OR u.ten_dang_nhap LIKE :tu_khoa_tendangnhap)";
    $params["tu_khoa_hoten"] = "%" . $tu_khoa . "%";
    $params["tu_khoa_email"] = "%" . $tu_khoa . "%";
    $params["tu_khoa_tendangnhap"] = "%" . $tu_khoa . "%";
}

if ($lop_loc !== null) {
    $sql .= " AND u.lop_hoc_id = :lop_hoc_id";
    $params["lop_hoc_id"] = $lop_loc;
} elseif ($trang_thai_lop === "chua_xep") {
    $sql .= " AND u.lop_hoc_id IS NULL";
}

$sql .= " ORDER BY (u.lop_hoc_id IS NULL) DESC, l.khoi_lop ASC, l.ten_lop ASC, u.ho_ten ASC";

try {
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $danh_sach_hoc_sinh = $stmt->fetchAll();

    // Thống kê tổng số học sinh và số chưa xếp lớp
    $tong_so_hs = (int) $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'hocsinh'")->fetchColumn();
    $so_hs_chua_xep = (int) $conn->query("SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro = 'hocsinh' AND lop_hoc_id IS NULL")->fetchColumn();
} catch (PDOException $e) {
    error_log("Error loading students: " . $e->getMessage());
    $loi_tai_hoc_sinh = true;
    $danh_sach_hoc_sinh = [];
    $tong_so_hs = 0;
    $so_hs_chua_xep = 0;
}

$trang_hien_tai = "quan_ly_hoc_sinh.php";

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
    <title>Quản lý Học sinh | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <link rel="stylesheet" href="../tai_nguyen/css/_admin_header.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
        .avatar-initial { display: inline-grid; width: 36px; height: 36px; place-items: center; border-radius: 50%; background: #e0eeff; color: #0878f9; font-weight: 700; font-size: 14px; }
        .filter-card { border: 1px solid #e7edf6; border-radius: 12px; background: #fff; padding: 18px; margin-bottom: 20px; box-shadow: 0 3px 12px rgba(22, 53, 98, .03); }
    </style>
</head>
<body>
    <?php require __DIR__ . "/_header_admin.php"; ?>

    <main class="container page-container py-4">
        <!-- TIÊU ĐỀ TRANG VÀ THAO TÁC CHÍNH -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb small mb-1">
                        <li class="breadcrumb-item"><a href="index.php" class="text-decoration-none">Bảng điều khiển</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Quản lý học sinh</li>
                    </ol>
                </nav>
                <h1 class="h5 fw-bold text-navy mb-0">
                    <i class="bi bi-people-fill me-2 text-primary" aria-hidden="true"></i>QUẢN LÝ HỌC SINH
                </h1>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="badge text-bg-primary rounded-pill px-3 py-2">
                    <i class="bi bi-person-check me-1" aria-hidden="true"></i><?= count($danh_sach_hoc_sinh) ?> / <?= $tong_so_hs ?> học sinh
                </span>
                <?php if ($so_hs_chua_xep > 0): ?>
                    <span class="badge text-bg-warning rounded-pill px-3 py-2">
                        <i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i><?= $so_hs_chua_xep ?> chưa xếp lớp
                    </span>
                <?php endif; ?>
                <button class="btn btn-primary btn-sm fw-semibold" type="button" data-bs-toggle="modal" data-bs-target="#modalThemHocSinh">
                    <i class="bi bi-person-plus-fill me-1" aria-hidden="true"></i>Thêm học sinh mới
                </button>
            </div>
        </div>

        <?php if ($thong_bao !== ""): ?>
            <div class="alert alert-<?= $escape($loai_thong_bao) ?> alert-dismissible fade show small shadow-sm" role="status">
                <i class="bi bi-info-circle-fill me-2" aria-hidden="true"></i><?= $escape($thong_bao) ?>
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
                    <li>Đọc trực tiếp cho học sinh. Không chụp màn hình, không gửi mã qua tin nhắn hay email.</li>
                    <li>Tải lại trang này sẽ <strong>cấp mã mới và mã đang hiển thị bị vô hiệu hóa</strong>. Bấm "Ẩn mã" ngay sau khi đọc xong.</li>
                    <li>Học sinh nhập mã ở trang đặt lại mật khẩu và tự đặt mật khẩu mới — bạn không biết mật khẩu đó.</li>
                </ul>
            </section>
        <?php endif; ?>
        <?php if ($loi_tai_lop): ?>
            <div class="alert alert-danger small shadow-sm" role="alert">
                Không thể tải danh sách lớp học lúc này. Chức năng lọc và phân lớp có thể tạm thời không khả dụng.
            </div>
        <?php endif; ?>
        <?php if ($loi_tai_hoc_sinh): ?>
            <div class="alert alert-danger small shadow-sm" role="alert">
                Không thể tải danh sách học sinh lúc này. Vui lòng thử lại sau.
            </div>
        <?php endif; ?>

        <!-- THANH TÌM KIẾM VÀ BỘ LỌC -->
        <section class="filter-card" aria-label="Tìm kiếm và lọc học sinh">
            <form method="GET" action="quan_ly_hoc_sinh.php" class="row g-2 align-items-end">
                <div class="col-12 col-md-5">
                    <label for="tu_khoa" class="form-label small fw-semibold text-secondary mb-1">Tìm kiếm học sinh</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light text-secondary"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-control" id="tu_khoa" name="tu_khoa"
                               placeholder="Tìm theo họ tên, tên đăng nhập, email..."
                               value="<?= $escape($tu_khoa) ?>">
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-md-4">
                    <label for="lop_hoc_id" class="form-label small fw-semibold text-secondary mb-1">Lọc theo lớp học</label>
                    <select class="form-select form-select-sm" id="lop_hoc_id" name="lop_hoc_id">
                        <option value="">-- Tất cả lớp học --</option>
                        <option value="chua_xep" <?= $trang_thai_lop === "chua_xep" ? "selected" : "" ?>>Chưa xếp lớp</option>
                        <optgroup label="Khối 10">
                            <?php foreach ($danh_sach_lop as $lop): ?>
                                <?php if ($lop["khoi_lop"] === "10"): ?>
                                    <option value="<?= (int) $lop["id"] ?>" <?= $lop_loc === (int) $lop["id"] ? "selected" : "" ?>>
                                        Lớp <?= $escape($lop["ten_lop"]) ?> (Khối 10 · <?= $escape($lop["nam_hoc"]) ?>)
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </optgroup>
                        <optgroup label="Khối 11">
                            <?php foreach ($danh_sach_lop as $lop): ?>
                                <?php if ($lop["khoi_lop"] === "11"): ?>
                                    <option value="<?= (int) $lop["id"] ?>" <?= $lop_loc === (int) $lop["id"] ? "selected" : "" ?>>
                                        Lớp <?= $escape($lop["ten_lop"]) ?> (Khối 11 · <?= $escape($lop["nam_hoc"]) ?>)
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </optgroup>
                        <optgroup label="Khối 12">
                            <?php foreach ($danh_sach_lop as $lop): ?>
                                <?php if ($lop["khoi_lop"] === "12"): ?>
                                    <option value="<?= (int) $lop["id"] ?>" <?= $lop_loc === (int) $lop["id"] ? "selected" : "" ?>>
                                        Lớp <?= $escape($lop["ten_lop"]) ?> (Khối 12 · <?= $escape($lop["nam_hoc"]) ?>)
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-md-3 d-flex gap-2">
                    <button class="btn btn-primary btn-sm flex-grow-1" type="submit">
                        <i class="bi bi-funnel-fill me-1" aria-hidden="true"></i>Lọc danh sách
                    </button>
                    <?php if ($tu_khoa !== "" || $lop_loc !== null || $trang_thai_lop !== ""): ?>
                        <a href="quan_ly_hoc_sinh.php" class="btn btn-outline-secondary btn-sm" title="Xóa bộ lọc">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <!-- BẢNG DANH SÁCH HỌC SINH TỪ MYSQL -->
        <section class="content-panel" aria-labelledby="studentTableTitle">
            <div class="panel-heading mb-3">
                <h2 id="studentTableTitle" class="h6 mb-0 fw-bold">
                    <i class="bi bi-table me-1 text-primary" aria-hidden="true"></i>Danh sách học sinh
                </h2>
                <small class="text-secondary">Dữ liệu thực tế từ cơ sở dữ liệu</small>
            </div>

            <?php if ($loi_tai_hoc_sinh): ?>
                <div class="text-center py-5 text-secondary">
                    <i class="bi bi-exclamation-triangle fs-1 d-block mb-3 text-danger"></i>
                    <p class="mb-2 fw-medium">Dữ liệu học sinh tạm thời không khả dụng.</p>
                </div>
            <?php elseif (count($danh_sach_hoc_sinh) === 0): ?>
                <div class="text-center py-5 text-secondary">
                    <i class="bi bi-people fs-1 d-block mb-3 text-primary opacity-50"></i>
                    <p class="mb-2 fw-medium">Không tìm thấy tài khoản học sinh nào phù hợp với bộ lọc.</p>
                    <a href="quan_ly_hoc_sinh.php" class="btn btn-outline-primary btn-sm">Xem tất cả học sinh</a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th scope="col" style="width: 50px;">STT</th>
                                <th scope="col">Học sinh &amp; Tên đăng nhập</th>
                                <th scope="col">Email liên hệ</th>
                                <th scope="col">Lớp học hiện tại</th>
                                <th scope="col" class="text-center">Số bài thi</th>
                                <th scope="col">Ngày tạo</th>
                                <th scope="col" class="text-end" style="width: 230px;">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($danh_sach_hoc_sinh as $idx => $hs): ?>
                                <?php
                                $ho_ten = (string) $hs["ho_ten"];
                                $initial = function_exists("mb_substr") ? mb_substr($ho_ten, 0, 1, "UTF-8") : substr($ho_ten, 0, 1);
                                $so_bai_thi = (int) $hs["so_bai_thi"];
                                ?>
                                <tr>
                                    <td class="text-secondary fw-semibold"><?= $idx + 1 ?></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="avatar-initial" aria-hidden="true"><?= $escape($initial) ?></span>
                                            <div>
                                                <strong class="text-dark d-block"><?= $escape($hs["ho_ten"]) ?></strong>
                                                <small class="text-secondary"><i class="bi bi-person me-1"></i><?= $escape($hs["ten_dang_nhap"]) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="text-secondary"><?= $escape($hs["email"] ?? "—") ?></span>
                                    </td>
                                    <td>
                                        <?php if (!empty($hs["lop_hoc_id"])): ?>
                                            <span class="badge text-bg-light border text-primary fw-bold px-2 py-1">
                                                Lớp <?= $escape($hs["ten_lop"]) ?>
                                            </span>
                                            <small class="text-secondary d-block mt-1">Khối <?= $escape($hs["khoi_lop"]) ?> · <?= $escape($hs["nam_hoc"]) ?></small>
                                        <?php else: ?>
                                            <span class="badge text-bg-warning text-dark px-2 py-1">
                                                <i class="bi bi-exclamation-triangle me-1"></i>Chưa xếp lớp
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <?php if ($so_bai_thi > 0): ?>
                                            <span class="badge text-bg-success px-2 py-1" title="Đã có <?= $so_bai_thi ?> bài làm trong hệ thống">
                                                <i class="bi bi-file-earmark-check me-1"></i><?= $so_bai_thi ?> bài
                                            </span>
                                        <?php else: ?>
                                            <span class="badge text-bg-light border text-secondary">0 bài</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-secondary">
                                        <?= date("d/m/Y", strtotime((string) $hs["ngay_tao"])) ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex align-items-center justify-content-end gap-1">
                                            <button class="btn btn-outline-primary btn-sm btn-sua-hs text-nowrap flex-shrink-0"
                                                    type="button"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalSuaHocSinh"
                                                    data-id="<?= (int) $hs["id"] ?>"
                                                    data-hoten="<?= $escape($hs["ho_ten"]) ?>"
                                                    data-username="<?= $escape($hs["ten_dang_nhap"]) ?>"
                                                    data-email="<?= $escape($hs["email"] ?? "") ?>"
                                                    data-lophoc="<?= (int) ($hs["lop_hoc_id"] ?? 0) ?>"
                                                    data-sobaithi="<?= $so_bai_thi ?>"
                                                    title="Chỉnh sửa thông tin hoặc chuyển lớp">
                                                <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Sửa / Phân lớp
                                            </button>

                                            <button class="btn btn-outline-warning btn-sm btn-cap-ma text-nowrap flex-shrink-0"
                                                    type="button"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalCapMaDatLaiMatKhau"
                                                    data-id="<?= (int) $hs["id"] ?>"
                                                    data-hoten="<?= $escape($hs["ho_ten"]) ?>"
                                                    data-username="<?= $escape($hs["ten_dang_nhap"]) ?>"
                                                    title="Cấp mã đặt lại mật khẩu, chỉ dùng sau khi đã xác minh danh tính trực tiếp">
                                                <i class="bi bi-key-fill me-1" aria-hidden="true"></i>Cấp mã
                                            </button>

                                            <?php if ($so_bai_thi > 0): ?>
                                                <button class="btn btn-outline-secondary btn-sm btn-xoa-hs-bi-chan flex-shrink-0"
                                                        type="button"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#modalCanhBaoXoaHocSinh"
                                                        data-hoten="<?= $escape($hs["ho_ten"]) ?>"
                                                        data-sobaithi="<?= $so_bai_thi ?>"
                                                        aria-label="Không thể xóa học sinh này vì đã có bài làm"
                                                        title="Không thể xóa: học sinh đã có bài làm trong hệ thống">
                                                    <i class="bi bi-trash3 text-muted" aria-hidden="true"></i>
                                                </button>
                                            <?php else: ?>
                                                <button class="btn btn-danger btn-sm btn-xoa-hs text-nowrap flex-shrink-0"
                                                        type="button"
                                                        data-bs-toggle="modal"
                                                        data-bs-target="#modalXoaHocSinh"
                                                        data-id="<?= (int) $hs["id"] ?>"
                                                        data-hoten="<?= $escape($hs["ho_ten"]) ?>"
                                                        data-username="<?= $escape($hs["ten_dang_nhap"]) ?>"
                                                        title="Xóa học sinh này">
                                                    <i class="bi bi-trash3 me-1" aria-hidden="true"></i>Xóa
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
    </main>

    <!-- MODAL 1: THÊM HỌC SINH MỚI -->
    <div class="modal fade" id="modalThemHocSinh" tabindex="-1" aria-labelledby="modalThemHocSinhTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="quan_ly_hoc_sinh.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="them">

                    <div class="modal-header bg-light">
                        <h2 class="modal-title h6 fw-bold mb-0 text-navy" id="modalThemHocSinhTitle">
                            <i class="bi bi-person-plus-fill me-1 text-primary"></i>THÊM HỌC SINH MỚI
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="them_ho_ten" class="form-label small fw-semibold">Họ và tên học sinh <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="them_ho_ten" name="ho_ten" required maxlength="100" placeholder="Ví dụ: Nguyễn Văn An">
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-12 col-md-6">
                                <label for="them_ten_dang_nhap" class="form-label small fw-semibold">Tên đăng nhập <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" id="them_ten_dang_nhap" name="ten_dang_nhap" required maxlength="50" placeholder="Ví dụ: nguyenvana">
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="them_email" class="form-label small fw-semibold">Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control form-control-sm" id="them_email" name="email" required maxlength="100" placeholder="an.nv@gmail.com">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="them_mat_khau" class="form-label small fw-semibold">Mật khẩu ban đầu <span class="text-danger">*</span></label>
                            <input type="password" class="form-control form-control-sm" id="them_mat_khau" name="mat_khau" required minlength="6" placeholder="Tối thiểu 6 ký tự">
                            <small class="text-secondary">Học sinh có thể đổi mật khẩu này sau khi đăng nhập.</small>
                        </div>

                        <div class="mb-2">
                            <label for="them_lop_hoc_id" class="form-label small fw-semibold">Phân vào lớp học</label>
                            <select class="form-select form-select-sm" id="them_lop_hoc_id" name="lop_hoc_id">
                                <option value="">-- Chưa xếp lớp (Có thể xếp sau) --</option>
                                <?php foreach ($danh_sach_lop as $lop): ?>
                                    <option value="<?= (int) $lop["id"] ?>">
                                        Lớp <?= $escape($lop["ten_lop"]) ?> (Khối <?= $escape($lop["khoi_lop"]) ?> · <?= $escape($lop["nam_hoc"]) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-primary btn-sm fw-semibold">
                            <i class="bi bi-check-lg me-1"></i>Lưu học sinh
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL 2: CHỈNH SỬA / PHÂN LỚP HỌC SINH -->
    <div class="modal fade" id="modalSuaHocSinh" tabindex="-1" aria-labelledby="modalSuaHocSinhTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="quan_ly_hoc_sinh.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="sua">
                    <input type="hidden" name="hoc_sinh_id" id="sua_hoc_sinh_id" value="">

                    <div class="modal-header bg-light">
                        <h2 class="modal-title h6 fw-bold mb-0 text-navy" id="modalSuaHocSinhTitle">
                            <i class="bi bi-pencil-square me-1 text-primary"></i>CHỈNH SỬA &amp; PHÂN LỚP HỌC SINH
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <div id="sua_alert_baithi" class="alert alert-info py-2 px-3 small d-none" role="note">
                            <i class="bi bi-shield-lock-fill me-1"></i>Học sinh này đã tham gia làm bài thi trong hệ thống. Lịch sử bài thi được lưu trữ an toàn.
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-12 col-md-6">
                                <label for="sua_ten_dang_nhap" class="form-label small fw-semibold text-secondary">Tên đăng nhập</label>
                                <input type="text" class="form-control form-control-sm bg-light" id="sua_ten_dang_nhap" readonly>
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="sua_email" class="form-label small fw-semibold">Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control form-control-sm" id="sua_email" name="email" required maxlength="100">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="sua_ho_ten" class="form-label small fw-semibold">Họ và tên học sinh <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="sua_ho_ten" name="ho_ten" required maxlength="100">
                        </div>

                        <div class="mb-3">
                            <label for="sua_lop_hoc_id" class="form-label small fw-semibold text-primary">
                                <i class="bi bi-diagram-3 me-1"></i>Phân lớp / Chuyển lớp học
                            </label>
                            <select class="form-select form-select-sm" id="sua_lop_hoc_id" name="lop_hoc_id">
                                <option value="">-- Chưa xếp lớp --</option>
                                <?php foreach ($danh_sach_lop as $lop): ?>
                                    <option value="<?= (int) $lop["id"] ?>">
                                        Lớp <?= $escape($lop["ten_lop"]) ?> (Khối <?= $escape($lop["khoi_lop"]) ?> · <?= $escape($lop["nam_hoc"]) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-secondary">Chuyển lớp sẽ giúp học sinh nhìn thấy đúng kỳ thi được giao cho lớp mới.</small>
                        </div>

                        <div class="mb-2">
                            <label for="sua_mat_khau_moi" class="form-label small fw-semibold">Đặt lại mật khẩu mới (Nếu cần)</label>
                            <input type="password" class="form-control form-control-sm" id="sua_mat_khau_moi" name="mat_khau_moi" minlength="6" placeholder="Để trống nếu không muốn thay đổi mật khẩu">
                            <small class="text-secondary">Chỉ nhập nếu học sinh yêu cầu Admin cấp lại mật khẩu.</small>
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

    <!-- MODAL 3: XÁC NHẬN XÓA HỌC SINH -->
    <div class="modal fade" id="modalXoaHocSinh" tabindex="-1" aria-labelledby="modalXoaHocSinhTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="POST" action="quan_ly_hoc_sinh.php">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="xoa">
                    <input type="hidden" name="hoc_sinh_id" id="xoa_hoc_sinh_id" value="">

                    <div class="modal-header bg-danger-subtle text-danger">
                        <h2 class="modal-title h6 fw-bold mb-0" id="modalXoaHocSinhTitle">
                            <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>XÁC NHẬN XÓA HỌC SINH
                        </h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>

                    <div class="modal-body">
                        <p class="mb-2 small">Bạn sắp xóa tài khoản học sinh sau khỏi hệ thống:</p>
                        <div class="alert alert-light border mb-3">
                            <strong id="xoa_text_hoten" class="text-danger d-block">—</strong>
                            <small class="text-secondary">Tên đăng nhập: <span id="xoa_text_tendangnhap">—</span></small>
                        </div>
                        <p class="small mb-2">Học sinh này chưa làm bài thi nào, vì vậy việc xóa <strong>không</strong> ảnh hưởng đến lịch sử và kết quả thi của các tài khoản khác.</p>
                        <div class="alert alert-danger small mb-0 py-2">
                            <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Hành động này <strong>không thể hoàn tác</strong>. Học sinh sẽ mất quyền truy cập vào hệ thống và không thể khôi phục lại tài khoản.
                        </div>
                    </div>

                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Hủy bỏ</button>
                        <button type="submit" class="btn btn-danger btn-sm fw-semibold">
                            <i class="bi bi-trash3 me-1" aria-hidden="true"></i>Xác nhận xóa học sinh
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL 4: CANH BAO KHONG THE XOA VI HOC SINH DA CO BAI LAM -->
    <div class="modal fade" id="modalCanhBaoXoaHocSinh" tabindex="-1" aria-labelledby="modalCanhBaoXoaHocSinhTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header bg-warning-subtle text-warning-emphasis">
                    <h2 class="modal-title h6 fw-bold mb-0" id="modalCanhBaoXoaHocSinhTitle">
                        <i class="bi bi-shield-lock-fill me-1" aria-hidden="true"></i>KHÔNG THỂ XÓA HỌC SINH NÀY
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2 small">Học sinh <strong id="cb_xoa_text_hoten" class="text-primary">—</strong> hiện đã có <strong id="cb_xoa_text_sobaithi" class="text-danger">0</strong> bài làm trong hệ thống.</p>
                    <div class="alert alert-warning small mb-0">
                        <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>Không thể xóa học sinh đã tham gia kỳ thi vì cần bảo toàn lịch sử và kết quả thi.
                    </div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đã hiểu</button>
                </div>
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
                <span class="brand-copy">
                    <strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong>
                    <small>TRƯỜNG TRUNG HỌC PHỔ THÔNG</small>
                </span>
            </a>
            <p class="mb-0">Khu vực quản trị hệ thống thi trắc nghiệm trực tuyến THPT.</p>
            <small class="copyright">© 2026 Hệ thống thi trắc nghiệm trực tuyến THPT. All rights reserved.</small>
        </div>
    </footer>

    <!-- MODAL 5: CẤP MÃ ĐẶT LẠI MẬT KHẨU -->
    <div class="modal fade" id="modalCapMaDatLaiMatKhau" tabindex="-1" aria-labelledby="modalCapMaTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="post" action="quan_ly_hoc_sinh.php" class="needs-validation">
                    <input type="hidden" name="csrf_token" value="<?= $escape($csrf_token) ?>">
                    <input type="hidden" name="hanh_dong" value="cap_ma">
                    <input type="hidden" name="hoc_sinh_id" id="cap_ma_hoc_sinh_id" value="">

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
                                Tôi đã <strong>xác minh danh tính trực tiếp</strong> với người này (thẻ học sinh hoặc giáo viên chủ nhiệm xác nhận) trước khi cấp mã.
                            </label>
                        </div>

                        <label class="form-label small fw-semibold text-secondary mb-1" for="cap_ma_ghi_chu">
                            Ghi chú cách xác minh <span class="fw-normal text-muted">(không bắt buộc)</span>
                        </label>
                        <textarea class="form-control form-control-sm" id="cap_ma_ghi_chu" name="ghi_chu_xac_minh" rows="2"
                                  maxlength="255" placeholder="Ví dụ: Xem thẻ học sinh tại văn phòng."></textarea>
                        <p class="small text-muted mt-2 mb-0">
                            Không ghi số căn cước, ngày sinh hay bất kỳ mật khẩu nào vào ô này. Ghi chú chỉ lưu nội bộ, không hiển thị cho học sinh.
                        </p>
                    </div>

                    <div class="modal-footer border-0 pt-0">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Hủy</button>
                        <button type="submit" class="btn btn-warning fw-semibold text-nowrap">
                            <i class="bi bi-key me-1" aria-hidden="true"></i>Cấp mã và hiển thị một lần
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Điền dữ liệu vào Modal Chỉnh sửa khi click nút "Sửa / Phân lớp"
        document.querySelectorAll('.btn-sua-hs').forEach(function (button) {
            button.addEventListener('click', function () {
                const id = this.getAttribute('data-id');
                const hoten = this.getAttribute('data-hoten');
                const username = this.getAttribute('data-username');
                const email = this.getAttribute('data-email');
                const lophoc = this.getAttribute('data-lophoc');
                const sobaithi = parseInt(this.getAttribute('data-sobaithi') || '0', 10);

                document.getElementById('sua_hoc_sinh_id').value = id;
                document.getElementById('sua_ho_ten').value = hoten;
                document.getElementById('sua_ten_dang_nhap').value = username;
                document.getElementById('sua_email').value = email;
                document.getElementById('sua_lop_hoc_id').value = (lophoc && lophoc !== '0') ? lophoc : '';
                document.getElementById('sua_mat_khau_moi').value = '';

                const alertBaiThi = document.getElementById('sua_alert_baithi');
                if (sobaithi > 0) {
                    alertBaiThi.classList.remove('d-none');
                } else {
                    alertBaiThi.classList.add('d-none');
                }
            });
        });

        // Điền dữ liệu vào Modal Xác nhận xóa khi click nút "Xóa"
        document.querySelectorAll('.btn-xoa-hs').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById('xoa_hoc_sinh_id').value = this.getAttribute('data-id');
                document.getElementById('xoa_text_hoten').textContent = this.getAttribute('data-hoten');
                document.getElementById('xoa_text_tendangnhap').textContent = this.getAttribute('data-username');
            });
        });

        // Điền dữ liệu vào Modal Cảnh báo (học sinh đã có bài làm)
        document.querySelectorAll('.btn-xoa-hs-bi-chan').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById('cb_xoa_text_hoten').textContent = this.getAttribute('data-hoten');
                document.getElementById('cb_xoa_text_sobaithi').textContent = this.getAttribute('data-sobaithi');
            });
        });

        // Điền dữ liệu vào Modal Cấp mã đặt lại mật khẩu
        document.querySelectorAll('.btn-cap-ma').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById('cap_ma_hoc_sinh_id').value = this.getAttribute('data-id');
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
    </script>
</body>
</html>
