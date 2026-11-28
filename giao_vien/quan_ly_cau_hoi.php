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
    !isset($_SESSION["csrf_cau_hoi"])
    || !is_string($_SESSION["csrf_cau_hoi"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_cau_hoi"]) !== 1
) {
    $_SESSION["csrf_cau_hoi"] = bin2hex(random_bytes(32));
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$thong_bao = $_SESSION["thong_bao_cau_hoi"] ?? "";
unset($_SESSION["thong_bao_cau_hoi"]);
$loi = "";
$du_lieu_form = [
    "id" => null,
    "mon_hoc_id" => "",
    "noi_dung" => "",
    "dap_an_a" => "",
    "dap_an_b" => "",
    "dap_an_c" => "",
    "dap_an_d" => "",
    "dap_an_dung" => "",
    "muc_do" => "trung_binh"
];
$che_do_sua = false;
$ten_tim_kiem = isset($_GET["tu_khoa"]) && is_string($_GET["tu_khoa"])
    ? trim($_GET["tu_khoa"])
    : "";
$mon_hoc_loc = isset($_GET["mon_hoc_id"]) && is_string($_GET["mon_hoc_id"])
    ? filter_var($_GET["mon_hoc_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$mon_hoc_loc = $mon_hoc_loc === false ? null : $mon_hoc_loc;
$khoi_lop_loc = isset($_GET["khoi_lop"]) && is_string($_GET["khoi_lop"])
    && in_array($_GET["khoi_lop"], ["10", "11", "12", "chua_phan_loai"], true)
    ? $_GET["khoi_lop"]
    : null;
$id_sua = isset($_GET["sua"]) && is_string($_GET["sua"])
    ? filter_var($_GET["sua"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$id_sua = $id_sua === false ? null : $id_sua;
$id_giao_vien = (int) $_SESSION["user_id"];
$cac_mon_khoi_duoc_phan_cong = [];
$khoi_lop_theo_mon = [];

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
        "SELECT DISTINCT
                m.id AS mon_hoc_id,
                m.ten_mon,
                l.khoi_lop
         FROM phan_cong_giang_day AS pc
         INNER JOIN lop_hoc AS l ON l.id = pc.lop_hoc_id
         INNER JOIN mon_hoc AS m ON m.id = pc.mon_hoc_id
         WHERE pc.giao_vien_id = :giao_vien_id
           AND l.khoi_lop IS NOT NULL
         ORDER BY CAST(l.khoi_lop AS UNSIGNED), m.ten_mon"
    );
    $stmt->execute(["giao_vien_id" => $id_giao_vien]);
    $cac_mon_khoi_duoc_phan_cong = $stmt->fetchAll();
    foreach ($cac_mon_khoi_duoc_phan_cong as $mon_khoi) {
        $mon_hoc_id = (int) $mon_khoi["mon_hoc_id"];
        if (!isset($khoi_lop_theo_mon[$mon_hoc_id])) {
            $khoi_lop_theo_mon[$mon_hoc_id] = [
                "ten_mon" => (string) $mon_khoi["ten_mon"],
                "khoi_lop" => []
            ];
        }
        $khoi_lop_theo_mon[$mon_hoc_id]["khoi_lop"][] = (string) $mon_khoi["khoi_lop"];
    }

    $stmt = $conn->prepare(
        "SELECT DISTINCT m.id, m.ten_mon
         FROM giao_vien_mon_hoc AS gm
         INNER JOIN mon_hoc AS m ON m.id = gm.mon_hoc_id
         WHERE gm.giao_vien_id = :id
         ORDER BY m.ten_mon"
    );
    $stmt->execute(["id" => $id_giao_vien]);
    $cac_mon_hoc = $stmt->fetchAll();
    $mon_hoc_duoc_giao = [];
    foreach ($cac_mon_hoc as $mon_hoc) {
        $mon_hoc_duoc_giao[(int) $mon_hoc["id"]] = true;
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $token_gui_len = $_POST["csrf_token"] ?? "";
        $hanh_dong = $_POST["hanh_dong"] ?? "";

        if (
            !is_string($token_gui_len)
            || !hash_equals($_SESSION["csrf_cau_hoi"], $token_gui_len)
        ) {
            $loi = "Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang và thử lại.";
        } elseif (!is_string($hanh_dong) || !in_array($hanh_dong, ["them", "sua", "xoa"], true)) {
            $loi = "Thao tác không hợp lệ.";
        } else {
            $question_id_raw = $_POST["cau_hoi_id"] ?? "";
            $question_id = is_string($question_id_raw)
                ? filter_var($question_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
                : false;

            if ($hanh_dong !== "them" && $question_id === false) {
                $loi = "Câu hỏi cần thao tác không hợp lệ.";
            } elseif ($hanh_dong === "xoa") {
                $stmt = $conn->prepare(
                    "SELECT q.id
                     FROM cau_hoi AS q
                     WHERE q.id = :cau_hoi_id
                       AND q.giao_vien_id = :giao_vien_id
                       AND EXISTS (
                           SELECT 1
                           FROM giao_vien_mon_hoc AS gm
                           WHERE gm.giao_vien_id = q.giao_vien_id
                             AND gm.mon_hoc_id = q.mon_hoc_id
                       )
                     LIMIT 1"
                );
                $stmt->execute([
                    "cau_hoi_id" => $question_id,
                    "giao_vien_id" => $id_giao_vien
                ]);

                if (!$stmt->fetchColumn()) {
                    $loi = "Bạn không có quyền xóa câu hỏi này hoặc môn học không còn được phân công.";
                } else {
                    try {
                        $stmt = $conn->prepare(
                            "DELETE FROM cau_hoi
                             WHERE id = :cau_hoi_id AND giao_vien_id = :giao_vien_id"
                        );
                        $stmt->execute([
                            "cau_hoi_id" => $question_id,
                            "giao_vien_id" => $id_giao_vien
                        ]);

                        if ($stmt->rowCount() === 1) {
                            $_SESSION["thong_bao_cau_hoi"] = "Đã xóa câu hỏi.";
                            header("Location: quan_ly_cau_hoi.php");
                            exit;
                        }

                        $loi = "Không thể xóa câu hỏi. Câu hỏi có thể đã được sử dụng trong đề thi.";
                    } catch (PDOException $e) {
                        error_log($e->getMessage());
                        $loi = "Không thể xóa câu hỏi vì câu hỏi này có thể đang được sử dụng trong đề thi.";
                    }
                }
            } else {
                $mon_id_raw = $_POST["mon_hoc_id"] ?? "";
                $mon_id = is_string($mon_id_raw)
                    ? filter_var($mon_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
                    : false;
                $khoi_lop_raw = $_POST["khoi_lop"] ?? "";
                $khoi_lop = is_string($khoi_lop_raw)
                    && in_array($khoi_lop_raw, ["10", "11", "12"], true)
                    ? $khoi_lop_raw
                    : false;
                $noi_dung = isset($_POST["noi_dung"]) && is_string($_POST["noi_dung"])
                    ? trim($_POST["noi_dung"])
                    : "";
                $dap_an = [];
                foreach (["a", "b", "c", "d"] as $chu_cai) {
                    $gia_tri = $_POST["dap_an_" . $chu_cai] ?? "";
                    $dap_an[$chu_cai] = is_string($gia_tri) ? trim($gia_tri) : "";
                }
                $dap_an_dung = isset($_POST["dap_an_dung"]) && is_string($_POST["dap_an_dung"])
                    ? $_POST["dap_an_dung"]
                    : "";
                $muc_do = isset($_POST["muc_do"]) && is_string($_POST["muc_do"])
                    ? $_POST["muc_do"]
                    : "";
                $du_lieu_form = [
                    "id" => $question_id === false ? null : $question_id,
                    "mon_hoc_id" => $mon_id === false ? "" : (string) $mon_id,
                    "khoi_lop" => $khoi_lop === false ? "" : $khoi_lop,
                    "noi_dung" => $noi_dung,
                    "dap_an_a" => $dap_an["a"],
                    "dap_an_b" => $dap_an["b"],
                    "dap_an_c" => $dap_an["c"],
                    "dap_an_d" => $dap_an["d"],
                    "dap_an_dung" => $dap_an_dung,
                    "muc_do" => $muc_do
                ];

                if ($hanh_dong === "sua") {
                    $stmt = $conn->prepare(
                        "SELECT id, mon_hoc_id
                         FROM cau_hoi
                         WHERE id = :cau_hoi_id
                           AND giao_vien_id = :giao_vien_id
                         LIMIT 1"
                    );
                    $stmt->execute([
                        "cau_hoi_id" => $question_id,
                        "giao_vien_id" => $id_giao_vien
                    ]);
                    $cau_hoi_so_huu = $stmt->fetch();
                    if (!$cau_hoi_so_huu) {
                        $loi = "Bạn không có quyền chỉnh sửa câu hỏi này.";
                    } elseif (!isset($mon_hoc_duoc_giao[(int) $cau_hoi_so_huu["mon_hoc_id"]])) {
                        $loi = "Môn học của câu hỏi này không còn được phân công cho bạn.";
                    }
                }

                if (
                    $loi === ""
                    && ($mon_id === false || !isset($mon_hoc_duoc_giao[(int) $mon_id]))
                ) {
                    $loi = "Vui lòng chọn môn học được phân công cho bạn.";
                } elseif ($loi === "" && $khoi_lop === false) {
                    $loi = "Vui lòng chọn khối lớp hợp lệ.";
                } elseif ($loi === "" && $noi_dung === "") {
                    $loi = "Vui lòng nhập nội dung câu hỏi.";
                } elseif (
                    $loi === ""
                    && (strlen($noi_dung) > 60000
                        || strlen($dap_an["a"]) > 60000
                        || strlen($dap_an["b"]) > 60000
                        || strlen($dap_an["c"]) > 60000
                        || strlen($dap_an["d"]) > 60000)
                ) {
                    $loi = "Nội dung câu hỏi và mỗi lựa chọn không được vượt quá 60.000 byte.";
                } elseif (
                    $loi === ""
                    && ($dap_an["a"] === "" || $dap_an["b"] === "" || $dap_an["c"] === "" || $dap_an["d"] === "")
                ) {
                    $loi = "Vui lòng nhập đầy đủ cả bốn lựa chọn A, B, C và D.";
                } elseif (
                    $loi === ""
                    && !in_array($dap_an_dung, ["A", "B", "C", "D"], true)
                ) {
                    $loi = "Vui lòng chọn một đáp án đúng trong A, B, C hoặc D.";
                } elseif (
                    $loi === ""
                    && !in_array($muc_do, ["de", "trung_binh", "kho"], true)
                ) {
                    $loi = "Mức độ câu hỏi không hợp lệ.";
                }

                if ($loi === "" && $hanh_dong === "them") {
                    $stmt = $conn->prepare(
                        "SELECT 1
                         FROM phan_cong_giang_day AS pc
                         INNER JOIN lop_hoc AS l ON l.id = pc.lop_hoc_id
                         WHERE pc.giao_vien_id = :giao_vien_id
                           AND pc.mon_hoc_id = :mon_hoc_id
                           AND l.khoi_lop = :khoi_lop
                         LIMIT 1"
                    );
                    $stmt->execute([
                        "giao_vien_id" => $id_giao_vien,
                        "mon_hoc_id" => $mon_id,
                        "khoi_lop" => $khoi_lop
                    ]);
                    if (!$stmt->fetchColumn()) {
                        $loi = "Bạn chưa được phân công dạy môn học ở khối lớp đã chọn.";
                    }
                } elseif ($loi === "" && $hanh_dong === "sua") {
                    $stmt = $conn->prepare(
                        "SELECT 1
                         FROM phan_cong_giang_day AS pc
                         INNER JOIN lop_hoc AS l ON l.id = pc.lop_hoc_id
                         WHERE pc.giao_vien_id = :giao_vien_id_sua
                           AND pc.mon_hoc_id = :mon_hoc_id_sua
                           AND l.khoi_lop = :khoi_lop_sua
                         LIMIT 1"
                    );
                    $stmt->execute([
                        "giao_vien_id_sua" => $id_giao_vien,
                        "mon_hoc_id_sua" => $mon_id,
                        "khoi_lop_sua" => $khoi_lop
                    ]);
                    if (!$stmt->fetchColumn()) {
                        $loi = "Bạn chưa được phân công dạy môn học ở khối lớp đã chọn.";
                    }
                }

                if ($loi === "") {
                    if ($hanh_dong === "them") {
                        $stmt = $conn->prepare(
                            "INSERT INTO cau_hoi
                                (mon_hoc_id, khoi_lop, giao_vien_id, noi_dung, dap_an_a, dap_an_b, dap_an_c, dap_an_d, dap_an_dung, muc_do)
                             SELECT :mon_hoc_id, :khoi_lop_gan, u.id, :noi_dung, :dap_an_a, :dap_an_b, :dap_an_c, :dap_an_d, :dap_an_dung, :muc_do
                             FROM nguoi_dung AS u
                             WHERE u.id = :giao_vien_id
                               AND u.vai_tro = 'giaovien'
                               AND u.trang_thai_duyet = 'da_duyet'
                               AND EXISTS (
                                   SELECT 1 FROM giao_vien_mon_hoc AS gm
                                   WHERE gm.giao_vien_id = u.id AND gm.mon_hoc_id = :mon_hoc_kiem_tra
                               )
                               AND EXISTS (
                                   SELECT 1
                                   FROM phan_cong_giang_day AS pc
                                   INNER JOIN lop_hoc AS l ON l.id = pc.lop_hoc_id
                                   WHERE pc.giao_vien_id = :giao_vien_phan_cong
                                     AND pc.mon_hoc_id = :mon_hoc_phan_cong
                                     AND l.khoi_lop = :khoi_lop_phan_cong
                               )"
                        );
                        $stmt->execute([
                            "mon_hoc_id" => $mon_id,
                            "khoi_lop_gan" => $khoi_lop,
                            "noi_dung" => $noi_dung,
                            "dap_an_a" => $dap_an["a"],
                            "dap_an_b" => $dap_an["b"],
                            "dap_an_c" => $dap_an["c"],
                            "dap_an_d" => $dap_an["d"],
                            "dap_an_dung" => $dap_an_dung,
                            "muc_do" => $muc_do,
                            "giao_vien_id" => $id_giao_vien,
                            "mon_hoc_kiem_tra" => $mon_id,
                            "giao_vien_phan_cong" => $id_giao_vien,
                            "mon_hoc_phan_cong" => $mon_id,
                            "khoi_lop_phan_cong" => $khoi_lop
                        ]);

                        if ($stmt->rowCount() === 1) {
                            $_SESSION["thong_bao_cau_hoi"] = "Đã thêm câu hỏi vào ngân hàng.";
                            header("Location: quan_ly_cau_hoi.php");
                            exit;
                        }
                        $loi = "Không thể thêm câu hỏi. Hãy xác nhận môn học được phân công và trạng thái tài khoản.";
                    } else {
                        $stmt = $conn->prepare(
                            "UPDATE cau_hoi AS q
                             INNER JOIN giao_vien_mon_hoc AS gm
                                 ON gm.giao_vien_id = q.giao_vien_id
                                AND gm.mon_hoc_id = :mon_hoc_kiem_tra
                             INNER JOIN nguoi_dung AS u
                                 ON u.id = q.giao_vien_id
                                AND u.vai_tro = 'giaovien'
                                AND u.trang_thai_duyet = 'da_duyet'
                             SET q.mon_hoc_id = :mon_hoc_id,
                                 q.khoi_lop = :khoi_lop_cap_nhat,
                                 q.noi_dung = :noi_dung,
                                 q.dap_an_a = :dap_an_a,
                                 q.dap_an_b = :dap_an_b,
                                 q.dap_an_c = :dap_an_c,
                                 q.dap_an_d = :dap_an_d,
                                 q.dap_an_dung = :dap_an_dung,
                                 q.muc_do = :muc_do
                             WHERE q.id = :cau_hoi_id
                               AND q.giao_vien_id = :giao_vien_id
                               AND EXISTS (
                                   SELECT 1 FROM giao_vien_mon_hoc AS gm_moi
                                   WHERE gm_moi.giao_vien_id = q.giao_vien_id
                                     AND gm_moi.mon_hoc_id = :mon_hoc_moi
                               )
                               AND EXISTS (
                                   SELECT 1
                                   FROM phan_cong_giang_day AS pc_moi
                                   INNER JOIN lop_hoc AS l_moi ON l_moi.id = pc_moi.lop_hoc_id
                                   WHERE pc_moi.giao_vien_id = :giao_vien_phan_cong_sua
                                     AND pc_moi.mon_hoc_id = :mon_hoc_phan_cong_sua
                                     AND l_moi.khoi_lop = :khoi_lop_phan_cong_sua
                               )"
                        );
                        $stmt->execute([
                            "mon_hoc_kiem_tra" => $cau_hoi_so_huu["mon_hoc_id"],
                            "mon_hoc_id" => $mon_id,
                            "khoi_lop_cap_nhat" => $khoi_lop,
                            "noi_dung" => $noi_dung,
                            "dap_an_a" => $dap_an["a"],
                            "dap_an_b" => $dap_an["b"],
                            "dap_an_c" => $dap_an["c"],
                            "dap_an_d" => $dap_an["d"],
                            "dap_an_dung" => $dap_an_dung,
                            "muc_do" => $muc_do,
                            "cau_hoi_id" => $question_id,
                            "giao_vien_id" => $id_giao_vien,
                            "mon_hoc_moi" => $mon_id,
                            "giao_vien_phan_cong_sua" => $id_giao_vien,
                            "mon_hoc_phan_cong_sua" => $mon_id,
                            "khoi_lop_phan_cong_sua" => $khoi_lop
                        ]);

                        $stmt = $conn->prepare(
                            "SELECT q.id
                             FROM cau_hoi AS q
                             WHERE q.id = :cau_hoi_id
                               AND q.giao_vien_id = :giao_vien_id
                               AND q.mon_hoc_id = :mon_hoc_id_xac_nhan
                               AND q.khoi_lop = :khoi_lop_xac_nhan
                               AND EXISTS (
                                   SELECT 1
                                   FROM phan_cong_giang_day AS pc_xac_nhan
                                   INNER JOIN lop_hoc AS l_xac_nhan
                                       ON l_xac_nhan.id = pc_xac_nhan.lop_hoc_id
                                   WHERE pc_xac_nhan.giao_vien_id = q.giao_vien_id
                                     AND pc_xac_nhan.mon_hoc_id = q.mon_hoc_id
                                     AND l_xac_nhan.khoi_lop = q.khoi_lop
                               )
                             LIMIT 1"
                        );
                        $stmt->execute([
                            "cau_hoi_id" => $question_id,
                            "giao_vien_id" => $id_giao_vien,
                            "mon_hoc_id_xac_nhan" => $mon_id,
                            "khoi_lop_xac_nhan" => $khoi_lop
                        ]);
                        if ($stmt->fetchColumn()) {
                            $_SESSION["thong_bao_cau_hoi"] = "Đã cập nhật câu hỏi.";
                            header("Location: quan_ly_cau_hoi.php");
                            exit;
                        }
                        $loi = "Không thể cập nhật câu hỏi. Hãy kiểm tra lại quyền sở hữu và môn học được phân công.";
                    }
                }
            }
        }
    } elseif ($id_sua !== null) {
        $stmt = $conn->prepare(
            "SELECT id, mon_hoc_id, khoi_lop, noi_dung, dap_an_a, dap_an_b, dap_an_c, dap_an_d, dap_an_dung, muc_do
             FROM cau_hoi
             WHERE id = :cau_hoi_id
               AND giao_vien_id = :giao_vien_id
             LIMIT 1"
        );
        $stmt->execute([
            "cau_hoi_id" => $id_sua,
            "giao_vien_id" => $id_giao_vien
        ]);
        $cau_hoi_can_sua = $stmt->fetch();

        if (
            !$cau_hoi_can_sua
            || !isset($mon_hoc_duoc_giao[(int) $cau_hoi_can_sua["mon_hoc_id"]])
        ) {
            $loi = "Không tìm thấy câu hỏi hoặc bạn không còn quyền quản lý câu hỏi này.";
            $id_sua = null;
        } else {
            $du_lieu_form = $cau_hoi_can_sua;
            $che_do_sua = true;
        }
    }

    $sql = "SELECT q.id, q.mon_hoc_id, q.khoi_lop, q.noi_dung, q.dap_an_a, q.dap_an_b,
                   q.dap_an_c, q.dap_an_d, q.dap_an_dung, q.muc_do, q.ngay_tao,
                   m.ten_mon
            FROM cau_hoi AS q
            INNER JOIN mon_hoc AS m ON m.id = q.mon_hoc_id
            WHERE q.giao_vien_id = :giao_vien_id
              AND EXISTS (
                  SELECT 1
                  FROM giao_vien_mon_hoc AS gm
                  WHERE gm.giao_vien_id = q.giao_vien_id
                    AND gm.mon_hoc_id = q.mon_hoc_id
              )";
    $tham_so = ["giao_vien_id" => $id_giao_vien];

    if ($ten_tim_kiem !== "") {
        $sql .= " AND q.noi_dung LIKE :tu_khoa";
        $tham_so["tu_khoa"] = "%" . $ten_tim_kiem . "%";
    }
    if ($mon_hoc_loc !== null && isset($mon_hoc_duoc_giao[(int) $mon_hoc_loc])) {
        $sql .= " AND q.mon_hoc_id = :mon_hoc_id";
        $tham_so["mon_hoc_id"] = $mon_hoc_loc;
    } elseif ($mon_hoc_loc !== null) {
        $mon_hoc_loc = null;
    }
    if ($khoi_lop_loc === "chua_phan_loai") {
        $sql .= " AND q.khoi_lop IS NULL";
    } elseif ($khoi_lop_loc !== null) {
        $sql .= " AND q.khoi_lop = :khoi_lop_loc";
        $tham_so["khoi_lop_loc"] = $khoi_lop_loc;
    }
    $sql .= " ORDER BY q.ngay_tao DESC, q.id DESC";
    $stmt = $conn->prepare($sql);
    $stmt->execute($tham_so);
    $danh_sach_cau_hoi = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    exit("Không thể tải ngân hàng câu hỏi lúc này.");
}

$ho_ten = (string) $giao_vien["ho_ten"];
$cac_muc_do = [
    "de" => "Dễ",
    "trung_binh" => "Trung bình",
    "kho" => "Khó"
];
$cac_dap_an = [
    "A" => "dap_an_a",
    "B" => "dap_an_b",
    "C" => "dap_an_c",
    "D" => "dap_an_d"
];
$co_bo_loc = $ten_tim_kiem !== "" || $mon_hoc_loc !== null || $khoi_lop_loc !== null;
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Quản lý ngân hàng câu hỏi trắc nghiệm của giáo viên.">
    <title>Quản lý câu hỏi | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
        .teacher-layout { min-height: 100vh; }
        .teacher-sidebar {
            position: fixed; z-index: 20; inset: 0 auto 0 0; display: flex;
            width: 264px; flex-direction: column; padding: 23px 16px 18px;
            border-right: 1px solid #e8eef7; background: #fff;
        }
        .teacher-brand {
            display: flex; min-height: 54px; align-items: center; gap: 10px;
            margin: 0 9px 32px; color: var(--navy);
        }
        .teacher-brand .brand-mark { width: 48px; height: 48px; }
        .teacher-brand .brand-copy strong { font-size: 10px; }
        .teacher-brand .brand-copy small { color: var(--muted); font-size: 8px; }
        .sidebar-caption {
            margin: 0 12px 10px; color: #91a0b8; font-size: 10px;
            font-weight: 700; letter-spacing: .8px; text-transform: uppercase;
        }
        .teacher-nav { display: grid; gap: 5px; }
        .teacher-nav-link {
            display: flex; min-height: 43px; align-items: center; gap: 12px;
            padding: 0 12px; border-radius: 9px; color: #596b87;
            font-size: 12px; font-weight: 600; transition: background .15s ease, color .15s ease;
        }
        .teacher-nav-link i { width: 18px; color: #8091aa; font-size: 16px; text-align: center; }
        .teacher-nav-link:hover, .teacher-nav-link.active { background: #edf5ff; color: #0878f9; }
        .teacher-nav-link.active i { color: #0878f9; }
        .teacher-nav-link.is-disabled { color: #9aa7b9; cursor: not-allowed; }
        .teacher-nav-link.is-disabled i { color: #aab5c5; }
        .sidebar-bottom { margin-top: auto; padding-top: 14px; border-top: 1px solid #edf1f7; }
        .teacher-nav-link.logout, .teacher-nav-link.logout i { color: #d04d58; }
        .teacher-content { min-height: 100vh; margin-left: 264px; }
        .dashboard-topbar {
            position: sticky; z-index: 10; top: 0; display: flex; min-height: 76px;
            align-items: center; justify-content: space-between; padding: 12px clamp(20px, 4vw, 54px);
            border-bottom: 1px solid #e9eef6; background: rgba(255,255,255,.96); backdrop-filter: blur(12px);
        }
        .topbar-title { margin: 0; color: var(--navy); font-size: 17px; font-weight: 700; }
        .topbar-subtitle { margin: 3px 0 0; color: var(--muted); font-size: 11px; }
        .teacher-profile { display: flex; align-items: center; gap: 10px; }
        .profile-avatar {
            display: grid; width: 39px; height: 39px; place-items: center; border-radius: 50%;
            background: #e8f2ff; color: #0878f9; font-size: 15px; font-weight: 700;
        }
        .profile-avatar-image { display: block; object-fit: cover; }
        .profile-name, .profile-role { display: block; }
        .profile-name { color: #203452; font-size: 11px; font-weight: 700; }
        .profile-role { margin-top: 2px; color: #8391a7; font-size: 10px; }
        .dashboard-main { width: min(100%, 1440px); margin: 0 auto; padding: 30px clamp(20px, 4vw, 54px) 48px; }
        .page-heading { display: flex; align-items: center; justify-content: space-between; gap: 16px; margin-bottom: 20px; }
        .page-heading h2 { margin: 0; color: var(--navy); font-size: 19px; font-weight: 700; }
        .page-heading p { margin: 5px 0 0; color: #71819a; font-size: 11px; }
        .page-heading .btn { border-radius: 8px; font-size: 11px; }
        .panel {
            margin-bottom: 18px; padding: 20px 22px; border: 1px solid #e8eef7;
            border-radius: 14px; background: #fff; box-shadow: 0 5px 18px rgba(28,59,102,.035);
        }
        .panel h3 { margin: 0 0 15px; color: #203452; font-size: 13px; font-weight: 700; }
        .question-form .form-label { color: #405572; font-size: 10px; font-weight: 600; }
        .question-form .form-control, .question-form .form-select {
            min-height: 39px; border-color: #dfe8f3; border-radius: 8px; color: #334967;
            font-family: var(--font); font-size: 11px;
        }
        .question-form textarea.form-control { min-height: 84px; resize: vertical; }
        .question-form .btn { min-height: 38px; border-radius: 8px; font-size: 11px; }
        .question-form .form-check-label { font-size: 10px; }
        .search-panel { display: flex; align-items: end; justify-content: space-between; gap: 16px; padding: 16px 20px; }
        .search-panel form { display: flex; width: min(100%, 760px); align-items: center; gap: 9px; }
        .search-panel .form-control, .search-panel .form-select {
            min-height: 38px; border-color: #e1e9f3; border-radius: 8px; font-family: var(--font); font-size: 11px;
        }
        .search-panel .form-control { flex: 1 1 260px; }
        .search-panel .form-select { flex: 0 1 200px; }
        .search-panel .btn { min-height: 38px; border-radius: 8px; font-size: 11px; white-space: nowrap; }
        .question-count { color: #8290a5; font-size: 10px; white-space: nowrap; }
        .question-list { display: grid; gap: 13px; }
        .question-card {
            padding: 18px 20px; border: 1px solid #e8eef7; border-radius: 13px;
            background: #fff; box-shadow: 0 5px 18px rgba(28,59,102,.03);
        }
        .question-card-head { display: flex; align-items: start; justify-content: space-between; gap: 16px; }
        .question-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 7px; margin-bottom: 10px; }
        .question-tag {
            display: inline-flex; align-items: center; gap: 5px; padding: 5px 8px;
            border: 1px solid #dceaff; border-radius: 16px; background: #f3f8ff;
            color: #2665ae; font-size: 9px; font-weight: 600;
        }
        .question-tag.level { border-color: #e8edf5; background: #f6f8fb; color: #687b95; }
        .question-title { margin: 0; color: #203452; font-size: 12px; font-weight: 600; line-height: 1.7; white-space: pre-line; }
        .question-actions { display: flex; flex: 0 0 auto; gap: 6px; }
        .question-actions .btn { min-width: 33px; min-height: 32px; padding: 5px 8px; border-radius: 7px; font-size: 11px; }
        .answer-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 7px 10px; margin-top: 14px; }
        .answer-item { padding: 8px 10px; border: 1px solid #edf1f7; border-radius: 8px; color: #64748b; font-size: 10px; line-height: 1.55; }
        .answer-item.correct { border-color: #bce8d5; background: #f0faf5; color: #177957; }
        .answer-key { margin-right: 5px; font-weight: 700; }
        .question-empty { padding: 46px 18px; color: #7e8da3; font-size: 11px; text-align: center; }
        .question-empty i { display: block; margin-bottom: 12px; color: #8ebcf4; font-size: 34px; }
        .sidebar-backdrop, .mobile-menu-button { display: none; }
        @media (max-width: 1000px) {
            .search-panel { align-items: stretch; flex-direction: column; }
            .question-count { white-space: normal; }
        }
        @media (max-width: 767.98px) {
            .teacher-sidebar { transform: translateX(-100%); transition: transform .2s ease; }
            .teacher-sidebar.is-open { transform: translateX(0); }
            .sidebar-backdrop.is-open {
                position: fixed; z-index: 15; inset: 0; display: block; border: 0;
                background: rgba(16,40,88,.42);
            }
            .teacher-content { margin-left: 0; }
            .dashboard-topbar { min-height: 68px; padding: 10px 18px; }
            .topbar-heading { display: flex; align-items: center; }
            .topbar-title { font-size: 14px; }
            .topbar-subtitle, .profile-copy { display: none; }
            .mobile-menu-button {
                display: inline-grid; width: 36px; height: 36px; flex: 0 0 36px;
                place-items: center; margin-right: 11px; border: 1px solid #e5edf8;
                border-radius: 9px; background: #fff; color: #31567f; font-size: 18px;
            }
            .dashboard-main { padding: 22px 16px 32px; }
            .panel { padding: 17px 15px; }
            .search-panel form { align-items: stretch; flex-wrap: wrap; }
            .search-panel .form-control, .search-panel .form-select { flex: 1 1 100%; }
            .question-card { padding: 15px; }
        }
        @media (max-width: 480px) {
            .page-heading { align-items: start; flex-direction: column; }
            .question-card-head { flex-direction: column; }
            .question-actions { align-self: end; }
            .answer-grid { grid-template-columns: 1fr; }
        }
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
                <a class="teacher-nav-link active" href="quan_ly_cau_hoi.php" aria-current="page"><i class="bi bi-patch-question" aria-hidden="true"></i><span>Quản lý câu hỏi</span></a>
                <a class="teacher-nav-link" href="quan_ly_de_thi.php"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><span>Quản lý đề thi</span></a>
                <a class="teacher-nav-link" href="quan_ly_ky_thi.php"><i class="bi bi-calendar2-event" aria-hidden="true"></i><span>Quản lý kỳ thi</span></a>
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
                    <div><h1 class="topbar-title">Quản lý câu hỏi</h1><p class="topbar-subtitle">Ngân hàng câu hỏi thuộc các môn học được phân công</p></div>
                </div>
                <div class="teacher-profile">
                    <?= hien_thi_avatar_giao_vien(
                        isset($giao_vien["anh_dai_dien"]) ? (string) $giao_vien["anh_dai_dien"] : null,
                        $ho_ten
                    ) ?>
                    <span class="profile-copy"><span class="profile-name"><?= $escape($ho_ten) ?></span><span class="profile-role">Giáo viên đã được phê duyệt</span></span>
                </div>
            </header>

            <main class="dashboard-main">
                <div class="page-heading">
                    <div><h2>Ngân hàng câu hỏi</h2><p>Tạo và quản lý câu hỏi trắc nghiệm trong phạm vi môn học được phân công.</p></div>
                    <a class="btn btn-primary" href="#formCauHoi"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Thêm câu hỏi</a>
                </div>

                <?php if ($thong_bao !== ""): ?>
                    <div class="alert alert-success small" role="status"><?= $escape($thong_bao) ?></div>
                <?php endif; ?>
                <?php if ($loi !== ""): ?>
                    <div class="alert alert-danger small" role="alert"><?= $escape($loi) ?></div>
                <?php endif; ?>
                <?php if (count($cac_mon_hoc) === 0): ?>
                    <div class="alert alert-warning small" role="status">Tài khoản của bạn chưa được phân công môn học, nên chưa thể thêm hoặc quản lý câu hỏi.</div>
                <?php endif; ?>

                <section class="panel" id="formCauHoi" aria-labelledby="formTitle">
                    <h3 id="formTitle"><?= $che_do_sua || ($loi !== "" && $du_lieu_form["id"] !== null) ? "Chỉnh sửa câu hỏi" : "Thêm câu hỏi mới" ?></h3>
                    <form class="question-form" method="post" action="quan_ly_cau_hoi.php<?= $che_do_sua ? "?sua=" . (int) $du_lieu_form["id"] : "" ?>">
                        <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION["csrf_cau_hoi"]) ?>">
                        <input type="hidden" name="hanh_dong" value="<?= $du_lieu_form["id"] !== null ? "sua" : "them" ?>">
                        <?php if ($du_lieu_form["id"] !== null): ?>
                            <input type="hidden" name="cau_hoi_id" value="<?= (int) $du_lieu_form["id"] ?>">
                        <?php endif; ?>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="monHoc">Môn học phụ trách</label>
                                <select class="form-select" id="monHoc" name="mon_hoc_id" required <?= count($cac_mon_hoc) === 0 ? "disabled" : "" ?>>
                                    <option value="">Chọn môn học</option>
                                    <?php foreach ($cac_mon_hoc as $mon_hoc): ?>
                                        <option value="<?= (int) $mon_hoc["id"] ?>" <?= (string) $du_lieu_form["mon_hoc_id"] === (string) $mon_hoc["id"] ? "selected" : "" ?>><?= $escape($mon_hoc["ten_mon"]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="khoiLop">Khối lớp</label>
                                <select class="form-select" id="khoiLop" name="khoi_lop" required disabled>
                                    <option value="">Chọn môn học trước</option>
                                </select>
                                <div class="form-text" id="khoiLopHint" aria-live="polite">Vui lòng chọn môn học trước.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="mucDo">Mức độ</label>
                                <select class="form-select" id="mucDo" name="muc_do" required>
                                    <?php foreach ($cac_muc_do as $ma_muc_do => $ten_muc_do): ?>
                                        <option value="<?= $escape($ma_muc_do) ?>" <?= $du_lieu_form["muc_do"] === $ma_muc_do ? "selected" : "" ?>><?= $escape($ten_muc_do) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="noiDung">Nội dung câu hỏi</label>
                                <textarea class="form-control" id="noiDung" name="noi_dung" maxlength="60000" required><?= $escape($du_lieu_form["noi_dung"]) ?></textarea>
                            </div>
                            <?php foreach (["a" => "A", "b" => "B", "c" => "C", "d" => "D"] as $key => $label): ?>
                                <div class="col-md-6">
                                    <label class="form-label" for="dapAn<?= $label ?>">Lựa chọn <?= $label ?></label>
                                    <input class="form-control" id="dapAn<?= $label ?>" name="dap_an_<?= $key ?>" type="text" maxlength="60000" value="<?= $escape($du_lieu_form["dap_an_" . $key]) ?>" required>
                                </div>
                            <?php endforeach; ?>
                            <div class="col-md-6">
                                <label class="form-label" for="dapAnDung">Đáp án đúng</label>
                                <select class="form-select" id="dapAnDung" name="dap_an_dung" required>
                                    <option value="">Chọn đáp án đúng</option>
                                    <?php foreach (["A", "B", "C", "D"] as $dap_an): ?>
                                        <option value="<?= $dap_an ?>" <?= $du_lieu_form["dap_an_dung"] === $dap_an ? "selected" : "" ?>>Đáp án <?= $dap_an ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 d-flex flex-wrap gap-2">
                                <button class="btn btn-primary" type="submit" <?= count($cac_mon_hoc) === 0 ? "disabled" : "" ?>>
                                    <i class="bi bi-check2 me-1" aria-hidden="true"></i><?= $du_lieu_form["id"] !== null ? "Lưu thay đổi" : "Thêm vào ngân hàng" ?>
                                </button>
                                <?php if ($du_lieu_form["id"] !== null): ?>
                                    <a class="btn btn-outline-secondary" href="quan_ly_cau_hoi.php">Hủy chỉnh sửa</a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                </section>

                <section class="panel search-panel" aria-label="Tìm kiếm và lọc câu hỏi">
                    <form method="get" action="quan_ly_cau_hoi.php" role="search">
                        <label class="visually-hidden" for="questionSearch">Tìm nội dung câu hỏi</label>
                        <input class="form-control" id="questionSearch" name="tu_khoa" type="search" maxlength="255" value="<?= $escape($ten_tim_kiem) ?>" placeholder="Tìm theo nội dung câu hỏi...">
                        <label class="visually-hidden" for="questionSubject">Lọc theo môn học</label>
                        <select class="form-select" id="questionSubject" name="mon_hoc_id">
                            <option value="">Tất cả môn được phân công</option>
                            <?php foreach ($cac_mon_hoc as $mon_hoc): ?>
                                <option value="<?= (int) $mon_hoc["id"] ?>" <?= $mon_hoc_loc === (int) $mon_hoc["id"] ? "selected" : "" ?>><?= $escape($mon_hoc["ten_mon"]) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <label class="visually-hidden" for="questionGrade">Lọc theo khối lớp</label>
                        <select class="form-select" id="questionGrade" name="khoi_lop">
                            <option value="">Tất cả khối</option>
                            <option value="10" <?= $khoi_lop_loc === "10" ? "selected" : "" ?>>Khối 10</option>
                            <option value="11" <?= $khoi_lop_loc === "11" ? "selected" : "" ?>>Khối 11</option>
                            <option value="12" <?= $khoi_lop_loc === "12" ? "selected" : "" ?>>Khối 12</option>
                            <option value="chua_phan_loai" <?= $khoi_lop_loc === "chua_phan_loai" ? "selected" : "" ?>>Chưa phân loại</option>
                        </select>
                        <button class="btn btn-primary" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Tìm kiếm</button>
                        <?php if ($co_bo_loc): ?><a class="btn btn-outline-secondary" href="quan_ly_cau_hoi.php">Xóa lọc</a><?php endif; ?>
                    </form>
                    <span class="question-count"><?= number_format(count($danh_sach_cau_hoi), 0, ",", ".") ?> câu hỏi</span>
                </section>

                <?php if (count($danh_sach_cau_hoi) > 0): ?>
                    <section class="question-list" aria-label="Danh sách câu hỏi">
                        <?php foreach ($danh_sach_cau_hoi as $cau_hoi): ?>
                            <article class="question-card">
                                <div class="question-card-head">
                                    <div class="flex-grow-1">
                                        <div class="question-meta">
                                            <span class="question-tag"><i class="bi bi-book" aria-hidden="true"></i><?= $escape($cau_hoi["ten_mon"]) ?></span>
                                            <span class="question-tag"><?= $cau_hoi["khoi_lop"] === null ? "Chưa phân loại" : "Khối " . $escape($cau_hoi["khoi_lop"]) ?></span>
                                            <span class="question-tag level"><?= $escape($cac_muc_do[$cau_hoi["muc_do"]] ?? $cau_hoi["muc_do"]) ?></span>
                                        </div>
                                        <h3 class="question-title"><?= $escape($cau_hoi["noi_dung"]) ?></h3>
                                    </div>
                                    <div class="question-actions">
                                        <a class="btn btn-outline-primary" href="quan_ly_cau_hoi.php?sua=<?= (int) $cau_hoi["id"] ?>#formCauHoi" aria-label="Sửa câu hỏi" title="Sửa"><i class="bi bi-pencil-square" aria-hidden="true"></i></a>
                                        <form method="post" action="quan_ly_cau_hoi.php" onsubmit="return confirm('Bạn có chắc muốn xóa câu hỏi này?');">
                                            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION["csrf_cau_hoi"]) ?>">
                                            <input type="hidden" name="hanh_dong" value="xoa">
                                            <input type="hidden" name="cau_hoi_id" value="<?= (int) $cau_hoi["id"] ?>">
                                            <button class="btn btn-outline-danger" type="submit" aria-label="Xóa câu hỏi" title="Xóa"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                        </form>
                                    </div>
                                </div>
                                <div class="answer-grid">
                                    <?php foreach ($cac_dap_an as $chu_cai => $cot_dap_an): ?>
                                        <div class="answer-item <?= $cau_hoi["dap_an_dung"] === $chu_cai ? "correct" : "" ?>">
                                            <span class="answer-key"><?= $chu_cai ?>.</span><?= $escape($cau_hoi[$cot_dap_an]) ?>
                                            <?php if ($cau_hoi["dap_an_dung"] === $chu_cai): ?><span class="ms-1"><i class="bi bi-check-circle-fill" aria-label="Đáp án đúng"></i></span><?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </section>
                <?php else: ?>
                    <div class="question-empty" role="status">
                        <i class="bi bi-patch-question" aria-hidden="true"></i>
                        <?php if ($co_bo_loc): ?>
                            Không tìm thấy câu hỏi phù hợp với điều kiện tìm kiếm.
                        <?php else: ?>
                            Bạn chưa có câu hỏi nào trong các môn học được phân công. Hãy dùng biểu mẫu phía trên để thêm câu hỏi đầu tiên.
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>
    <script>
        (() => {
            const khoiLopTheoMon = <?= json_encode(
                $khoi_lop_theo_mon,
                JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            ) ?>;
            const monHocSelect = document.getElementById("monHoc");
            const khoiLopSelect = document.getElementById("khoiLop");
            const khoiLopHint = document.getElementById("khoiLopHint");
            const khoiLopDaChon = <?= json_encode(
                (string) ($du_lieu_form["khoi_lop"] ?? ""),
                JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
            ) ?>;
            const tenKhoi = { "10": "Khối 10", "11": "Khối 11", "12": "Khối 12" };
            const capNhatKhoiLop = (khoiLopCanChon = "") => {
                const monHocId = monHocSelect.value;
                const duLieuMon = khoiLopTheoMon[monHocId];
                const cacKhoi = duLieuMon && Array.isArray(duLieuMon.khoi_lop)
                    ? duLieuMon.khoi_lop
                    : [];

                khoiLopSelect.replaceChildren();
                const luaChonMacDinh = document.createElement("option");
                luaChonMacDinh.value = "";

                if (!monHocId) {
                    luaChonMacDinh.textContent = "Chọn môn học trước";
                    khoiLopSelect.append(luaChonMacDinh);
                    khoiLopSelect.disabled = true;
                    khoiLopHint.textContent = "Vui lòng chọn môn học trước.";
                    return;
                }

                if (cacKhoi.length === 0) {
                    luaChonMacDinh.textContent = "Không có khối được phân công";
                    khoiLopSelect.append(luaChonMacDinh);
                    khoiLopSelect.disabled = true;
                    khoiLopHint.textContent = "Không có lớp/khối nào được phân công cho môn học này.";
                    return;
                }

                luaChonMacDinh.textContent = "Chọn khối lớp";
                khoiLopSelect.append(luaChonMacDinh);
                cacKhoi.forEach((khoiLop) => {
                    const option = document.createElement("option");
                    option.value = khoiLop;
                    option.textContent = tenKhoi[khoiLop] || `Khối ${khoiLop}`;
                    option.selected = String(khoiLop) === String(khoiLopCanChon);
                    khoiLopSelect.append(option);
                });
                khoiLopSelect.disabled = false;
                khoiLopHint.textContent = khoiLopCanChon && !cacKhoi.includes(khoiLopCanChon)
                    ? "Khối đã lưu không còn được phân công cho môn này. Vui lòng chọn lại."
                    : "";
            };

            monHocSelect.addEventListener("change", () => capNhatKhoiLop());
            capNhatKhoiLop(khoiLopDaChon);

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
            sidebar.querySelectorAll("a[aria-disabled='true']").forEach((link) => {
                link.addEventListener("click", (event) => event.preventDefault());
            });
            sidebar.querySelectorAll("a:not([aria-disabled='true'])").forEach((link) => {
                link.addEventListener("click", () => setMenuOpen(false));
            });
        })();
    </script>
</body>
</html>
