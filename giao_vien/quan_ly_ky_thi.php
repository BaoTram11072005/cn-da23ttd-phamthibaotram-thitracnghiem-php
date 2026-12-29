<?php
session_start();

if (
    !isset($_SESSION["user_id"], $_SESSION["vai_tro"])
    || $_SESSION["vai_tro"] !== "giaovien"
) {
    header("Location: ../dang_nhap.php");
    exit;
}

require_once __DIR__ . "/../cau_hinh/ket_noi_csdl.php";
require_once __DIR__ . "/_ho_tro_avatar.php";

if (
    !isset($_SESSION["csrf_ky_thi"])
    || !is_string($_SESSION["csrf_ky_thi"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_ky_thi"]) !== 1
) {
    $_SESSION["csrf_ky_thi"] = bin2hex(random_bytes(32));
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$id_giao_vien = (int) $_SESSION["user_id"];
$thong_bao = $_SESSION["thong_bao_ky_thi"] ?? "";
unset($_SESSION["thong_bao_ky_thi"]);
$loi = "";
$id_sua = isset($_GET["sua"]) && is_string($_GET["sua"])
    ? filter_var($_GET["sua"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$id_sua = $id_sua === false ? null : $id_sua;
$id_tao_thi_lai = isset($_GET["tao_thi_lai"]) && is_string($_GET["tao_thi_lai"])
    ? filter_var($_GET["tao_thi_lai"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$id_tao_thi_lai = $id_tao_thi_lai === false ? null : $id_tao_thi_lai;
$de_thi_dang_sua = null;
$ky_thi_goc_tao_lai = null;
$lop_hoc = [];
$lop_theo_id = [];
$mon_hoc_theo_lop = [];
$de_thi_hop_le = [];
$de_thi_tao_lai_hop_le = [];
$danh_sach_ky_thi = [];
$du_lieu_form = [
    "ten_ky_thi" => "",
    "de_thi_id" => "",
    "lop_hoc_id" => "",
    "ngay_bat_dau" => "",
    "ngay_ket_thuc" => ""
];
$du_lieu_form_tao_lai = [
    "ten_ky_thi" => "",
    "de_thi_id" => "",
    "ngay_bat_dau" => "",
    "ngay_ket_thuc" => ""
];
$che_do_sua = false;

$doc_thoi_gian = static function ($value): ?DateTimeImmutable {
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
$thoi_gian_form = static function ($value): string {
    return $value === null ? "" : str_replace(" ", "T", substr((string) $value, 0, 16));
};

try {
    $stmt = $conn->prepare(
        "SELECT id, ho_ten, anh_dai_dien
         FROM nguoi_dung
         WHERE id = :id
           AND vai_tro = 'giaovien'
           AND trang_thai_duyet = 'da_duyet'
         LIMIT 1"
    );
    $stmt->execute(["id" => $id_giao_vien]);
    $giao_vien = $stmt->fetch();
    if (!$giao_vien) {
        $_SESSION = [];
        session_destroy();
        header("Location: ../dang_nhap.php");
        exit;
    }

    $stmt = $conn->prepare(
        "SELECT l.id, l.ten_lop, l.khoi_lop, l.nam_hoc, pc.mon_hoc_id
         FROM phan_cong_giang_day AS pc
         INNER JOIN lop_hoc AS l ON l.id = pc.lop_hoc_id
         WHERE pc.giao_vien_id = :giao_vien_id
         ORDER BY l.khoi_lop, l.ten_lop"
    );
    $stmt->execute(["giao_vien_id" => $id_giao_vien]);
    foreach ($stmt->fetchAll() as $lop_phan_cong) {
        $lop_id_phan_cong = (int) $lop_phan_cong["id"];
        if (!isset($lop_theo_id[$lop_id_phan_cong])) {
            $lop_theo_id[$lop_id_phan_cong] = [
                "id" => $lop_id_phan_cong,
                "ten_lop" => $lop_phan_cong["ten_lop"],
                "khoi_lop" => $lop_phan_cong["khoi_lop"],
                "nam_hoc" => $lop_phan_cong["nam_hoc"],
            ];
            $mon_hoc_theo_lop[$lop_id_phan_cong] = [];
        }
        $mon_hoc_theo_lop[$lop_id_phan_cong][(int) $lop_phan_cong["mon_hoc_id"]] = true;
    }
    $lop_hoc = array_values($lop_theo_id);

    $stmt = $conn->prepare(
        "SELECT d.id, d.ten_de, d.mon_hoc_id, d.khoi_lop, d.thoi_gian, m.ten_mon,
                COUNT(DISTINCT ctd.id) AS so_cau_hoi
         FROM de_thi AS d
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         INNER JOIN chi_tiet_de_thi AS ctd ON ctd.de_thi_id = d.id
         INNER JOIN nguoi_dung AS u
             ON u.id = d.giao_vien_id
            AND u.vai_tro = 'giaovien'
            AND u.trang_thai_duyet = 'da_duyet'
         WHERE d.giao_vien_id = :giao_vien_id
           AND EXISTS (
               SELECT 1 FROM giao_vien_mon_hoc AS gm
               WHERE gm.giao_vien_id = d.giao_vien_id
                 AND gm.mon_hoc_id = d.mon_hoc_id
           )
         GROUP BY d.id, d.ten_de, d.mon_hoc_id, d.khoi_lop, d.thoi_gian, m.ten_mon
         HAVING COUNT(DISTINCT ctd.id) > 0
         ORDER BY d.ten_de, d.id"
    );
    $stmt->execute(["giao_vien_id" => $id_giao_vien]);
    $de_thi_hop_le = $stmt->fetchAll();
    $de_thi_theo_id = [];
    foreach ($de_thi_hop_le as $de_thi) {
        $de_thi_theo_id[(int) $de_thi["id"]] = $de_thi;
    }

    if ($id_sua !== null) {
        $stmt = $conn->prepare(
            "SELECT k.id, k.ten_ky_thi, k.de_thi_id, k.lop_hoc_id, k.ngay_bat_dau, k.ngay_ket_thuc,
                    d.ten_de, l.ten_lop,
                    EXISTS(SELECT 1 FROM bai_lam AS bl WHERE bl.ky_thi_id = k.id) AS da_co_bai_lam
             FROM ky_thi AS k
             INNER JOIN de_thi AS d ON d.id = k.de_thi_id
             INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
             WHERE k.id = :id
               AND d.giao_vien_id = :giao_vien_id
                             AND EXISTS (
                                     SELECT 1
                                     FROM phan_cong_giang_day AS pc
                                     WHERE pc.giao_vien_id = d.giao_vien_id
                                         AND pc.lop_hoc_id = k.lop_hoc_id
                                         AND pc.mon_hoc_id = d.mon_hoc_id
                             )
             LIMIT 1"
        );
        $stmt->execute([
            "id" => $id_sua,
                        "giao_vien_id" => $id_giao_vien
        ]);
        $de_thi_dang_sua = $stmt->fetch();
        if (!$de_thi_dang_sua) {
            http_response_code(404);
            exit("Không tìm thấy kỳ thi hoặc bạn không có quyền quản lý kỳ thi này.");
        }
        if ((bool) $de_thi_dang_sua["da_co_bai_lam"]) {
            $thong_bao = "Kỳ thi đã có học sinh làm bài nên không thể chỉnh sửa.";
            $id_sua = null;
        } else {
            $che_do_sua = true;
            $du_lieu_form = [
                "ten_ky_thi" => $de_thi_dang_sua["ten_ky_thi"],
                "de_thi_id" => (string) $de_thi_dang_sua["de_thi_id"],
                "lop_hoc_id" => (string) $de_thi_dang_sua["lop_hoc_id"],
                "ngay_bat_dau" => $thoi_gian_form($de_thi_dang_sua["ngay_bat_dau"]),
                "ngay_ket_thuc" => $thoi_gian_form($de_thi_dang_sua["ngay_ket_thuc"])
            ];
        }
    }

    if ($id_tao_thi_lai !== null && $id_sua === null) {
        $stmt = $conn->prepare(
            "SELECT k.id, k.ten_ky_thi, k.lop_hoc_id, k.de_thi_id, k.ngay_ket_thuc,
                    d.mon_hoc_id, d.khoi_lop AS khoi_lop_de, d.ten_de,
                    m.ten_mon, l.ten_lop, l.khoi_lop AS khoi_lop_lop, l.nam_hoc
             FROM ky_thi AS k
             INNER JOIN de_thi AS d ON d.id = k.de_thi_id
             INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
             INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
             INNER JOIN nguoi_dung AS u
                 ON u.id = d.giao_vien_id
                AND u.vai_tro = 'giaovien'
                AND u.trang_thai_duyet = 'da_duyet'
             WHERE k.id = :ky_thi_goc_id
               AND k.ky_thi_goc_id IS NULL
               AND k.ngay_ket_thuc <= NOW()
               AND d.khoi_lop = l.khoi_lop
               AND d.giao_vien_id = :giao_vien_so_huu
               AND EXISTS (
                   SELECT 1
                   FROM phan_cong_giang_day AS pc
                   WHERE pc.giao_vien_id = :giao_vien_phan_cong
                     AND pc.lop_hoc_id = k.lop_hoc_id
                     AND pc.mon_hoc_id = d.mon_hoc_id
               )
             LIMIT 1"
        );
        $stmt->execute([
            "ky_thi_goc_id" => $id_tao_thi_lai,
            "giao_vien_so_huu" => $id_giao_vien,
            "giao_vien_phan_cong" => $id_giao_vien
        ]);
        $ky_thi_goc_tao_lai = $stmt->fetch();

        if (!$ky_thi_goc_tao_lai) {
            $loi = "Kỳ thi gốc không tồn tại, chưa kết thúc, không thuộc quyền quản lý của bạn hoặc bạn không còn được phân công môn tại lớp này.";
        } else {
            $stmt = $conn->prepare(
                "SELECT d.id, d.ten_de, d.thoi_gian, d.khoi_lop, m.ten_mon
                 FROM de_thi AS d
                 INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
                 INNER JOIN nguoi_dung AS u
                     ON u.id = d.giao_vien_id
                    AND u.vai_tro = 'giaovien'
                    AND u.trang_thai_duyet = 'da_duyet'
                 WHERE d.giao_vien_id = :giao_vien_so_huu
                   AND d.mon_hoc_id = :mon_hoc_goc
                   AND d.khoi_lop = :khoi_lop_goc
                   AND EXISTS (
                       SELECT 1
                       FROM chi_tiet_de_thi AS ctd
                       WHERE ctd.de_thi_id = d.id
                   )
                   AND EXISTS (
                       SELECT 1
                       FROM phan_cong_giang_day AS pc
                       WHERE pc.giao_vien_id = :giao_vien_phan_cong
                         AND pc.lop_hoc_id = :lop_hoc_goc
                         AND pc.mon_hoc_id = d.mon_hoc_id
                   )
                   AND EXISTS (
                       SELECT 1
                       FROM giao_vien_mon_hoc AS gm
                       WHERE gm.giao_vien_id = :giao_vien_mon_hoc
                         AND gm.mon_hoc_id = d.mon_hoc_id
                   )
                 ORDER BY d.ten_de, d.id"
            );
            $stmt->execute([
                "giao_vien_so_huu" => $id_giao_vien,
                "mon_hoc_goc" => $ky_thi_goc_tao_lai["mon_hoc_id"],
                "khoi_lop_goc" => $ky_thi_goc_tao_lai["khoi_lop_lop"],
                "giao_vien_phan_cong" => $id_giao_vien,
                "lop_hoc_goc" => $ky_thi_goc_tao_lai["lop_hoc_id"],
                "giao_vien_mon_hoc" => $id_giao_vien
            ]);
            $de_thi_tao_lai_hop_le = $stmt->fetchAll();
        }
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $token_gui_len = $_POST["csrf_token"] ?? "";
        $hanh_dong = $_POST["hanh_dong"] ?? "";
        $post_id_raw = $_POST["ky_thi_id"] ?? "";
        $post_ky_thi_id = is_string($post_id_raw)
            ? filter_var($post_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
            : false;
        $post_ky_thi_goc_raw = $_POST["ky_thi_goc_id"] ?? "";
        $post_ky_thi_goc_id = is_string($post_ky_thi_goc_raw)
            ? filter_var($post_ky_thi_goc_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
            : false;

        if (
            !is_string($token_gui_len)
            || !hash_equals($_SESSION["csrf_ky_thi"], $token_gui_len)
        ) {
            $loi = "Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang và thử lại.";
        } elseif (!is_string($hanh_dong) || !in_array($hanh_dong, ["tao", "tao_thi_lai", "cap_nhat", "huy"], true)) {
            $loi = "Thao tác không hợp lệ.";
        } elseif ($hanh_dong === "tao_thi_lai" && $post_ky_thi_goc_id === false) {
            $loi = "Mã kỳ thi gốc không hợp lệ.";
        } elseif ($hanh_dong !== "tao" && $hanh_dong !== "tao_thi_lai" && $post_ky_thi_id === false) {
            $loi = "Kỳ thi cần thao tác không hợp lệ.";
        } elseif ($hanh_dong === "huy") {
            $conn->beginTransaction();
            $stmt = $conn->prepare(
                "SELECT k.id
                 FROM ky_thi AS k
                 INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                 WHERE k.id = :ky_thi_id
                   AND d.giao_vien_id = :giao_vien_id
                 FOR UPDATE"
            );
            $stmt->execute([
                "ky_thi_id" => $post_ky_thi_id,
                "giao_vien_id" => $id_giao_vien
            ]);
            $co_quyen = $stmt->fetchColumn();
            $stmt = $conn->prepare("SELECT COUNT(*) FROM bai_lam WHERE ky_thi_id = :ky_thi_id");
            $stmt->execute(["ky_thi_id" => $post_ky_thi_id]);
            $so_bai_lam = (int) $stmt->fetchColumn();

            if (!$co_quyen) {
                $loi = "Bạn không có quyền hủy kỳ thi này.";
            } elseif ($so_bai_lam > 0) {
                $loi = "Kỳ thi đã có học sinh làm bài nên không thể hủy.";
            } else {
                $stmt = $conn->prepare(
                    "UPDATE ky_thi AS k
                     INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                     SET k.ngay_bat_dau = DATE_SUB(NOW(), INTERVAL 1 SECOND),
                         k.ngay_ket_thuc = NOW(),
                         k.trang_thai = 'da_ket_thuc'
                     WHERE k.id = :ky_thi_id
                       AND d.giao_vien_id = :giao_vien_id
                       AND NOT EXISTS (
                           SELECT 1 FROM bai_lam AS bl WHERE bl.ky_thi_id = k.id
                       )"
                );
                $stmt->execute([
                    "ky_thi_id" => $post_ky_thi_id,
                    "giao_vien_id" => $id_giao_vien
                ]);
                if ($stmt->rowCount() === 1) {
                    $conn->commit();
                    $_SESSION["thong_bao_ky_thi"] = "Đã hủy kỳ thi. Bản ghi được giữ lại và trạng thái hiển thị là Đã kết thúc.";
                    header("Location: quan_ly_ky_thi.php");
                    exit;
                }
                $loi = "Không thể hủy kỳ thi. Hãy tải lại trang để kiểm tra trạng thái hiện tại.";
            }
            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
        } elseif ($hanh_dong === "tao_thi_lai") {
            $ten_ky_thi = isset($_POST["ten_ky_thi"]) && is_string($_POST["ten_ky_thi"])
                ? trim($_POST["ten_ky_thi"])
                : "";
            $de_thi_raw = $_POST["de_thi_id"] ?? "";
            $de_thi_id = is_string($de_thi_raw)
                ? filter_var($de_thi_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
                : false;
            $bat_dau_raw = $_POST["ngay_bat_dau"] ?? "";
            $ket_thuc_raw = $_POST["ngay_ket_thuc"] ?? "";
            $bat_dau = $doc_thoi_gian($bat_dau_raw);
            $ket_thuc = $doc_thoi_gian($ket_thuc_raw);
            $du_lieu_form_tao_lai = [
                "ten_ky_thi" => $ten_ky_thi,
                "de_thi_id" => $de_thi_id === false ? "" : (string) $de_thi_id,
                "ngay_bat_dau" => is_string($bat_dau_raw) ? $bat_dau_raw : "",
                "ngay_ket_thuc" => is_string($ket_thuc_raw) ? $ket_thuc_raw : ""
            ];

            if ($ten_ky_thi === "") {
                $loi = "Vui lòng nhập tên kỳ thi lại.";
            } elseif (strlen($ten_ky_thi) > 200) {
                $loi = "Tên kỳ thi không được vượt quá 200 byte.";
            } elseif ($de_thi_id === false) {
                $loi = "Mã đề thi kỳ thi lại không hợp lệ.";
            } elseif (!$bat_dau || !$ket_thuc) {
                $loi = "Vui lòng nhập thời gian bắt đầu và kết thúc hợp lệ.";
            } elseif ($ket_thuc <= $bat_dau) {
                $loi = "Thời gian kết thúc phải sau thời gian bắt đầu.";
            }

            if ($loi === "") {
                $conn->beginTransaction();
                $stmt = $conn->prepare(
                    "SELECT id, ky_thi_goc_id, de_thi_id, lop_hoc_id,
                            (ngay_ket_thuc <= NOW()) AS da_ket_thuc
                     FROM ky_thi
                     WHERE id = :ky_thi_goc_id
                     FOR UPDATE"
                );
                $stmt->execute(["ky_thi_goc_id" => $post_ky_thi_goc_id]);
                $ky_thi_goc_post = $stmt->fetch();

                if (!$ky_thi_goc_post) {
                    $loi = "Kỳ thi gốc không tồn tại.";
                } elseif ($ky_thi_goc_post["ky_thi_goc_id"] !== null) {
                    $loi = "Không thể tạo kỳ thi lại từ một kỳ thi lại khác.";
                } elseif ((int) $ky_thi_goc_post["da_ket_thuc"] !== 1) {
                    $loi = "Kỳ thi gốc chưa kết thúc.";
                }

                if ($loi === "") {
                    $stmt = $conn->prepare(
                        "SELECT id
                         FROM nguoi_dung
                         WHERE id = :giao_vien_id
                           AND vai_tro = 'giaovien'
                           AND trang_thai_duyet = 'da_duyet'
                         FOR UPDATE"
                    );
                    $stmt->execute(["giao_vien_id" => $id_giao_vien]);
                    if (!$stmt->fetchColumn()) {
                        $loi = "Tài khoản giáo viên chưa được duyệt hoặc không còn hợp lệ.";
                    }
                }

                if ($loi === "") {
                    $stmt = $conn->prepare(
                        "SELECT d.mon_hoc_id, d.khoi_lop AS khoi_lop_de,
                                l.khoi_lop AS khoi_lop_lop
                         FROM de_thi AS d
                         INNER JOIN lop_hoc AS l ON l.id = :lop_hoc_id_goc
                         WHERE d.id = :de_thi_id_goc
                           AND d.giao_vien_id = :giao_vien_so_huu_goc
                           AND EXISTS (
                               SELECT 1
                               FROM phan_cong_giang_day AS pc
                               WHERE pc.giao_vien_id = :giao_vien_phan_cong_goc
                                 AND pc.lop_hoc_id = l.id
                                 AND pc.mon_hoc_id = d.mon_hoc_id
                           )
                         FOR UPDATE"
                    );
                    $stmt->execute([
                        "lop_hoc_id_goc" => $ky_thi_goc_post["lop_hoc_id"],
                        "de_thi_id_goc" => $ky_thi_goc_post["de_thi_id"],
                        "giao_vien_so_huu_goc" => $id_giao_vien,
                        "giao_vien_phan_cong_goc" => $id_giao_vien
                    ]);
                    $de_thi_goc_post = $stmt->fetch();
                    if (!$de_thi_goc_post) {
                        $loi = "Đề thi gốc không thuộc quyền sở hữu của bạn hoặc bạn không còn được phân công môn tại lớp này.";
                    } elseif (
                        $de_thi_goc_post["khoi_lop_de"] === null
                        || (string) $de_thi_goc_post["khoi_lop_de"] !== (string) $de_thi_goc_post["khoi_lop_lop"]
                    ) {
                        $loi = "Môn học hoặc khối của kỳ thi gốc không còn phù hợp với lớp.";
                    }
                }

                if ($loi === "") {
                    $stmt = $conn->prepare(
                        "SELECT d.id
                         FROM de_thi AS d
                         INNER JOIN nguoi_dung AS u
                             ON u.id = d.giao_vien_id
                            AND u.vai_tro = 'giaovien'
                            AND u.trang_thai_duyet = 'da_duyet'
                         WHERE d.id = :de_thi_id_lai
                           AND d.giao_vien_id = :giao_vien_so_huu_lai
                           AND d.mon_hoc_id = :mon_hoc_goc
                           AND d.khoi_lop = :khoi_lop_goc
                           AND EXISTS (
                               SELECT 1
                               FROM chi_tiet_de_thi AS ctd
                               WHERE ctd.de_thi_id = d.id
                           )
                           AND EXISTS (
                               SELECT 1
                               FROM phan_cong_giang_day AS pc
                               WHERE pc.giao_vien_id = :giao_vien_phan_cong_lai
                                 AND pc.lop_hoc_id = :lop_hoc_goc
                                 AND pc.mon_hoc_id = d.mon_hoc_id
                           )
                           AND EXISTS (
                               SELECT 1
                               FROM giao_vien_mon_hoc AS gm
                               WHERE gm.giao_vien_id = :giao_vien_mon_hoc_lai
                                 AND gm.mon_hoc_id = d.mon_hoc_id
                           )
                         FOR UPDATE"
                    );
                    $stmt->execute([
                        "de_thi_id_lai" => $de_thi_id,
                        "giao_vien_so_huu_lai" => $id_giao_vien,
                        "mon_hoc_goc" => $de_thi_goc_post["mon_hoc_id"],
                        "khoi_lop_goc" => $de_thi_goc_post["khoi_lop_lop"],
                        "giao_vien_phan_cong_lai" => $id_giao_vien,
                        "lop_hoc_goc" => $ky_thi_goc_post["lop_hoc_id"],
                        "giao_vien_mon_hoc_lai" => $id_giao_vien
                    ]);
                    if (!$stmt->fetchColumn()) {
                        $loi = "Đề thi đã chọn không thuộc quyền sở hữu của bạn, không có câu hỏi hoặc không phù hợp môn, khối và phân công lớp của kỳ thi gốc.";
                    }
                }

                if ($loi === "") {
                    $bat_dau_sql = $bat_dau->format("Y-m-d H:i:s");
                    $ket_thuc_sql = $ket_thuc->format("Y-m-d H:i:s");
                    $stmt = $conn->prepare(
                        "INSERT INTO ky_thi
                            (ky_thi_goc_id, ten_ky_thi, de_thi_id, lop_hoc_id,
                             ngay_bat_dau, ngay_ket_thuc, trang_thai)
                         VALUES (
                            :ky_thi_goc_id_moi, :ten_ky_thi_moi, :de_thi_id_moi, :lop_hoc_id_goc,
                            :ngay_bat_dau_moi, :ngay_ket_thuc_moi,
                            CASE
                                WHEN NOW() < :bat_dau_trang_thai_moi THEN 'chua_bat_dau'
                                WHEN NOW() < :ket_thuc_trang_thai_moi THEN 'dang_dien_ra'
                                ELSE 'da_ket_thuc'
                            END
                         )"
                    );
                    $stmt->execute([
                        "ky_thi_goc_id_moi" => $ky_thi_goc_post["id"],
                        "ten_ky_thi_moi" => $ten_ky_thi,
                        "de_thi_id_moi" => $de_thi_id,
                        "lop_hoc_id_goc" => $ky_thi_goc_post["lop_hoc_id"],
                        "ngay_bat_dau_moi" => $bat_dau_sql,
                        "ngay_ket_thuc_moi" => $ket_thuc_sql,
                        "bat_dau_trang_thai_moi" => $bat_dau_sql,
                        "ket_thuc_trang_thai_moi" => $ket_thuc_sql
                    ]);
                    if ($stmt->rowCount() === 1) {
                        $conn->commit();
                        $_SESSION["thong_bao_ky_thi"] = "Đã tạo kỳ thi lại thành công.";
                        header("Location: quan_ly_ky_thi.php");
                        exit;
                    }
                    $loi = "Không thể tạo kỳ thi lại.";
                }

                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
            }
        } elseif ($loi === "") {
            $ten_ky_thi = isset($_POST["ten_ky_thi"]) && is_string($_POST["ten_ky_thi"])
                ? trim($_POST["ten_ky_thi"])
                : "";
            $de_thi_raw = $_POST["de_thi_id"] ?? "";
            $de_thi_id = is_string($de_thi_raw)
                ? filter_var($de_thi_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
                : false;
            $lop_raw = $_POST["lop_hoc_id"] ?? "";
            $lop_id = is_string($lop_raw)
                ? filter_var($lop_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
                : false;
            $bat_dau_raw = $_POST["ngay_bat_dau"] ?? "";
            $ket_thuc_raw = $_POST["ngay_ket_thuc"] ?? "";
            $bat_dau = $doc_thoi_gian($bat_dau_raw);
            $ket_thuc = $doc_thoi_gian($ket_thuc_raw);
            $du_lieu_form = [
                "ten_ky_thi" => $ten_ky_thi,
                "de_thi_id" => $de_thi_id === false ? "" : (string) $de_thi_id,
                "lop_hoc_id" => $lop_id === false ? "" : (string) $lop_id,
                "ngay_bat_dau" => is_string($bat_dau_raw) ? $bat_dau_raw : "",
                "ngay_ket_thuc" => is_string($ket_thuc_raw) ? $ket_thuc_raw : ""
            ];

            if ($ten_ky_thi === "") {
                $loi = "Vui lòng nhập tên kỳ thi.";
            } elseif (strlen($ten_ky_thi) > 200) {
                $loi = "Tên kỳ thi không được vượt quá 200 byte.";
            } elseif ($de_thi_id === false || !isset($de_thi_theo_id[(int) $de_thi_id])) {
                $loi = "Vui lòng chọn đề thi do bạn tạo và đã có ít nhất một câu hỏi.";
            } elseif ($lop_id === false || !isset($lop_theo_id[(int) $lop_id])) {
                $loi = "Lớp đã chọn không tồn tại hoặc chưa được Admin phân công cho bạn.";
            } elseif (!isset($mon_hoc_theo_lop[(int) $lop_id][(int) $de_thi_theo_id[(int) $de_thi_id]["mon_hoc_id"]])) {
                $loi = "Môn học của đề thi chưa được Admin phân công cho bạn tại lớp đã chọn.";
            }
            if ($loi === "") {
                $stmt = $conn->prepare(
                    "SELECT d.khoi_lop AS khoi_lop_de, l.khoi_lop AS khoi_lop_lop
                     FROM de_thi AS d
                     INNER JOIN lop_hoc AS l ON l.id = :lop_hoc_id_kiem_tra
                     INNER JOIN nguoi_dung AS u
                         ON u.id = d.giao_vien_id
                        AND u.vai_tro = 'giaovien'
                        AND u.trang_thai_duyet = 'da_duyet'
                     WHERE d.id = :de_thi_id_kiem_tra
                       AND d.giao_vien_id = :giao_vien_id_kiem_tra
                       AND EXISTS (
                           SELECT 1
                           FROM phan_cong_giang_day AS pc
                           WHERE pc.giao_vien_id = d.giao_vien_id
                             AND pc.lop_hoc_id = l.id
                             AND pc.mon_hoc_id = d.mon_hoc_id
                       )
                       AND EXISTS (
                           SELECT 1
                           FROM chi_tiet_de_thi AS ctd
                           WHERE ctd.de_thi_id = d.id
                       )
                     LIMIT 1"
                );
                $stmt->execute([
                    "lop_hoc_id_kiem_tra" => $lop_id,
                    "de_thi_id_kiem_tra" => $de_thi_id,
                    "giao_vien_id_kiem_tra" => $id_giao_vien
                ]);
                $khoi_de_va_lop = $stmt->fetch();
                if (!$khoi_de_va_lop) {
                    $loi = "Đề thi hoặc lớp không hợp lệ, không thuộc quyền quản lý của bạn hoặc môn học chưa được phân công tại lớp.";
                } elseif ($khoi_de_va_lop["khoi_lop_de"] === null) {
                    $loi = "Đề thi chưa được phân loại khối. Vui lòng phân loại đề trước khi tổ chức kỳ thi.";
                } elseif ((string) $khoi_de_va_lop["khoi_lop_de"] !== (string) $khoi_de_va_lop["khoi_lop_lop"]) {
                    $loi = "Đề thi không phù hợp với khối lớp đã chọn.";
                }
            }
            if ($loi === "" && (!$bat_dau || !$ket_thuc)) {
                $loi = "Vui lòng nhập thời gian bắt đầu và kết thúc hợp lệ.";
            } elseif ($loi === "" && $ket_thuc <= $bat_dau) {
                $loi = "Thời gian kết thúc phải sau thời gian bắt đầu.";
            }

            if ($loi === "") {
                $conn->beginTransaction();
                $stmt = $conn->prepare(
                    "SELECT d.id
                     FROM de_thi AS d
                     INNER JOIN nguoi_dung AS u
                         ON u.id = d.giao_vien_id
                        AND u.vai_tro = 'giaovien'
                        AND u.trang_thai_duyet = 'da_duyet'
                                         INNER JOIN phan_cong_giang_day AS pc
                                                 ON pc.giao_vien_id = d.giao_vien_id
                                                AND pc.lop_hoc_id = :lop_hoc_id
                                                AND pc.mon_hoc_id = d.mon_hoc_id
                     WHERE d.id = :de_thi_id
                       AND d.giao_vien_id = :giao_vien_id
                       AND EXISTS (
                           SELECT 1 FROM chi_tiet_de_thi AS ctd
                           WHERE ctd.de_thi_id = d.id
                       )
                     FOR UPDATE"
                );
                $stmt->execute([
                    "de_thi_id" => $de_thi_id,
                    "giao_vien_id" => $id_giao_vien,
                    "lop_hoc_id" => $lop_id
                ]);
                if (!$stmt->fetchColumn()) {
                    $loi = "Đề thi không hợp lệ, không thuộc tài khoản của bạn hoặc môn học chưa được phân công tại lớp đã chọn.";
                }

                if ($loi === "" && $hanh_dong === "cap_nhat") {
                    $stmt = $conn->prepare(
                        "SELECT k.id
                         FROM ky_thi AS k
                         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                         WHERE k.id = :ky_thi_id
                           AND d.giao_vien_id = :giao_vien_id
                                                     AND EXISTS (
                                                             SELECT 1
                                                             FROM phan_cong_giang_day AS pc
                                                             WHERE pc.giao_vien_id = d.giao_vien_id
                                                                 AND pc.lop_hoc_id = k.lop_hoc_id
                                                                 AND pc.mon_hoc_id = d.mon_hoc_id
                                                     )
                         FOR UPDATE"
                    );
                    $stmt->execute([
                        "ky_thi_id" => $post_ky_thi_id,
                        "giao_vien_id" => $id_giao_vien
                    ]);
                    if (!$stmt->fetchColumn()) {
                        $loi = "Bạn không có quyền chỉnh sửa kỳ thi này.";
                    } else {
                        $stmt = $conn->prepare("SELECT COUNT(*) FROM bai_lam WHERE ky_thi_id = :ky_thi_id");
                        $stmt->execute(["ky_thi_id" => $post_ky_thi_id]);
                        if ((int) $stmt->fetchColumn() > 0) {
                            $loi = "Kỳ thi đã có học sinh làm bài nên không thể chỉnh sửa.";
                        }
                    }
                }

                if ($loi === "") {
                    $bat_dau_sql = $bat_dau->format("Y-m-d H:i:s");
                    $ket_thuc_sql = $ket_thuc->format("Y-m-d H:i:s");
                    if ($hanh_dong === "tao") {
                        $stmt = $conn->prepare(
                            "INSERT INTO ky_thi
                                (ten_ky_thi, de_thi_id, lop_hoc_id, ngay_bat_dau, ngay_ket_thuc, trang_thai)
                             SELECT :ten_ky_thi, d.id, l.id, :ngay_bat_dau, :ngay_ket_thuc,
                                    CASE
                                        WHEN NOW() < :bat_dau_trang_thai THEN 'chua_bat_dau'
                                        WHEN NOW() < :ket_thuc_trang_thai THEN 'dang_dien_ra'
                                        ELSE 'da_ket_thuc'
                                    END
                             FROM de_thi AS d
                             INNER JOIN nguoi_dung AS u
                                 ON u.id = d.giao_vien_id
                                AND u.vai_tro = 'giaovien'
                                AND u.trang_thai_duyet = 'da_duyet'
                             INNER JOIN lop_hoc AS l ON l.id = :lop_hoc_id
                             INNER JOIN phan_cong_giang_day AS pc
                                 ON pc.giao_vien_id = d.giao_vien_id
                                AND pc.lop_hoc_id = l.id
                                AND pc.mon_hoc_id = d.mon_hoc_id
                             WHERE d.id = :de_thi_id
                               AND d.giao_vien_id = :giao_vien_id
                               AND d.khoi_lop IS NOT NULL
                               AND d.khoi_lop = l.khoi_lop
                               AND EXISTS (
                                   SELECT 1 FROM chi_tiet_de_thi AS ctd
                                   WHERE ctd.de_thi_id = d.id
                               )"
                        );
                        $stmt->execute([
                            "ten_ky_thi" => $ten_ky_thi,
                            "ngay_bat_dau" => $bat_dau_sql,
                            "ngay_ket_thuc" => $ket_thuc_sql,
                            "bat_dau_trang_thai" => $bat_dau_sql,
                            "ket_thuc_trang_thai" => $ket_thuc_sql,
                            "lop_hoc_id" => $lop_id,
                            "de_thi_id" => $de_thi_id,
                            "giao_vien_id" => $id_giao_vien
                        ]);
                    } else {
                        $stmt = $conn->prepare(
                            "UPDATE ky_thi AS k
                             INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                             INNER JOIN lop_hoc AS l ON l.id = :lop_hoc_id
                             INNER JOIN nguoi_dung AS u
                                 ON u.id = d.giao_vien_id
                                AND u.vai_tro = 'giaovien'
                                AND u.trang_thai_duyet = 'da_duyet'
                             SET k.ten_ky_thi = :ten_ky_thi,
                                 k.de_thi_id = :de_thi_id_moi,
                                 k.lop_hoc_id = l.id,
                                 k.ngay_bat_dau = :ngay_bat_dau,
                                 k.ngay_ket_thuc = :ngay_ket_thuc,
                                 k.trang_thai = CASE
                                     WHEN NOW() < :bat_dau_trang_thai THEN 'chua_bat_dau'
                                     WHEN NOW() < :ket_thuc_trang_thai THEN 'dang_dien_ra'
                                     ELSE 'da_ket_thuc'
                                 END
                             WHERE k.id = :ky_thi_id
                               AND d.giao_vien_id = :giao_vien_id
                               AND NOT EXISTS (
                                   SELECT 1 FROM bai_lam AS bl WHERE bl.ky_thi_id = k.id
                               )
                               AND EXISTS (
                                   SELECT 1
                                   FROM de_thi AS d_moi
                                   INNER JOIN nguoi_dung AS u_moi
                                       ON u_moi.id = d_moi.giao_vien_id
                                      AND u_moi.vai_tro = 'giaovien'
                                      AND u_moi.trang_thai_duyet = 'da_duyet'
                                   INNER JOIN phan_cong_giang_day AS pc_moi
                                       ON pc_moi.giao_vien_id = d_moi.giao_vien_id
                                      AND pc_moi.lop_hoc_id = l.id
                                      AND pc_moi.mon_hoc_id = d_moi.mon_hoc_id
                                   WHERE d_moi.id = :de_thi_id_kiem_tra
                                     AND d_moi.giao_vien_id = :giao_vien_id_kiem_tra
                                     AND d_moi.khoi_lop IS NOT NULL
                                     AND d_moi.khoi_lop = l.khoi_lop
                                     AND EXISTS (
                                         SELECT 1
                                         FROM chi_tiet_de_thi AS ctd
                                         WHERE ctd.de_thi_id = d_moi.id
                                     )
                               )"
                        );
                        $stmt->execute([
                            "lop_hoc_id" => $lop_id,
                            "ten_ky_thi" => $ten_ky_thi,
                            "de_thi_id_moi" => $de_thi_id,
                            "ngay_bat_dau" => $bat_dau_sql,
                            "ngay_ket_thuc" => $ket_thuc_sql,
                            "bat_dau_trang_thai" => $bat_dau_sql,
                            "ket_thuc_trang_thai" => $ket_thuc_sql,
                            "ky_thi_id" => $post_ky_thi_id,
                            "giao_vien_id" => $id_giao_vien,
                            "de_thi_id_kiem_tra" => $de_thi_id,
                            "giao_vien_id_kiem_tra" => $id_giao_vien
                        ]);
                    }

                    $da_luu = $hanh_dong === "tao" && $stmt->rowCount() === 1;
                    if ($hanh_dong === "cap_nhat") {
                        $stmt = $conn->prepare(
                            "SELECT k.id
                             FROM ky_thi AS k
                             INNER JOIN de_thi AS d ON d.id = k.de_thi_id
                             WHERE k.id = :ky_thi_id
                               AND k.ten_ky_thi = :ten_ky_thi
                               AND k.de_thi_id = :de_thi_id
                               AND k.lop_hoc_id = :lop_hoc_id
                               AND k.ngay_bat_dau = :ngay_bat_dau
                               AND k.ngay_ket_thuc = :ngay_ket_thuc
                               AND d.giao_vien_id = :giao_vien_id
                               AND NOT EXISTS (
                                   SELECT 1 FROM bai_lam AS bl WHERE bl.ky_thi_id = k.id
                               )
                             LIMIT 1"
                        );
                        $stmt->execute([
                            "ky_thi_id" => $post_ky_thi_id,
                            "ten_ky_thi" => $ten_ky_thi,
                            "de_thi_id" => $de_thi_id,
                            "lop_hoc_id" => $lop_id,
                            "ngay_bat_dau" => $bat_dau_sql,
                            "ngay_ket_thuc" => $ket_thuc_sql,
                            "giao_vien_id" => $id_giao_vien
                        ]);
                        $da_luu = (bool) $stmt->fetchColumn();
                    }

                    if ($da_luu) {
                        $conn->commit();
                        $_SESSION["thong_bao_ky_thi"] = $hanh_dong === "tao"
                            ? "Đã tạo kỳ thi thành công."
                            : "Đã cập nhật kỳ thi thành công.";
                        header("Location: quan_ly_ky_thi.php");
                        exit;
                    }
                    $loi = "Không thể lưu kỳ thi. Hãy kiểm tra quyền sở hữu đề thi, lớp và trạng thái kỳ thi.";
                }
                if ($conn->inTransaction()) {
                    $conn->rollBack();
                }
            }
        }
    }

    $stmt = $conn->prepare(
        "SELECT k.id, k.ky_thi_goc_id, k.ten_ky_thi, k.de_thi_id, k.lop_hoc_id, k.ngay_bat_dau, k.ngay_ket_thuc,
                d.ten_de, d.mon_hoc_id, m.ten_mon, l.ten_lop, l.khoi_lop, l.nam_hoc,
                (SELECT COUNT(*) FROM bai_lam AS bl WHERE bl.ky_thi_id = k.id) AS so_bai_lam,
                (
                d.khoi_lop = l.khoi_lop
                AND EXISTS (
                    SELECT 1
                    FROM phan_cong_giang_day AS pc
                    WHERE pc.giao_vien_id = :giao_vien_phan_cong
                      AND pc.lop_hoc_id = k.lop_hoc_id
                      AND pc.mon_hoc_id = d.mon_hoc_id
                )
                ) AS du_dieu_kien_tao_thi_lai,
                CASE
                    WHEN NOW() < k.ngay_bat_dau THEN 'chua_bat_dau'
                    WHEN NOW() < k.ngay_ket_thuc THEN 'dang_dien_ra'
                    ELSE 'da_ket_thuc'
                END AS trang_thai_thuc_te
         FROM ky_thi AS k
         INNER JOIN de_thi AS d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         INNER JOIN lop_hoc AS l ON l.id = k.lop_hoc_id
         WHERE d.giao_vien_id = :giao_vien_id
         ORDER BY k.ngay_bat_dau DESC, k.id DESC"
    );
    $stmt->execute([
        "giao_vien_phan_cong" => $id_giao_vien,
        "giao_vien_id" => $id_giao_vien
    ]);
    $danh_sach_ky_thi = $stmt->fetchAll();
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log($e->getMessage());
    if ($e instanceof PDOException) {
        http_response_code(500);
        exit("Không thể tải hoặc lưu kỳ thi lúc này.");
    }
    $loi = "Không thể hoàn tất thao tác. Vui lòng thử lại.";
}

$ho_ten = (string) $giao_vien["ho_ten"];
$ten_trang_thai = [
    "chua_bat_dau" => "Sắp diễn ra",
    "dang_dien_ra" => "Đang diễn ra",
    "da_ket_thuc" => "Đã kết thúc"
];
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Tạo và quản lý các kỳ thi của giáo viên.">
    <title>Quản lý kỳ thi | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
        .teacher-layout { min-height: 100vh; }
        .teacher-sidebar { position: fixed; z-index: 20; inset: 0 auto 0 0; display: flex; width: 264px; flex-direction: column; padding: 23px 16px 18px; border-right: 1px solid #e8eef7; background: #fff; }
        .teacher-brand { display: flex; min-height: 54px; align-items: center; gap: 10px; margin: 0 9px 32px; color: var(--navy); }
        .teacher-brand .brand-mark { width: 48px; height: 48px; }
        .teacher-brand .brand-copy strong { font-size: 10px; }
        .teacher-brand .brand-copy small { color: var(--muted); font-size: 8px; }
        .sidebar-caption { margin: 0 12px 10px; color: #91a0b8; font-size: 10px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase; }
        .teacher-nav { display: grid; gap: 5px; }
        .teacher-nav-link { display: flex; min-height: 43px; align-items: center; gap: 12px; padding: 0 12px; border-radius: 9px; color: #596b87; font-size: 12px; font-weight: 600; transition: background .15s ease, color .15s ease; }
        .teacher-nav-link i { width: 18px; color: #8091aa; font-size: 16px; text-align: center; }
        .teacher-nav-link:hover, .teacher-nav-link.active { background: #edf5ff; color: #0878f9; }
        .teacher-nav-link.active i { color: #0878f9; }
        .teacher-nav-link.is-disabled { color: #9aa7b9; cursor: not-allowed; }
        .teacher-nav-link.is-disabled i { color: #aab5c5; }
        .sidebar-bottom { margin-top: auto; padding-top: 14px; border-top: 1px solid #edf1f7; }
        .teacher-nav-link.logout, .teacher-nav-link.logout i { color: #d04d58; }
        .teacher-content { min-height: 100vh; margin-left: 264px; }
        .dashboard-topbar { position: sticky; z-index: 10; top: 0; display: flex; min-height: 76px; align-items: center; justify-content: space-between; padding: 12px clamp(20px, 4vw, 54px); border-bottom: 1px solid #e9eef6; background: rgba(255,255,255,.96); backdrop-filter: blur(12px); }
        .topbar-title { margin: 0; color: var(--navy); font-size: 17px; font-weight: 700; }
        .topbar-subtitle { margin: 3px 0 0; color: var(--muted); font-size: 11px; }
        .teacher-profile { display: flex; align-items: center; gap: 10px; }
        .profile-avatar { display: grid; width: 39px; height: 39px; place-items: center; border-radius: 50%; background: #e8f2ff; color: #0878f9; font-size: 15px; font-weight: 700; }
        .profile-avatar-image { display: block; object-fit: cover; }
        .profile-name, .profile-role { display: block; }
        .profile-name { color: #203452; font-size: 11px; font-weight: 700; }
        .profile-role { margin-top: 2px; color: #8391a7; font-size: 10px; }
        .dashboard-main { width: min(100%, 1440px); margin: 0 auto; padding: 30px clamp(20px, 4vw, 54px) 48px; }
        .page-heading { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 20px; }
        .page-heading h2 { margin: 0; color: var(--navy); font-size: 19px; font-weight: 700; }
        .page-heading p { margin: 5px 0 0; color: #71819a; font-size: 11px; }
        .page-heading .btn, .panel .btn { border-radius: 8px; font-size: 11px; }
        .panel { margin-bottom: 22px; padding: 20px 22px; border: 1px solid #e8eef7; border-radius: 14px; background: #fff; box-shadow: 0 5px 18px rgba(28,59,102,.035); }
        .panel h3 { margin: 0 0 15px; color: #203452; font-size: 13px; font-weight: 700; }
        .exam-form .form-label { color: #405572; font-size: 10px; font-weight: 600; }
        .exam-form .form-control, .exam-form .form-select { min-height: 39px; border-color: #dfe8f3; border-radius: 8px; color: #334967; font-family: var(--font); font-size: 11px; }
        .exam-list { display: grid; gap: 13px; }
        .exam-card { padding: 18px 20px; border: 1px solid #e8eef7; border-radius: 13px; background: #fff; box-shadow: 0 5px 18px rgba(28,59,102,.03); }
        .exam-card-head { display: flex; align-items: start; justify-content: space-between; gap: 17px; }
        .exam-card h3 { margin: 0 0 9px; color: #203452; font-size: 13px; font-weight: 700; }
        .exam-meta { display: flex; flex-wrap: wrap; gap: 7px; }
        .exam-tag { display: inline-flex; align-items: center; gap: 5px; padding: 6px 9px; border: 1px solid #dceaff; border-radius: 18px; background: #f3f8ff; color: #2665ae; font-size: 9px; font-weight: 600; }
        .exam-tag.status-upcoming { border-color: #dceaff; background: #f3f8ff; color: #2665ae; }
        .exam-tag.status-active { border-color: #bce8d5; background: #f0faf5; color: #177957; }
        .exam-tag.status-ended { border-color: #e5e9f0; background: #f5f6f8; color: #687b95; }
        .exam-detail { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 10px 20px; margin-top: 15px; padding-top: 13px; border-top: 1px solid #edf1f7; }
        .detail-item { display: flex; align-items: start; gap: 8px; color: #71819a; font-size: 10px; line-height: 1.6; }
        .detail-item i { margin-top: 1px; color: #8197b4; font-size: 13px; }
        .exam-actions { display: flex; flex: 0 0 auto; flex-wrap: wrap; justify-content: end; gap: 6px; }
        .exam-actions .btn { min-height: 32px; padding: 6px 9px; border-radius: 7px; font-size: 10px; white-space: nowrap; }
        .exam-empty { padding: 42px 18px; color: #7e8da3; font-size: 11px; text-align: center; }
        .exam-empty i { display: block; margin-bottom: 12px; color: #8ebcf4; font-size: 34px; }
        .sidebar-backdrop, .mobile-menu-button { display: none; }
        @media (max-width: 1050px) { .exam-card-head { flex-direction: column; } .exam-actions { justify-content: start; } }
        @media (max-width: 767.98px) {
            .teacher-sidebar { transform: translateX(-100%); transition: transform .2s ease; }
            .teacher-sidebar.is-open { transform: translateX(0); }
            .sidebar-backdrop.is-open { position: fixed; z-index: 15; inset: 0; display: block; border: 0; background: rgba(16,40,88,.42); }
            .teacher-content { margin-left: 0; }
            .dashboard-topbar { min-height: 68px; padding: 10px 18px; }
            .topbar-heading { display: flex; align-items: center; }
            .topbar-title { font-size: 14px; }
            .topbar-subtitle, .profile-copy { display: none; }
            .mobile-menu-button { display: inline-grid; width: 36px; height: 36px; flex: 0 0 36px; place-items: center; margin-right: 11px; border: 1px solid #e5edf8; border-radius: 9px; background: #fff; color: #31567f; font-size: 18px; }
            .dashboard-main { padding: 22px 16px 32px; }
            .panel { padding: 17px 15px; }
        }
        @media (max-width: 560px) { .page-heading { align-items: start; flex-direction: column; } .exam-detail { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="teacher-layout">
        <aside class="teacher-sidebar" id="teacherSidebar" aria-label="Menu giáo viên">
            <a class="teacher-brand" href="../index.php">
                <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy"><strong>HỆ THỐNG<br>THI TRẮC NGHIỆM</strong><small>KHU VỰC GIÁO VIÊN</small></span>
            </a>
            <p class="sidebar-caption">Không gian làm việc</p>
            <nav class="teacher-nav" aria-label="Điều hướng Dashboard">
                <a class="teacher-nav-link" href="index.php"><i class="bi bi-grid-1x2-fill" aria-hidden="true"></i><span>Tổng quan</span></a>
                <a class="teacher-nav-link" href="lop_giang_day.php"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i><span>Lớp giảng dạy</span></a>
                <a class="teacher-nav-link" href="quan_ly_cau_hoi.php"><i class="bi bi-patch-question" aria-hidden="true"></i><span>Quản lý câu hỏi</span></a>
                <a class="teacher-nav-link" href="quan_ly_de_thi.php"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><span>Quản lý đề thi</span></a>
                <a class="teacher-nav-link active" href="quan_ly_ky_thi.php" aria-current="page"><i class="bi bi-calendar2-event" aria-hidden="true"></i><span>Quản lý kỳ thi</span></a>
                <a class="teacher-nav-link" href="ket_qua_thi.php"><i class="bi bi-bar-chart-line" aria-hidden="true"></i><span>Kết quả thi</span></a>
                <a class="teacher-nav-link" href="danh_sach_giao_vien.php"><i class="bi bi-people" aria-hidden="true"></i><span>Danh sách giáo viên</span></a>
                <a class="teacher-nav-link" href="ho_so.php"><i class="bi bi-person-vcard" aria-hidden="true"></i><span>Hồ sơ cá nhân</span></a>
            </nav>
            <div class="sidebar-bottom"><a class="teacher-nav-link logout" href="../dang_xuat.php"><i class="bi bi-box-arrow-left" aria-hidden="true"></i><span>Đăng xuất</span></a></div>
        </aside>
        <button class="sidebar-backdrop" id="sidebarBackdrop" type="button" aria-label="Đóng menu"></button>

        <div class="teacher-content">
            <header class="dashboard-topbar">
                <div class="topbar-heading">
                    <button class="mobile-menu-button" id="menuToggle" type="button" aria-label="Mở menu" aria-controls="teacherSidebar" aria-expanded="false"><i class="bi bi-list" aria-hidden="true"></i></button>
                    <div><h1 class="topbar-title">Quản lý kỳ thi</h1><p class="topbar-subtitle">Tạo và theo dõi lịch thi của các lớp</p></div>
                </div>
                <div class="teacher-profile"><?= hien_thi_avatar_giao_vien(
                    isset($giao_vien["anh_dai_dien"]) ? (string) $giao_vien["anh_dai_dien"] : null,
                    $ho_ten
                ) ?><span class="profile-copy"><span class="profile-name"><?= $escape($ho_ten) ?></span><span class="profile-role">Giáo viên đã được phê duyệt</span></span></div>
            </header>

            <main class="dashboard-main">
                <div class="page-heading">
                    <div><h2><?= $che_do_sua ? "Chỉnh sửa kỳ thi" : ($ky_thi_goc_tao_lai !== null ? "Tạo kỳ thi lại" : "Kỳ thi của tôi") ?></h2><p>Chỉ chọn đề thi do bạn tạo và có ít nhất một câu hỏi.</p></div>
                    <?php if ($che_do_sua || $ky_thi_goc_tao_lai !== null): ?><a class="btn btn-outline-primary" href="quan_ly_ky_thi.php"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Quay lại danh sách</a><?php else: ?><a class="btn btn-primary" href="#formKyThi"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tạo kỳ thi</a><?php endif; ?>
                </div>
                <?php if ($thong_bao !== ""): ?><div class="alert alert-info small" role="status"><?= $escape($thong_bao) ?></div><?php endif; ?>
                <?php if ($loi !== ""): ?><div class="alert alert-danger small" role="alert"><?= $escape($loi) ?></div><?php endif; ?>
                <?php if ($ky_thi_goc_tao_lai === null && count($de_thi_hop_le) === 0): ?><div class="alert alert-warning small" role="status">Bạn chưa có đề thi đủ điều kiện. Hãy tạo đề thi có ít nhất một câu hỏi trong <a href="quan_ly_de_thi.php">Quản lý đề thi</a> trước.</div><?php endif; ?>
                <?php if (count($lop_hoc) === 0): ?><div class="alert alert-warning small" role="status">Hiện chưa có lớp học để phân công kỳ thi.</div><?php endif; ?>

                <?php if ($ky_thi_goc_tao_lai !== null): ?>
                    <section class="panel" id="formThiLai" aria-labelledby="formThiLaiTitle">
                        <h3 id="formThiLaiTitle">Thông tin kỳ thi gốc và kỳ thi lại</h3>
                        <div class="row g-3 mb-3">
                            <div class="col-md-6"><div class="small text-secondary">Kỳ thi gốc</div><strong><?= $escape($ky_thi_goc_tao_lai["ten_ky_thi"]) ?></strong></div>
                            <div class="col-md-6"><div class="small text-secondary">Lớp / khối / năm học</div><strong><?= $escape($ky_thi_goc_tao_lai["ten_lop"]) ?> · Khối <?= $escape($ky_thi_goc_tao_lai["khoi_lop_lop"]) ?> · <?= $escape($ky_thi_goc_tao_lai["nam_hoc"]) ?></strong></div>
                            <div class="col-md-6"><div class="small text-secondary">Môn học</div><strong><?= $escape($ky_thi_goc_tao_lai["ten_mon"]) ?></strong></div>
                            <div class="col-md-6"><div class="small text-secondary">Đề thi gốc</div><strong><?= $escape($ky_thi_goc_tao_lai["ten_de"]) ?></strong></div>
                        </div>
                        <?php if (count($de_thi_tao_lai_hop_le) === 0): ?>
                            <div class="alert alert-warning small" role="status">Không có đề thi cùng môn và khối, có câu hỏi, thuộc quyền quản lý và phù hợp phân công hiện tại của bạn.</div>
                        <?php endif; ?>
                        <form class="exam-form" method="post" action="quan_ly_ky_thi.php?tao_thi_lai=<?= (int) $ky_thi_goc_tao_lai["id"] ?>#formThiLai">
                            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION["csrf_ky_thi"]) ?>">
                            <input type="hidden" name="hanh_dong" value="tao_thi_lai">
                            <input type="hidden" name="ky_thi_goc_id" value="<?= (int) $ky_thi_goc_tao_lai["id"] ?>">
                            <div class="row g-3">
                                <div class="col-lg-6">
                                    <label class="form-label" for="tenKyThiLai">Tên kỳ thi lại</label>
                                    <input class="form-control" id="tenKyThiLai" name="ten_ky_thi" type="text" maxlength="200" required value="<?= $escape($du_lieu_form_tao_lai["ten_ky_thi"]) ?>">
                                </div>
                                <div class="col-lg-6">
                                    <label class="form-label" for="deThiLai">Đề thi kỳ thi lại</label>
                                    <select class="form-select" id="deThiLai" name="de_thi_id" required <?= count($de_thi_tao_lai_hop_le) === 0 ? "disabled" : "" ?>>
                                        <option value="">Chọn đề thi cùng môn và khối</option>
                                        <?php foreach ($de_thi_tao_lai_hop_le as $de_thi): ?>
                                            <option value="<?= (int) $de_thi["id"] ?>" <?= (string) $du_lieu_form_tao_lai["de_thi_id"] === (string) $de_thi["id"] ? "selected" : "" ?>><?= $escape($de_thi["ten_de"]) ?> · <?= $escape($de_thi["ten_mon"]) ?> · Khối <?= $escape($de_thi["khoi_lop"]) ?> (<?= (int) $de_thi["thoi_gian"] ?> phút)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="ngayBatDauThiLai">Thời gian bắt đầu</label>
                                    <input class="form-control" id="ngayBatDauThiLai" name="ngay_bat_dau" type="datetime-local" required value="<?= $escape($du_lieu_form_tao_lai["ngay_bat_dau"]) ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="ngayKetThucThiLai">Thời gian kết thúc</label>
                                    <input class="form-control" id="ngayKetThucThiLai" name="ngay_ket_thuc" type="datetime-local" required value="<?= $escape($du_lieu_form_tao_lai["ngay_ket_thuc"]) ?>">
                                </div>
                                <div class="col-12 d-flex flex-wrap gap-2">
                                    <button class="btn btn-primary" type="submit" <?= count($de_thi_tao_lai_hop_le) === 0 ? "disabled" : "" ?>>
                                        <i class="bi bi-check2 me-1" aria-hidden="true"></i>Tạo kỳ thi lại
                                    </button>
                                    <a class="btn btn-outline-secondary" href="quan_ly_ky_thi.php">Hủy</a>
                                </div>
                            </div>
                        </form>
                    </section>
                <?php else: ?>
                <section class="panel" id="formKyThi" aria-labelledby="formTitle">
                    <h3 id="formTitle"><?= $che_do_sua ? "Cập nhật thông tin kỳ thi" : "Tạo kỳ thi mới" ?></h3>
                    <form class="exam-form" method="post" action="quan_ly_ky_thi.php<?= $che_do_sua ? "?sua=" . (int) $de_thi_dang_sua["id"] : "" ?>">
                        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION["csrf_ky_thi"]) ?>">
                        <input type="hidden" name="hanh_dong" value="<?= $che_do_sua ? "cap_nhat" : "tao" ?>">
                        <?php if ($che_do_sua): ?><input type="hidden" name="ky_thi_id" value="<?= (int) $de_thi_dang_sua["id"] ?>"><?php endif; ?>
                        <div class="row g-3">
                            <div class="col-lg-6">
                                <label class="form-label" for="tenKyThi">Tên kỳ thi</label>
                                <input class="form-control" id="tenKyThi" name="ten_ky_thi" type="text" maxlength="200" required value="<?= $escape($du_lieu_form["ten_ky_thi"]) ?>">
                            </div>
                            <div class="col-lg-6">
                                <label class="form-label" for="deThi">Đề thi</label>
                                <select class="form-select" id="deThi" name="de_thi_id" required <?= count($de_thi_hop_le) === 0 ? "disabled" : "" ?>>
                                    <option value="">Chọn đề thi</option>
                                    <?php foreach ($de_thi_hop_le as $de_thi): ?>
                                        <option value="<?= (int) $de_thi["id"] ?>" data-mon-hoc-id="<?= (int) $de_thi["mon_hoc_id"] ?>" data-khoi-lop="<?= $de_thi["khoi_lop"] === null ? "" : $escape($de_thi["khoi_lop"]) ?>" <?= (string) $du_lieu_form["de_thi_id"] === (string) $de_thi["id"] ? "selected" : "" ?>>
                                            <?= $escape($de_thi["ten_de"]) ?> — <?= $escape($de_thi["ten_mon"]) ?> · <?= $de_thi["khoi_lop"] === null ? "Chưa phân loại" : "Khối " . $escape($de_thi["khoi_lop"]) ?> (<?= (int) $de_thi["so_cau_hoi"] ?> câu)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-lg-4 col-sm-6">
                                <label class="form-label" for="lopHoc">Lớp tham gia</label>
                                <select class="form-select" id="lopHoc" name="lop_hoc_id" required <?= count($lop_hoc) === 0 ? "disabled" : "" ?>>
                                    <option value="">Chọn lớp</option>
                                    <?php foreach ($lop_hoc as $lop): ?>
                                        <option value="<?= (int) $lop["id"] ?>" data-khoi-lop="<?= $escape($lop["khoi_lop"]) ?>" <?= (string) $du_lieu_form["lop_hoc_id"] === (string) $lop["id"] ? "selected" : "" ?>>
                                            <?= $escape($lop["ten_lop"]) ?> · Khối <?= $escape($lop["khoi_lop"]) ?> · <?= $escape($lop["nam_hoc"]) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="small text-secondary mt-2" id="examFilterMessage" role="status" aria-live="polite" hidden></div>
                            </div>
                            <div class="col-lg-4 col-sm-6">
                                <label class="form-label" for="ngayBatDau">Thời gian bắt đầu</label>
                                <input class="form-control" id="ngayBatDau" name="ngay_bat_dau" type="datetime-local" required value="<?= $escape($du_lieu_form["ngay_bat_dau"]) ?>">
                            </div>
                            <div class="col-lg-4 col-sm-6">
                                <label class="form-label" for="ngayKetThuc">Thời gian kết thúc</label>
                                <input class="form-control" id="ngayKetThuc" name="ngay_ket_thuc" type="datetime-local" required value="<?= $escape($du_lieu_form["ngay_ket_thuc"]) ?>">
                            </div>
                            <div class="col-12 d-flex flex-wrap gap-2">
                                <button class="btn btn-primary" type="submit" <?= count($de_thi_hop_le) === 0 || count($lop_hoc) === 0 ? "disabled" : "" ?>>
                                    <i class="bi bi-check2 me-1" aria-hidden="true"></i><?= $che_do_sua ? "Lưu thay đổi" : "Tạo kỳ thi" ?>
                                </button>
                                <?php if ($che_do_sua): ?><a class="btn btn-outline-secondary" href="quan_ly_ky_thi.php">Hủy chỉnh sửa</a><?php endif; ?>
                            </div>
                        </div>
                    </form>
                    <p class="small text-secondary mt-3 mb-0">Cấu trúc hiện tại hỗ trợ một lớp cho mỗi kỳ thi. Nếu cần gán nhiều lớp cho cùng một kỳ thi, cần thiết kế bảng liên kết riêng sau khi được xác nhận.</p>
                </section>
                <?php endif; ?>

                <section aria-labelledby="examListTitle">
                    <div class="d-flex justify-content-between align-items-end gap-3 mb-3">
                        <div><h2 id="examListTitle" class="h6 fw-bold mb-1">Danh sách kỳ thi</h2><p class="text-secondary small mb-0"><?= count($danh_sach_ky_thi) ?> kỳ thi</p></div>
                    </div>
                    <?php if (count($danh_sach_ky_thi) > 0): ?>
                        <div class="exam-list">
                            <?php foreach ($danh_sach_ky_thi as $ky_thi): ?>
                                <?php $status = $ky_thi["trang_thai_thuc_te"]; ?>
                                <article class="exam-card">
                                    <div class="exam-card-head">
                                        <div class="flex-grow-1">
                                            <h3><?= $escape($ky_thi["ten_ky_thi"]) ?></h3>
                                            <div class="exam-meta">
                                                <span class="exam-tag"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><?= $escape($ky_thi["ten_de"]) ?></span>
                                                <span class="exam-tag"><i class="bi bi-people" aria-hidden="true"></i><?= $escape($ky_thi["ten_lop"]) ?> · Khối <?= $escape($ky_thi["khoi_lop"]) ?></span>
                                                <span class="exam-tag"><i class="bi bi-list-check" aria-hidden="true"></i><?= (int) $ky_thi["so_bai_lam"] ?> bài làm</span>
                                                <span class="exam-tag status-<?= $status === "chua_bat_dau" ? "upcoming" : ($status === "dang_dien_ra" ? "active" : "ended") ?>">
                                                    <i class="bi <?= $status === "chua_bat_dau" ? "bi-clock" : ($status === "dang_dien_ra" ? "bi-play-circle" : "bi-check-circle") ?>" aria-hidden="true"></i>
                                                    <?= $escape($ten_trang_thai[$status] ?? "Không xác định") ?>
                                                </span>
                                            </div>
                                            <div class="exam-detail">
                                                <div class="detail-item"><i class="bi bi-calendar-event" aria-hidden="true"></i><span>Bắt đầu: <?= $escape(date("d/m/Y H:i", strtotime($ky_thi["ngay_bat_dau"]))) ?></span></div>
                                                <div class="detail-item"><i class="bi bi-calendar-check" aria-hidden="true"></i><span>Kết thúc: <?= $escape(date("d/m/Y H:i", strtotime($ky_thi["ngay_ket_thuc"]))) ?></span></div>
                                                <div class="detail-item"><i class="bi bi-mortarboard" aria-hidden="true"></i><span>Năm học: <?= $escape($ky_thi["nam_hoc"]) ?></span></div>
                                            </div>
                                        </div>
                                        <div class="exam-actions">
                                            <?php if ((int) $ky_thi["so_bai_lam"] === 0): ?>
                                                <a class="btn btn-outline-primary" href="quan_ly_ky_thi.php?sua=<?= (int) $ky_thi["id"] ?>"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Chỉnh sửa</a>
                                                <form method="post" action="quan_ly_ky_thi.php" onsubmit="return confirm('Hủy kỳ thi này? Bản ghi sẽ được giữ lại và chuyển trạng thái thành Đã kết thúc.');">
                                                    <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION["csrf_ky_thi"]) ?>">
                                                    <input type="hidden" name="hanh_dong" value="huy">
                                                    <input type="hidden" name="ky_thi_id" value="<?= (int) $ky_thi["id"] ?>">
                                                    <button class="btn btn-outline-danger" type="submit"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Hủy kỳ thi</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="small text-secondary">Không thể chỉnh sửa hoặc hủy khi đã có bài làm</span>
                                            <?php endif; ?>
                                            <?php if ($ky_thi["ky_thi_goc_id"] === null && $status === "da_ket_thuc" && (int) $ky_thi["du_dieu_kien_tao_thi_lai"] === 1): ?>
                                                <a class="btn btn-outline-success" href="quan_ly_ky_thi.php?tao_thi_lai=<?= (int) $ky_thi["id"] ?>#formThiLai"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Tạo kỳ thi lại</a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="exam-empty" role="status"><i class="bi bi-calendar2-event" aria-hidden="true"></i>Bạn chưa tạo kỳ thi nào. Hãy chọn một đề thi có câu hỏi và lớp tham gia ở biểu mẫu phía trên.</div>
                    <?php endif; ?>
                </section>
            </main>
        </div>
    </div>
    <script>
        (() => {
            const sidebar = document.getElementById("teacherSidebar");
            const backdrop = document.getElementById("sidebarBackdrop");
            const toggle = document.getElementById("menuToggle");
            const setMenuOpen = (isOpen) => {
                sidebar.classList.toggle("is-open", isOpen);
                backdrop.classList.toggle("is-open", isOpen);
                toggle.setAttribute("aria-expanded", String(isOpen));
            };
            toggle.addEventListener("click", () => setMenuOpen(!sidebar.classList.contains("is-open")));
            backdrop.addEventListener("click", () => setMenuOpen(false));
            sidebar.querySelectorAll("a[aria-disabled='true']").forEach((link) => link.addEventListener("click", (event) => event.preventDefault()));
            sidebar.querySelectorAll("a:not([aria-disabled='true'])").forEach((link) => link.addEventListener("click", () => setMenuOpen(false)));
            const start = document.getElementById("ngayBatDau");
            const end = document.getElementById("ngayKetThuc");
            const classSelect = document.getElementById("lopHoc");
            const examSelect = document.getElementById("deThi");
            const examFilterMessage = document.getElementById("examFilterMessage");
            const assignmentsByClass = <?= json_encode($mon_hoc_theo_lop, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            const filterExamsByClass = () => {
                const selectedClass = classSelect.value
                    ? classSelect.options[classSelect.selectedIndex]
                    : null;
                const assignedSubjects = selectedClass
                    ? assignmentsByClass[classSelect.value] || {}
                    : null;
                const classGrade = selectedClass ? selectedClass.dataset.khoiLop : "";
                let selectedExamAllowed = examSelect.value === "";
                let visibleExamCount = 0;
                Array.from(examSelect.options).forEach((option) => {
                    if (option.value === "") return;
                    const examGrade = option.dataset.khoiLop || "";
                    const isAllowed = examGrade !== ""
                        && (!assignedSubjects
                            || Object.prototype.hasOwnProperty.call(assignedSubjects, option.dataset.monHocId))
                        && (!selectedClass || (classGrade !== "" && examGrade === classGrade));
                    option.hidden = !isAllowed;
                    option.disabled = !isAllowed;
                    if (isAllowed) visibleExamCount += 1;
                    if (option.selected && !isAllowed) selectedExamAllowed = false;
                });
                if (!selectedExamAllowed) examSelect.value = "";
                if (examFilterMessage) {
                    if (!selectedClass) {
                        examFilterMessage.textContent = "";
                        examFilterMessage.hidden = true;
                    } else if (visibleExamCount === 0) {
                        examFilterMessage.textContent = "Chưa có đề thi phù hợp với môn học và khối lớp đã chọn.";
                        examFilterMessage.hidden = false;
                    } else {
                        examFilterMessage.textContent = "";
                        examFilterMessage.hidden = true;
                    }
                }
            };
            if (classSelect && examSelect) {
                classSelect.addEventListener("change", filterExamsByClass);
                filterExamsByClass();
            }
            if (start && end) {
                start.addEventListener("change", () => {
                    end.min = start.value;
                    if (end.value && end.value <= start.value) end.value = "";
                });
                if (start.value) end.min = start.value;
            }
        })();
    </script>
</body>
</html>
