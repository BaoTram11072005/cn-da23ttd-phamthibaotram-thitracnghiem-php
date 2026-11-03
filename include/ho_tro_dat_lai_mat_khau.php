<?php
/**
 * Helper đặt lại mật khẩu có sự hỗ trợ của Admin (không dùng email).
 * File nằm trong include/ nên bị chặn truy cập trực tiếp qua HTTP (include/.htaccess).
 */
declare(strict_types=1);

// Mã chỉ là 8 chữ số nên SHA-256 đơn thuần dễ bị tính ngược theo từ điển.
// Bọc thêm HMAC bằng khóa nằm ngoài webroot để kẻ đọc được CSDL vẫn không suy ra mã.
if (!defined("DMK_DUONG_DAN_KHOA")) {
    define("DMK_DUONG_DAN_KHOA", dirname(__DIR__, 3) . "/outside_webroot/kho_bao_mat/khoa_hmac_dmk.php");
}

if (!defined("DMK_SO_CHU_SO_MA")) {
    define("DMK_SO_CHU_SO_MA", 8);
    define("DMK_THOI_HAN_GIAY", 1800);
    define("DMK_SO_LAN_THU_TOI_DA", 5);
    define("DMK_THOI_GIAN_CHO_GIAY", 600);
    define("DMK_SO_LAN_THU_PHIEN_TOI_DA", 10);
    define("DMK_CUA_SO_PHIEN_GIAY", 900);
    define("DMK_LUU_TRU_NGAY", 90);
    define("DMK_THONG_BAO_CHUNG", "Thông tin bạn nhập chưa khớp. Vui lòng kiểm tra lại tên đăng nhập và mã khôi phục, hoặc liên hệ quản trị viên để được cấp mã mới.");
}

/** Vai trò được phép cấp mã. Admin không tự đặt lại qua giao diện công khai. */
function dmk_vai_tro_duoc_pho_tram(): array
{
    return ["hocsinh", "giaovien"];
}

function dmk_tai_khoa_hmac(): string
{
    static $khoa = null;
    if ($khoa !== null) {
        return $khoa;
    }
    if (!is_file(DMK_DUONG_DAN_KHOA) || !is_readable(DMK_DUONG_DAN_KHOA)) {
        throw new RuntimeException("Khong tim thay file khoa bao mat cho chuc nang dat lai mat khau.");
    }
    $gia_tri = require DMK_DUONG_DAN_KHOA;
    if (!is_string($gia_tri) || preg_match("/\A[a-f0-9]{64}\z/", $gia_tri) !== 1) {
        throw new RuntimeException("File khoa bao mat cho chuc nang dat lai mat khau khong hop le.");
    }
    $khoa = $gia_tri;
    return $khoa;
}

/** Sinh mã 8 chữ số bằng CSPRNG; giữ cả số 0 ở đầu. */
function dmk_sinh_ma(): string
{
    $ma = "";
    for ($i = 0; $i < DMK_SO_CHU_SO_MA; $i++) {
        $ma .= (string) random_int(0, 9);
    }
    return $ma;
}

/** Bản digest dùng để lưu/truy vấn. Mã gốc không bao giờ được ghi xuống CSDL. */
function dmk_bao_ma(string $ma): string
{
    return hash_hmac("sha256", $ma, dmk_tai_khoa_hmac());
}

function dmk_ma_dinh_dang(string $ma): bool
{
    return preg_match("/\\A[0-9]{" . DMK_SO_CHU_SO_MA . "}\\z/", $ma) === 1;
}

/** Chuẩn mật khẩu kế thừa nguyên văn từ dang_ky.php (8-72 byte, hoa, thường, số). */
function dmk_kiem_tra_chinh_sach_mat_khau(string $mat_khau): ?string
{
    if (
        strlen($mat_khau) < 8
        || strlen($mat_khau) > 72
        || preg_match("/[A-Z]/", $mat_khau) !== 1
        || preg_match("/[a-z]/", $mat_khau) !== 1
        || preg_match("/[0-9]/", $mat_khau) !== 1
    ) {
        return "Mật khẩu cần dài từ 8 đến 72 byte và có chữ hoa, chữ thường cùng chữ số.";
    }
    return null;
}

/**
 * Mốc thời gian do MySQL sinh ra (NOW()) nhưng đồng hồ PHP trong môi trường này lệch nhiều giờ,
 * nên chuỗi lấy từ CSDL được tách và hiển thị nguyên văn, không đi qua date()/strtotime().
 */
function dmk_hien_thi_gio(?string $moc): string
{
    if (!is_string($moc) || preg_match("/\A(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/", $moc, $t) !== 1) {
        return "";
    }
    return $t[3] . "/" . $t[2] . "/" . $t[1] . " " . $t[4] . ":" . $t[5];
}

/** Xóa các yêu cầu đã chốt quá lâu để bảng không phình to. */
function dmk_don_ve_sinh(PDO $conn, int $so_ngay = DMK_LUU_TRU_NGAY): int
{
    $stmt = $conn->prepare(
        "DELETE FROM yeu_cau_dat_lai_mat_khau
         WHERE trang_thai IN ('da_dung', 'da_huy', 'da_het_han')
           AND thoi_gian_tao < DATE_SUB(NOW(), INTERVAL :so_ngay DAY)"
    );
    $stmt->bindValue(":so_ngay", $so_ngay, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->rowCount();
}

/**
 * Admin cấp một mã mới cho học sinh/giáo viên.
 * Trả về mã gốc đúng một lần trong mảng kết quả; không ghi ra session, log hay CSDL.
 */
function dmk_cap_ma(PDO $conn, int $nguoi_dung_id, int $admin_id, ?string $ghi_chu): array
{
    $ket_qua = [
        "thanh_cong" => false,
        "ma_loi" => "",
        "so_dong_nho_con_lai" => 0,
        "ma" => null,
        "yeu_cau_id" => null,
        "thoi_gian_het_han" => null,
        "ho_ten" => "",
    ];

    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare(
            "SELECT id, ho_ten, vai_tro
             FROM nguoi_dung
             WHERE id = :id
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute(["id" => $nguoi_dung_id]);
        $nguoi = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$nguoi) {
            $conn->rollBack();
            $ket_qua["ma_loi"] = "khong_tim_thay_tai_khoan";
            return $ket_qua;
        }
        if (!in_array((string) $nguoi["vai_tro"], dmk_vai_tro_duoc_pho_tram(), true)) {
            $conn->rollBack();
            $ket_qua["ma_loi"] = "khong_cap_ma_cho_admin";
            return $ket_qua;
        }

        // Thời gian chờ giữa hai lần cấp cho cùng một tài khoản (tính theo đồng hồ MySQL).
        $stmt = $conn->prepare(
            "SELECT TIMESTAMPDIFF(SECOND, MAX(thoi_gian_tao), NOW()) AS giay_da_qua
             FROM yeu_cau_dat_lai_mat_khau
             WHERE nguoi_dung_id = :id"
        );
        $stmt->execute(["id" => $nguoi_dung_id]);
        $giay_da_qua = $stmt->fetchColumn();
        if ($giay_da_qua !== null && $giay_da_qua !== false && (int) $giay_da_qua < DMK_THOI_GIAN_CHO_GIAY) {
            $conn->rollBack();
            $ket_qua["ma_loi"] = "qua_nong";
            $ket_qua["so_dong_nho_con_lai"] = DMK_THOI_GIAN_CHO_GIAY - (int) $giay_da_qua;
            return $ket_qua;
        }

        // Một tài khoản chỉ có đúng một mã còn hiệu lực: mã cũ bị thu hồi.
        $stmt = $conn->prepare(
            "UPDATE yeu_cau_dat_lai_mat_khau
             SET trang_thai = 'da_huy'
             WHERE nguoi_dung_id = :id AND trang_thai = 'cho_dung'"
        );
        $stmt->execute(["id" => $nguoi_dung_id]);

        $ghi_chu = is_string($ghi_chu) ? trim($ghi_chu) : "";
        $ghi_chu = $ghi_chu === "" ? null : mb_substr($ghi_chu, 0, 255, "UTF-8");

        $du_ling = true;
        $ma = "";
        $hash = "";
        for ($lan = 0; $lan < 5; $lan++) {
            $ma = dmk_sinh_ma();
            $hash = dmk_bao_ma($ma);
            try {
                $stmt = $conn->prepare(
                    "INSERT INTO yeu_cau_dat_lai_mat_khau
                        (nguoi_dung_id, ma_hash, trang_thai, tao_boi, ghi_chu_xac_minh, thoi_gian_het_han)
                     VALUES
                        (:nguoi_dung_id, :ma_hash, 'cho_dung', :tao_boi, :ghi_chu, DATE_ADD(NOW(), INTERVAL :thoi_gian SECOND))"
                );
                $stmt->bindValue(":nguoi_dung_id", $nguoi_dung_id, PDO::PARAM_INT);
                $stmt->bindValue(":ma_hash", $hash, PDO::PARAM_STR);
                $stmt->bindValue(":tao_boi", $admin_id, PDO::PARAM_INT);
                $stmt->bindValue(":ghi_chu", $ghi_chu, $ghi_chu === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
                $stmt->bindValue(":thoi_gian", DMK_THOI_HAN_GIAY, PDO::PARAM_INT);
                $stmt->execute();
                $du_ling = false;
                break;
            } catch (PDOException $e) {
                if ($e->getCode() !== "23000") {
                    throw $e;
                }
            }
        }
        if ($du_ling) {
            $conn->rollBack();
            $ket_qua["ma_loi"] = "khong_sinh_duoc_ma";
            return $ket_qua;
        }

        $yeu_cau_id = (int) $conn->lastInsertId();
        $conn->commit();

        $stmt = $conn->prepare(
            "SELECT thoi_gian_het_han FROM yeu_cau_dat_lai_mat_khau WHERE id = :id"
        );
        $stmt->execute(["id" => $yeu_cau_id]);
        $ket_qua["thanh_cong"] = true;
        $ket_qua["ma"] = $ma;
        $ket_qua["yeu_cau_id"] = $yeu_cau_id;
        $ket_qua["thoi_gian_het_han"] = (string) $stmt->fetchColumn();
        $ket_qua["ho_ten"] = (string) $nguoi["ho_ten"];
        return $ket_qua;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }
}

/**
 * Người dùng nhập tên đăng nhập + mã + mật khẩu mới.
 * Chỉ đổi mật khẩu khi mã hợp lệ và giao dịch cập nhật thành công.
 * Mọi nhánh thất bại đều trả về DMK_THONG_BAO_CHUNG để không tiết lộ tài khoản có tồn tại hay không.
 */
function dmk_xac_minh_va_dat_lai(PDO $conn, string $ten_dang_nhap, string $ma, string $mat_khau_moi): array
{
    $ket_qua = ["thanh_cong" => false, "ma_loi" => "", "thong_bao" => DMK_THONG_BAO_CHUNG];

    if (!dmk_ma_dinh_dang($ma)) {
        $ket_qua["ma_loi"] = "ma_sai_dinh_dang";
        $ket_qua["thong_bao"] = "Mã khôi phục phải gồm đúng " . DMK_SO_CHU_SO_MA . " chữ số.";
        return $ket_qua;
    }
    $loi_mat_khau = dmk_kiem_tra_chinh_sach_mat_khau($mat_khau_moi);
    if ($loi_mat_khau !== null) {
        $ket_qua["ma_loi"] = "mat_khau_khong_dat";
        $ket_qua["thong_bao"] = $loi_mat_khau;
        return $ket_qua;
    }

    $conn->beginTransaction();
    try {
        $stmt = $conn->prepare(
            "SELECT id, vai_tro
             FROM nguoi_dung
             WHERE ten_dang_nhap = :ten_dang_nhap
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute(["ten_dang_nhap" => $ten_dang_nhap]);
        $nguoi = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$nguoi || !in_array((string) $nguoi["vai_tro"], dmk_vai_tro_duoc_pho_tram(), true)) {
            // Nhánh cố ý rẻ và nhanh giống hệt nhánh "sai mã" để không tạo kênh dò tên đăng nhập.
            $conn->rollBack();
            $ket_qua["ma_loi"] = "tai_khoan_khong_hop_le";
            return $ket_qua;
        }
        $nguoi_dung_id = (int) $nguoi["id"];

        $stmt = $conn->prepare(
            "SELECT id, ma_hash, trang_thai, so_lan_thu, thoi_gian_het_han
             FROM yeu_cau_dat_lai_mat_khau
             WHERE nguoi_dung_id = :id AND trang_thai = 'cho_dung'
             ORDER BY id DESC
             LIMIT 1
             FOR UPDATE"
        );
        $stmt->execute(["id" => $nguoi_dung_id]);
        $yeu_cau = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$yeu_cau) {
            $conn->rollBack();
            $ket_qua["ma_loi"] = "khong_co_ma_hieu_luc";
            return $ket_qua;
        }
        $yeu_cau_id = (int) $yeu_cau["id"];

        // Hết hạn hoặc vượt số lần thử: chốt trạng thái rồi trả lời chung.
        $stmt = $conn->prepare(
            "SELECT (NOW() > thoi_gian_het_han) AS da_het_han, (so_lan_thu >= :toi_da) AS vuot_thu
             FROM yeu_cau_dat_lai_mat_khau
             WHERE id = :id"
        );
        $stmt->bindValue(":toi_da", DMK_SO_LAN_THU_TOI_DA, PDO::PARAM_INT);
        $stmt->bindValue(":id", $yeu_cau_id, PDO::PARAM_INT);
        $stmt->execute();
        $cot = $stmt->fetch(PDO::FETCH_ASSOC);
        if ((int) $cot["da_het_han"] === 1 || (int) $cot["vuot_thu"] === 1) {
            $stmt = $conn->prepare(
                "UPDATE yeu_cau_dat_lai_mat_khau
                 SET trang_thai = :trang_thai
                 WHERE id = :id AND trang_thai = 'cho_dung'"
            );
            $stmt->execute([
                "trang_thai" => (int) $cot["da_het_han"] === 1 ? "da_het_han" : "da_huy",
                "id" => $yeu_cau_id,
            ]);
            $conn->commit();
            $ket_qua["ma_loi"] = "ma_khong_con_hieu_luc";
            return $ket_qua;
        }

        if (!hash_equals((string) $yeu_cau["ma_hash"], dmk_bao_ma($ma))) {
            $so_lan_thu_moi = (int) $yeu_cau["so_lan_thu"] + 1;
            $stmt = $conn->prepare(
                "UPDATE yeu_cau_dat_lai_mat_khau
                 SET so_lan_thu = :so_lan_thu,
                     trang_thai = :trang_thai
                 WHERE id = :id AND trang_thai = 'cho_dung'"
            );
            $stmt->bindValue(":so_lan_thu", $so_lan_thu_moi, PDO::PARAM_INT);
            $stmt->bindValue(
                ":trang_thai",
                $so_lan_thu_moi >= DMK_SO_LAN_THU_TOI_DA ? "da_huy" : "cho_dung",
                PDO::PARAM_STR
            );
            $stmt->bindValue(":id", $yeu_cau_id, PDO::PARAM_INT);
            $stmt->execute();
            $conn->commit();
            $ket_qua["ma_loi"] = "sai_ma";
            return $ket_qua;
        }

        // Chốt mã TRƯỚC khi đổi mật khẩu: điều kiện trang_thai='cho_dung' + rowCount chặn dùng lại song song.
        $stmt = $conn->prepare(
            "UPDATE yeu_cau_dat_lai_mat_khau
             SET trang_thai = 'da_dung', so_lan_thu = so_lan_thu + 1, thoi_gian_dung = NOW()
             WHERE id = :id AND trang_thai = 'cho_dung'"
        );
        $stmt->execute(["id" => $yeu_cau_id]);
        if ($stmt->rowCount() !== 1) {
            $conn->rollBack();
            $ket_qua["ma_loi"] = "ma_da_boi_dung";
            return $ket_qua;
        }

        $hash_moi = password_hash($mat_khau_moi, PASSWORD_DEFAULT);
        if (!is_string($hash_moi) || $hash_moi === "") {
            $conn->rollBack();
            $ket_qua["ma_loi"] = "khong_hash_duoc_mat_khau";
            return $ket_qua;
        }

        $stmt = $conn->prepare(
            "UPDATE nguoi_dung
             SET mat_khau = :mat_khau
             WHERE id = :id AND vai_tro IN ('hocsinh', 'giaovien')"
        );
        $stmt->bindValue(":mat_khau", $hash_moi, PDO::PARAM_STR);
        $stmt->bindValue(":id", $nguoi_dung_id, PDO::PARAM_INT);
        $stmt->execute();
        if ($stmt->rowCount() !== 1) {
            $conn->rollBack();
            $ket_qua["ma_loi"] = "cap_nhat_mat_khau_khong_thanh_cong";
            return $ket_qua;
        }

        // Phòng hờ còn mã khác đang chờ dùng trên cùng tài khoản.
        $stmt = $conn->prepare(
            "UPDATE yeu_cau_dat_lai_mat_khau
             SET trang_thai = 'da_huy'
             WHERE nguoi_dung_id = :id AND trang_thai = 'cho_dung' AND id <> :ma_da_dung"
        );
        $stmt->execute(["id" => $nguoi_dung_id, "ma_da_dung" => $yeu_cau_id]);

        $conn->commit();
        $ket_qua["thanh_cong"] = true;
        $ket_qua["ma_loi"] = "thanh_cong";
        $ket_qua["thong_bao"] = "";
        return $ket_qua;
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        throw $e;
    }
}

/**
 * Chặn brute-force theo phiên trình duyệt (không cần cột IP trong CSDL).
 * Trả về ["chan" => bool, "moc" => array]; trang gọi lưu "moc" trở lại $_SESSION.
 */
function dmk_gioi_han_theo_phien(array $cac_moc): array
{
    $bay_gio = time();
    $cua_so = array_values(array_filter(
        $cac_moc,
        static function ($moc) use ($bay_gio): bool {
            return is_int($moc) && ($bay_gio - $moc) < DMK_CUA_SO_PHIEN_GIAY;
        }
    ));
    if (count($cua_so) >= DMK_SO_LAN_THU_PHIEN_TOI_DA) {
        return ["chan" => true, "moc" => $cua_so];
    }
    $cua_so[] = $bay_gio;
    return ["chan" => false, "moc" => $cua_so];
}
