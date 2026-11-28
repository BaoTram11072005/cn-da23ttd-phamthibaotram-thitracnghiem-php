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
    !isset($_SESSION["csrf_de_thi"])
    || !is_string($_SESSION["csrf_de_thi"])
    || preg_match("/\A[a-f0-9]{64}\z/", $_SESSION["csrf_de_thi"]) !== 1
) {
    $_SESSION["csrf_de_thi"] = bin2hex(random_bytes(32));
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$thong_bao = $_SESSION["thong_bao_de_thi"] ?? "";
unset($_SESSION["thong_bao_de_thi"]);
$loi = "";
$id_giao_vien = (int) $_SESSION["user_id"];
$id_sua = isset($_GET["sua"]) && is_string($_GET["sua"])
    ? filter_var($_GET["sua"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$id_xem = isset($_GET["xem"]) && is_string($_GET["xem"])
    ? filter_var($_GET["xem"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$id_sua = $id_sua === false ? null : $id_sua;
$id_xem = $id_xem === false ? null : $id_xem;
$id_de_thi_hien_tai = $id_sua ?? $id_xem;
$la_xem_truoc = $id_xem !== null;
$de_thi_hien_tai = null;
$de_thi_da_su_dung = false;
$khoi_lop_theo_mon = [];
$mon_hoc_duoc_giao = [];
$cac_mon_hoc = [];
$cac_cau_hoi = [];
$cac_cau_hoi_duoc_chon = [];
$danh_sach_de_thi = [];
$cac_muc_do = [
    "de" => "Dễ",
    "trung_binh" => "Trung bình",
    "kho" => "Khó"
];
$cac_ma_muc_do = array_keys($cac_muc_do);
$so_cau_hoi_toi_da = 200;
$du_lieu_form = [
    "ten_de" => "",
    "mo_ta" => "",
    "mon_hoc_id" => "",
    "khoi_lop" => "",
    "thoi_gian" => "",
    "cau_hoi_ids" => [],
    "phuong_thuc" => "tho_cong",
    "so_cau" => "",
    "muc_do" => $cac_ma_muc_do
];
$che_do_sua = false;
$id_mon_hoc_hien_tai = isset($_GET["mon_hoc_id"]) && is_string($_GET["mon_hoc_id"])
    ? filter_var($_GET["mon_hoc_id"], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
    : null;
$id_mon_hoc_hien_tai = $id_mon_hoc_hien_tai === false ? null : $id_mon_hoc_hien_tai;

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
         WHERE pc.giao_vien_id = :giao_vien_id_phan_cong
           AND l.khoi_lop IS NOT NULL
         ORDER BY CAST(l.khoi_lop AS UNSIGNED), m.ten_mon"
    );
    $stmt->execute(["giao_vien_id_phan_cong" => $id_giao_vien]);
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
    $ten_mon_theo_id = [];
    foreach ($cac_mon_hoc as $mon_hoc) {
        $mon_hoc_duoc_giao[(int) $mon_hoc["id"]] = true;
        $ten_mon_theo_id[(int) $mon_hoc["id"]] = (string) $mon_hoc["ten_mon"];
    }

    if (isset($_GET["ajax"]) && $_GET["ajax"] === "cau_hoi") {
        $subject_id_raw = $_GET["mon_hoc_id"] ?? "";
        $subject_id = is_string($subject_id_raw)
            ? filter_var($subject_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
            : false;
        $khoi_lop_raw = $_GET["khoi_lop"] ?? null;
        $khoi_lop = is_string($khoi_lop_raw) && in_array($khoi_lop_raw, ["10", "11", "12"], true)
            ? $khoi_lop_raw
            : false;
        if (
            $subject_id === false
            || !isset($mon_hoc_duoc_giao[(int) $subject_id])
            || $khoi_lop === false
        ) {
            http_response_code(403);
            header("Content-Type: application/json; charset=utf-8");
            echo json_encode(["error" => "Môn học hoặc khối lớp không hợp lệ."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $conn->prepare(
            "SELECT 1
             FROM phan_cong_giang_day AS pc
             INNER JOIN lop_hoc AS l ON l.id = pc.lop_hoc_id
             WHERE pc.giao_vien_id = :giao_vien_id_phan_cong
               AND pc.mon_hoc_id = :mon_hoc_id_phan_cong
               AND l.khoi_lop = :khoi_lop_phan_cong
             LIMIT 1"
        );
        $stmt->execute([
            "giao_vien_id_phan_cong" => $id_giao_vien,
            "mon_hoc_id_phan_cong" => (int) $subject_id,
            "khoi_lop_phan_cong" => $khoi_lop
        ]);
        if (!$stmt->fetchColumn()) {
            http_response_code(403);
            header("Content-Type: application/json; charset=utf-8");
            echo json_encode(["error" => "Môn học và khối lớp không được phân công."], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $stmt = $conn->prepare(
            "SELECT q.id, q.noi_dung, q.muc_do
             FROM cau_hoi AS q
             INNER JOIN giao_vien_mon_hoc AS gm
                 ON gm.giao_vien_id = q.giao_vien_id
                AND gm.mon_hoc_id = q.mon_hoc_id
             WHERE q.giao_vien_id = :giao_vien_id
               AND q.mon_hoc_id = :mon_hoc_id
               AND q.khoi_lop = :khoi_lop
             ORDER BY q.ngay_tao DESC, q.id DESC"
        );
        $stmt->execute([
            "giao_vien_id" => $id_giao_vien,
            "mon_hoc_id" => $subject_id,
            "khoi_lop" => $khoi_lop
        ]);
        header("Content-Type: application/json; charset=utf-8");
        echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if ($id_de_thi_hien_tai !== null) {
        $stmt = $conn->prepare(
            "SELECT d.id, d.ten_de, d.mo_ta, d.mon_hoc_id, d.khoi_lop, d.thoi_gian, m.ten_mon,
                    EXISTS(SELECT 1 FROM ky_thi AS k WHERE k.de_thi_id = d.id) AS da_su_dung
             FROM de_thi AS d
             INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
             WHERE d.id = :id AND d.giao_vien_id = :giao_vien_id
             LIMIT 1"
        );
        $stmt->execute([
            "id" => $id_de_thi_hien_tai,
            "giao_vien_id" => $id_giao_vien
        ]);
        $de_thi_hien_tai = $stmt->fetch();

        if (
            !$de_thi_hien_tai
            || !isset($mon_hoc_duoc_giao[(int) $de_thi_hien_tai["mon_hoc_id"]])
        ) {
            http_response_code(404);
            exit("Không tìm thấy đề thi hoặc bạn không còn quyền quản lý đề thi này.");
        }

        $de_thi_da_su_dung = (bool) $de_thi_hien_tai["da_su_dung"];
        $stmt = $conn->prepare(
            "SELECT q.id, q.noi_dung, q.dap_an_a, q.dap_an_b, q.dap_an_c, q.dap_an_d, ctd.thu_tu
             FROM chi_tiet_de_thi AS ctd
             INNER JOIN cau_hoi AS q ON q.id = ctd.cau_hoi_id
             WHERE ctd.de_thi_id = :de_thi_id
               AND q.giao_vien_id = :giao_vien_id
               AND q.mon_hoc_id = :mon_hoc_id
             ORDER BY ctd.thu_tu, ctd.id"
        );
        $stmt->execute([
            "de_thi_id" => $id_de_thi_hien_tai,
            "giao_vien_id" => $id_giao_vien,
            "mon_hoc_id" => $de_thi_hien_tai["mon_hoc_id"]
        ]);
        $cac_cau_hoi_duoc_chon = $stmt->fetchAll();

        if ($id_sua !== null) {
            if ($de_thi_da_su_dung) {
                header("Location: quan_ly_de_thi.php?xem=" . (int) $id_sua);
                exit;
            } else {
                $che_do_sua = true;
                $du_lieu_form = [
                    "ten_de" => $de_thi_hien_tai["ten_de"],
                    "mo_ta" => $de_thi_hien_tai["mo_ta"] ?? "",
                    "mon_hoc_id" => (string) $de_thi_hien_tai["mon_hoc_id"],
                    "khoi_lop" => (string) ($de_thi_hien_tai["khoi_lop"] ?? ""),
                    "thoi_gian" => (string) $de_thi_hien_tai["thoi_gian"],
                    "cau_hoi_ids" => array_map(
                        static function (array $question): string {
                            return (string) $question["id"];
                        },
                        $cac_cau_hoi_duoc_chon
                    ),
                    "phuong_thuc" => "tho_cong",
                    "so_cau" => "",
                    "muc_do" => $cac_ma_muc_do
                ];
                $id_mon_hoc_hien_tai = (int) $de_thi_hien_tai["mon_hoc_id"];
            }
        }
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $token_gui_len = $_POST["csrf_token"] ?? "";
        $hanh_dong = $_POST["hanh_dong"] ?? "";
        if (
            !is_string($token_gui_len)
            || !hash_equals($_SESSION["csrf_de_thi"], $token_gui_len)
        ) {
            $loi = "Phiên làm việc không hợp lệ hoặc đã hết hạn. Vui lòng tải lại trang và thử lại.";
        } elseif (!is_string($hanh_dong) || !in_array($hanh_dong, ["tao", "cap_nhat"], true)) {
            $loi = "Thao tác không hợp lệ.";
        } else {
            $phuong_thuc_raw = $_POST["phuong_thuc"] ?? "tho_cong";
            $phuong_thuc = is_string($phuong_thuc_raw) && in_array($phuong_thuc_raw, ["tho_cong", "ngau_nhien"], true)
                ? $phuong_thuc_raw
                : "tho_cong";
            if ($hanh_dong === "cap_nhat") {
                $phuong_thuc = "tho_cong";
            }
            $post_exam_id = null;
            if ($hanh_dong === "cap_nhat") {
                $post_id_raw = $_POST["de_thi_id"] ?? "";
                $post_exam_id = is_string($post_id_raw)
                    ? filter_var($post_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
                    : false;
                if ($post_exam_id === false) {
                    $loi = "Đề thi cần chỉnh sửa không hợp lệ.";
                } else {
                    $conn->beginTransaction();
                    $stmt = $conn->prepare(
                        "SELECT d.id, d.mon_hoc_id,
                                EXISTS(SELECT 1 FROM ky_thi AS k WHERE k.de_thi_id = d.id) AS da_su_dung
                         FROM de_thi AS d
                         INNER JOIN nguoi_dung AS u
                             ON u.id = d.giao_vien_id
                            AND u.vai_tro = 'giaovien'
                            AND u.trang_thai_duyet = 'da_duyet'
                         WHERE d.id = :id
                           AND d.giao_vien_id = :giao_vien_id
                         FOR UPDATE"
                    );
                    $stmt->execute([
                        "id" => $post_exam_id,
                        "giao_vien_id" => $id_giao_vien
                    ]);
                    $de_thi_duoc_khoa = $stmt->fetch();
                    if (
                        !$de_thi_duoc_khoa
                        || !isset($mon_hoc_duoc_giao[(int) $de_thi_duoc_khoa["mon_hoc_id"]])
                    ) {
                        $loi = "Bạn không có quyền chỉnh sửa đề thi này hoặc môn học không còn được phân công.";
                    } elseif ((bool) $de_thi_duoc_khoa["da_su_dung"]) {
                        $loi = "Đề thi đã được gắn với kỳ thi nên không thể chỉnh sửa.";
                    }
                }
            }

            if ($loi === "") {
                $ten_de = isset($_POST["ten_de"]) && is_string($_POST["ten_de"])
                    ? trim($_POST["ten_de"])
                    : "";
                $mo_ta = isset($_POST["mo_ta"]) && is_string($_POST["mo_ta"])
                    ? trim($_POST["mo_ta"])
                    : "";
                $mon_id_raw = $_POST["mon_hoc_id"] ?? "";
                $mon_id = is_string($mon_id_raw)
                    ? filter_var($mon_id_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
                    : false;
                $khoi_lop_raw = $_POST["khoi_lop"] ?? null;
                $khoi_lop = is_string($khoi_lop_raw)
                    && in_array($khoi_lop_raw, ["10", "11", "12"], true)
                    ? $khoi_lop_raw
                    : false;
                $thoi_gian_raw = $_POST["thoi_gian"] ?? "";
                $thoi_gian = is_string($thoi_gian_raw)
                    ? filter_var($thoi_gian_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1, "max_range" => 600]])
                    : false;
                $question_ids_raw = $_POST["cau_hoi_ids"] ?? [];
                $question_ids = [];
                if (is_array($question_ids_raw)) {
                    foreach ($question_ids_raw as $question_id_raw) {
                        if (!is_string($question_id_raw)) {
                            $question_ids = false;
                            break;
                        }
                        $parsed_id = filter_var(
                            $question_id_raw,
                            FILTER_VALIDATE_INT,
                            ["options" => ["min_range" => 1]]
                        );
                        if ($parsed_id === false) {
                            $question_ids = false;
                            break;
                        }
                        $question_ids[] = (int) $parsed_id;
                    }
                } else {
                    $question_ids = false;
                }

                $so_cau_raw = $_POST["so_cau"] ?? "";
                $so_cau = is_string($so_cau_raw)
                    ? filter_var(
                        $so_cau_raw,
                        FILTER_VALIDATE_INT,
                        ["options" => ["min_range" => 1, "max_range" => $so_cau_hoi_toi_da]]
                    )
                    : false;

                $muc_do_raw = $_POST["muc_do"] ?? [];
                $muc_do_duoc_chon = [];
                if (is_array($muc_do_raw)) {
                    foreach ($muc_do_raw as $ma_muc_do) {
                        if (!is_string($ma_muc_do) || !in_array($ma_muc_do, $cac_ma_muc_do, true)) {
                            $muc_do_duoc_chon = false;
                            break;
                        }
                        $muc_do_duoc_chon[$ma_muc_do] = true;
                    }
                    $muc_do_duoc_chon = is_array($muc_do_duoc_chon)
                        ? array_keys($muc_do_duoc_chon)
                        : false;
                } else {
                    $muc_do_duoc_chon = false;
                }

                $du_lieu_form = [
                    "ten_de" => $ten_de,
                    "mo_ta" => $mo_ta,
                    "mon_hoc_id" => $mon_id === false ? "" : (string) $mon_id,
                    "khoi_lop" => isset($_POST["khoi_lop"]) && is_string($_POST["khoi_lop"])
                        ? $_POST["khoi_lop"]
                        : "",
                    "thoi_gian" => $thoi_gian === false ? "" : (string) $thoi_gian,
                    "cau_hoi_ids" => is_array($question_ids)
                        ? array_map("strval", $question_ids)
                        : [],
                    "phuong_thuc" => $phuong_thuc,
                    "so_cau" => $so_cau === false ? "" : (string) $so_cau,
                    "muc_do" => is_array($muc_do_duoc_chon) ? $muc_do_duoc_chon : $cac_ma_muc_do
                ];
                $id_mon_hoc_hien_tai = $mon_id === false ? null : $mon_id;
                $phan_cong_mon_khoi_hop_le = false;
                if (
                    $mon_id !== false
                    && isset($mon_hoc_duoc_giao[(int) $mon_id])
                    && $khoi_lop !== false
                ) {
                    $stmt = $conn->prepare(
                        "SELECT 1
                         FROM phan_cong_giang_day AS pc
                         INNER JOIN lop_hoc AS l ON l.id = pc.lop_hoc_id
                         WHERE pc.giao_vien_id = :giao_vien_id_xac_minh
                           AND pc.mon_hoc_id = :mon_hoc_id_xac_minh
                           AND l.khoi_lop = :khoi_lop_xac_minh
                         LIMIT 1"
                    );
                    $stmt->execute([
                        "giao_vien_id_xac_minh" => $id_giao_vien,
                        "mon_hoc_id_xac_minh" => (int) $mon_id,
                        "khoi_lop_xac_minh" => $khoi_lop
                    ]);
                    $phan_cong_mon_khoi_hop_le = (bool) $stmt->fetchColumn();
                }

                if ($ten_de === "") {
                    $loi = "Vui lòng nhập tên đề thi.";
                } elseif (strlen($ten_de) > 200) {
                    $loi = "Tên đề thi không được vượt quá 200 byte.";
                } elseif (strlen($mo_ta) > 60000) {
                    $loi = "Mô tả đề thi không được vượt quá 60.000 byte.";
                } elseif ($mon_id === false || !isset($mon_hoc_duoc_giao[(int) $mon_id])) {
                    $loi = "Vui lòng chọn môn học đang được phân công cho bạn.";
                } elseif ($khoi_lop === false) {
                    $loi = "Vui lòng chọn khối lớp hợp lệ (10, 11 hoặc 12).";
                } elseif (!$phan_cong_mon_khoi_hop_le) {
                    $loi = "Bạn chưa được phân công dạy môn học ở khối lớp đã chọn.";
                } elseif ($thoi_gian === false) {
                    $loi = "Thời gian làm bài phải từ 1 đến 600 phút.";
                } elseif ($phuong_thuc === "ngau_nhien") {
                    if ($so_cau === false) {
                        $loi = "Vui lòng nhập số câu hỏi là số nguyên từ 1 đến {$so_cau_hoi_toi_da}.";
                    } elseif (!is_array($muc_do_duoc_chon) || count($muc_do_duoc_chon) === 0) {
                        $loi = "Vui lòng chọn ít nhất một mức độ câu hỏi.";
                    } else {
                        $ngan_hang = [];
                        $noi_dung_loc = [];
                        foreach ($muc_do_duoc_chon as $index => $ma_muc_do) {
                            $ten_loc = "muc_do_" . $index;
                            $noi_dung_loc[] = ":" . $ten_loc;
                            $ngan_hang["muc_do_" . $index] = $ma_muc_do;
                        }
                        $ngan_hang["giao_vien_id"] = $id_giao_vien;
                        $ngan_hang["mon_hoc_id"] = (int) $mon_id;
                        $ngan_hang["khoi_lop"] = $khoi_lop;
                        $stmt = $conn->prepare(
                            "SELECT q.id, q.muc_do
                             FROM cau_hoi AS q
                             INNER JOIN giao_vien_mon_hoc AS gm
                                 ON gm.giao_vien_id = q.giao_vien_id
                                AND gm.mon_hoc_id = q.mon_hoc_id
                             WHERE q.giao_vien_id = :giao_vien_id
                               AND q.mon_hoc_id = :mon_hoc_id
                               AND q.khoi_lop = :khoi_lop
                               AND q.muc_do IN (" . implode(", ", $noi_dung_loc) . ")
                             ORDER BY q.id"
                        );
                        $stmt->execute($ngan_hang);
                        $cau_hoi_ngan_hang = $stmt->fetchAll();

                        $so_du_the_chon = count($cau_hoi_ngan_hang);
                        if ($so_du_the_chon < $so_cau) {
                            $thong_ke_muc_do = [];
                            foreach ($cac_ma_muc_do as $ma_muc_do) {
                                if (!in_array($ma_muc_do, $muc_do_duoc_chon, true)) {
                                    continue;
                                }
                                $dem = 0;
                                foreach ($cau_hoi_ngan_hang as $cau_hoi_ngan_hang_item) {
                                    if ((string) $cau_hoi_ngan_hang_item["muc_do"] === $ma_muc_do) {
                                        $dem++;
                                    }
                                }
                                $thong_ke_muc_do[] = $cac_muc_do[$ma_muc_do] . " " . $dem;
                            }
                            $ten_mon = $ten_mon_theo_id[(int) $mon_id] ?? "";
                            $loi = $so_du_the_chon === 0
                                ? 'Môn "' . $ten_mon . '", khối ' . $khoi_lop . ', chưa có câu hỏi do bạn tạo'
                                    . (count($muc_do_duoc_chon) < count($cac_ma_muc_do) ? " ở mức độ đã chọn" : "")
                                    . " nên không thể tạo đề thi ngẫu nhiên. Đề thi chưa được tạo."
                                : 'Ngân hàng câu hỏi môn "' . $ten_mon . '", khối ' . $khoi_lop . ', chỉ có ' . $so_du_the_chon
                                    . " câu hợp lệ (" . implode(" · ", $thong_ke_muc_do) . "), không đủ "
                                    . $so_cau . " câu theo yêu cầu. Hệ thống không tạo đề thi thiếu câu. "
                                    . "Vui lòng giảm số câu hỏi hoặc chọn thêm mức độ.";
                        } else {
                            $cac_id = [];
                            foreach ($cau_hoi_ngan_hang as $cau_hoi_ngan_hang_item) {
                                $cac_id[] = (int) $cau_hoi_ngan_hang_item["id"];
                            }
                            for ($i = 0; $i < $so_cau; $i++) {
                                $j = random_int($i, count($cac_id) - 1);
                                $tam = $cac_id[$i];
                                $cac_id[$i] = $cac_id[$j];
                                $cac_id[$j] = $tam;
                            }
                            $question_ids = array_slice($cac_id, 0, $so_cau);
                        }
                    }
                } elseif (!is_array($question_ids) || count($question_ids) === 0) {
                    $loi = "Vui lòng chọn ít nhất một câu hỏi cho đề thi.";
                } elseif (count(array_unique($question_ids)) !== count($question_ids)) {
                    $loi = "Danh sách có câu hỏi bị chọn trùng. Vui lòng kiểm tra lại.";
                }

                if ($loi === "" && count($question_ids) > 0) {
                    $placeholders = [];
                    $params = [
                        "giao_vien_id" => $id_giao_vien,
                        "mon_hoc_id" => (int) $mon_id,
                        "khoi_lop" => $khoi_lop
                    ];
                    foreach ($question_ids as $index => $question_id) {
                        $placeholder = "cau_hoi_" . $index;
                        $placeholders[] = ":" . $placeholder;
                        $params[$placeholder] = $question_id;
                    }
                    $sql = "SELECT q.id
                            FROM cau_hoi AS q
                            INNER JOIN giao_vien_mon_hoc AS gm
                                ON gm.giao_vien_id = q.giao_vien_id
                               AND gm.mon_hoc_id = q.mon_hoc_id
                            WHERE q.giao_vien_id = :giao_vien_id
                              AND q.mon_hoc_id = :mon_hoc_id
                              AND q.khoi_lop = :khoi_lop
                              AND q.id IN (" . implode(", ", $placeholders) . ")
                            GROUP BY q.id";
                    $stmt = $conn->prepare($sql);
                    $stmt->execute($params);
                    $question_ids_hop_le = array_map("intval", $stmt->fetchAll(PDO::FETCH_COLUMN));
                    if (count($question_ids_hop_le) !== count($question_ids)) {
                        $loi = "Một hoặc nhiều câu hỏi không tồn tại, không thuộc môn học hoặc không do bạn tạo.";
                    }
                }

                if ($loi === "") {
                    if ($hanh_dong === "tao") {
                        $conn->beginTransaction();
                        $stmt = $conn->prepare(
                            "INSERT INTO de_thi (ten_de, mo_ta, mon_hoc_id, giao_vien_id, thoi_gian, khoi_lop)
                             SELECT :ten_de, :mo_ta, m.id, u.id, :thoi_gian, :khoi_lop
                             FROM mon_hoc AS m
                             INNER JOIN giao_vien_mon_hoc AS gm
                                 ON gm.mon_hoc_id = m.id
                                AND gm.giao_vien_id = :giao_vien_id_gan
                             INNER JOIN nguoi_dung AS u
                                 ON u.id = gm.giao_vien_id
                                AND u.vai_tro = 'giaovien'
                                AND u.trang_thai_duyet = 'da_duyet'
                             WHERE m.id = :mon_hoc_id
                               AND EXISTS (
                                   SELECT 1
                                   FROM phan_cong_giang_day AS pc
                                   INNER JOIN lop_hoc AS l ON l.id = pc.lop_hoc_id
                                   WHERE pc.giao_vien_id = :giao_vien_id_phan_cong
                                     AND pc.mon_hoc_id = m.id
                                     AND l.khoi_lop = :khoi_lop_phan_cong
                               )"
                        );
                        $stmt->execute([
                            "ten_de" => $ten_de,
                            "mo_ta" => $mo_ta === "" ? null : $mo_ta,
                            "thoi_gian" => $thoi_gian,
                            "khoi_lop" => $khoi_lop,
                            "giao_vien_id_gan" => $id_giao_vien,
                            "mon_hoc_id" => $mon_id,
                            "giao_vien_id_phan_cong" => $id_giao_vien,
                            "khoi_lop_phan_cong" => $khoi_lop
                        ]);
                        if ($stmt->rowCount() !== 1) {
                            throw new RuntimeException("Không thể tạo đề thi do quyền môn học hoặc tài khoản thay đổi.");
                        }
                        $exam_id = (int) $conn->lastInsertId();
                    } else {
                        $stmt = $conn->prepare(
                            "UPDATE de_thi AS d
                             INNER JOIN giao_vien_mon_hoc AS gm
                                 ON gm.giao_vien_id = d.giao_vien_id
                                AND gm.mon_hoc_id = :mon_hoc_goc
                             INNER JOIN nguoi_dung AS u
                                 ON u.id = d.giao_vien_id
                                AND u.vai_tro = 'giaovien'
                                AND u.trang_thai_duyet = 'da_duyet'
                             SET d.ten_de = :ten_de,
                                 d.mo_ta = :mo_ta,
                                 d.mon_hoc_id = :mon_hoc_id,
                                 d.khoi_lop = :khoi_lop_set,
                                 d.thoi_gian = :thoi_gian
                             WHERE d.id = :de_thi_id
                               AND d.giao_vien_id = :giao_vien_id
                               AND NOT EXISTS (
                                   SELECT 1 FROM ky_thi AS k WHERE k.de_thi_id = d.id
                               )
                               AND EXISTS (
                                   SELECT 1
                                   FROM phan_cong_giang_day AS pc_moi
                                   INNER JOIN lop_hoc AS l_moi ON l_moi.id = pc_moi.lop_hoc_id
                                   WHERE pc_moi.giao_vien_id = d.giao_vien_id
                                     AND pc_moi.mon_hoc_id = :mon_hoc_phan_cong
                                     AND l_moi.khoi_lop = :khoi_lop_phan_cong
                               )"
                        );
                        $stmt->execute([
                            "mon_hoc_goc" => $de_thi_duoc_khoa["mon_hoc_id"],
                            "ten_de" => $ten_de,
                            "mo_ta" => $mo_ta === "" ? null : $mo_ta,
                            "mon_hoc_id" => $mon_id,
                            "khoi_lop_set" => $khoi_lop,
                            "thoi_gian" => $thoi_gian,
                            "de_thi_id" => $post_exam_id,
                            "giao_vien_id" => $id_giao_vien,
                            "mon_hoc_phan_cong" => $mon_id,
                            "khoi_lop_phan_cong" => $khoi_lop
                        ]);
                        $stmt = $conn->prepare(
                            "SELECT 1
                             FROM de_thi AS d
                             WHERE d.id = :de_thi_id_kiem_tra
                               AND d.giao_vien_id = :giao_vien_id_kiem_tra
                               AND d.mon_hoc_id = :mon_hoc_id_kiem_tra
                               AND d.khoi_lop = :khoi_lop_kiem_tra
                               AND NOT EXISTS (
                                   SELECT 1 FROM ky_thi AS k WHERE k.de_thi_id = d.id
                               )
                               AND EXISTS (
                                   SELECT 1
                                   FROM phan_cong_giang_day AS pc_kiem_tra
                                   INNER JOIN lop_hoc AS l_kiem_tra
                                       ON l_kiem_tra.id = pc_kiem_tra.lop_hoc_id
                                   WHERE pc_kiem_tra.giao_vien_id = d.giao_vien_id
                                     AND pc_kiem_tra.mon_hoc_id = d.mon_hoc_id
                                     AND l_kiem_tra.khoi_lop = d.khoi_lop
                               )
                             LIMIT 1
                             FOR UPDATE"
                        );
                        $stmt->execute([
                            "de_thi_id_kiem_tra" => $post_exam_id,
                            "giao_vien_id_kiem_tra" => $id_giao_vien,
                            "mon_hoc_id_kiem_tra" => $mon_id,
                            "khoi_lop_kiem_tra" => $khoi_lop
                        ]);
                        if (!$stmt->fetchColumn()) {
                            throw new RuntimeException("Không thể cập nhật đề do quyền sở hữu, trạng thái hoặc phân công môn-khối thay đổi.");
                        }
                        $exam_id = (int) $post_exam_id;
                        $stmt = $conn->prepare(
                            "DELETE ctd
                             FROM chi_tiet_de_thi AS ctd
                             INNER JOIN de_thi AS d ON d.id = ctd.de_thi_id
                             WHERE d.id = :de_thi_id
                               AND d.giao_vien_id = :giao_vien_id
                               AND NOT EXISTS (
                                   SELECT 1 FROM ky_thi AS k WHERE k.de_thi_id = d.id
                               )"
                        );
                        $stmt->execute([
                            "de_thi_id" => $exam_id,
                            "giao_vien_id" => $id_giao_vien
                        ]);
                    }

                    $stmt = $conn->prepare(
                        "INSERT INTO chi_tiet_de_thi (de_thi_id, cau_hoi_id, thu_tu)
                         SELECT :de_thi_id, q.id, :thu_tu
                         FROM cau_hoi AS q
                         INNER JOIN de_thi AS d
                             ON d.id = :de_thi_id_kiem_tra
                            AND d.giao_vien_id = :giao_vien_id
                            AND d.mon_hoc_id = q.mon_hoc_id
                         INNER JOIN giao_vien_mon_hoc AS gm
                             ON gm.giao_vien_id = q.giao_vien_id
                            AND gm.mon_hoc_id = q.mon_hoc_id
                         WHERE q.id = :cau_hoi_id
                           AND q.giao_vien_id = :giao_vien_id_cau_hoi
                           AND q.khoi_lop = d.khoi_lop
                           AND q.khoi_lop IS NOT NULL
                           AND EXISTS (
                               SELECT 1
                               FROM phan_cong_giang_day AS pc
                               INNER JOIN lop_hoc AS l ON l.id = pc.lop_hoc_id
                               WHERE pc.giao_vien_id = q.giao_vien_id
                                 AND pc.mon_hoc_id = q.mon_hoc_id
                                 AND l.khoi_lop = q.khoi_lop
                           )"
                    );
                    foreach ($question_ids_hop_le as $index => $question_id) {
                        $stmt->execute([
                            "de_thi_id" => $exam_id,
                            "thu_tu" => $index + 1,
                            "de_thi_id_kiem_tra" => $exam_id,
                            "giao_vien_id" => $id_giao_vien,
                            "cau_hoi_id" => $question_id,
                            "giao_vien_id_cau_hoi" => $id_giao_vien
                        ]);
                        if ($stmt->rowCount() !== 1) {
                            throw new RuntimeException("Một câu hỏi không còn hợp lệ trong quá trình lưu đề thi.");
                        }
                    }
                    $conn->commit();
                    $so_cau_luu = count($question_ids_hop_le);
                    if ($hanh_dong === "tao") {
                        $_SESSION["thong_bao_de_thi"] = $phuong_thuc === "ngau_nhien"
                            ? "Đã tạo đề thi ngẫu nhiên gồm {$so_cau_luu} câu hỏi. Bộ câu hỏi này được lưu cố định vào đề thi nên mọi học sinh trong cùng kỳ thi làm chung một đề."
                            : "Đã tạo đề thi thành công.";
                    } else {
                        $_SESSION["thong_bao_de_thi"] = "Đã cập nhật đề thi thành công.";
                    }
                    header("Location: quan_ly_de_thi.php");
                    exit;
                }
            }

            if ($conn->inTransaction()) {
                $conn->rollBack();
            }
        }
    }

    if ($id_mon_hoc_hien_tai === null && $de_thi_hien_tai) {
        $id_mon_hoc_hien_tai = (int) $de_thi_hien_tai["mon_hoc_id"];
    }
    if (
        $id_mon_hoc_hien_tai === null
        && count($cac_mon_hoc) > 0
        && $du_lieu_form["mon_hoc_id"] === ""
    ) {
        $id_mon_hoc_hien_tai = (int) $cac_mon_hoc[0]["id"];
    }
    if (
        $id_mon_hoc_hien_tai !== null
        && !isset($mon_hoc_duoc_giao[(int) $id_mon_hoc_hien_tai])
    ) {
        $id_mon_hoc_hien_tai = null;
    }
    if ($du_lieu_form["mon_hoc_id"] === "" && $id_mon_hoc_hien_tai !== null) {
        $du_lieu_form["mon_hoc_id"] = (string) $id_mon_hoc_hien_tai;
    }

    $khoi_lop_hien_tai = is_string($du_lieu_form["khoi_lop"])
        && in_array($du_lieu_form["khoi_lop"], ["10", "11", "12"], true)
        ? $du_lieu_form["khoi_lop"]
        : null;
    if (
        $id_mon_hoc_hien_tai !== null
        && $khoi_lop_hien_tai !== null
        && isset($khoi_lop_theo_mon[(int) $id_mon_hoc_hien_tai])
        && in_array(
            $khoi_lop_hien_tai,
            $khoi_lop_theo_mon[(int) $id_mon_hoc_hien_tai]["khoi_lop"],
            true
        )
    ) {
        $stmt = $conn->prepare(
            "SELECT q.id, q.noi_dung, q.dap_an_a, q.dap_an_b, q.dap_an_c, q.dap_an_d, q.muc_do
             FROM cau_hoi AS q
             INNER JOIN giao_vien_mon_hoc AS gm
                 ON gm.giao_vien_id = q.giao_vien_id
                AND gm.mon_hoc_id = q.mon_hoc_id
             WHERE q.giao_vien_id = :giao_vien_id
               AND q.mon_hoc_id = :mon_hoc_id
               AND q.khoi_lop = :khoi_lop
             ORDER BY q.ngay_tao DESC, q.id DESC"
        );
        $stmt->execute([
            "giao_vien_id" => $id_giao_vien,
            "mon_hoc_id" => $id_mon_hoc_hien_tai,
            "khoi_lop" => $khoi_lop_hien_tai
        ]);
        $cac_cau_hoi = $stmt->fetchAll();
    }

    $stmt = $conn->prepare(
        "SELECT d.id, d.ten_de, d.mo_ta, d.mon_hoc_id, d.thoi_gian, d.ngay_tao, m.ten_mon,
                COUNT(DISTINCT ctd.id) AS so_cau_hoi,
                EXISTS(SELECT 1 FROM ky_thi AS k WHERE k.de_thi_id = d.id) AS da_su_dung
         FROM de_thi AS d
         INNER JOIN mon_hoc AS m ON m.id = d.mon_hoc_id
         LEFT JOIN chi_tiet_de_thi AS ctd ON ctd.de_thi_id = d.id
         WHERE d.giao_vien_id = :giao_vien_id
           AND EXISTS (
               SELECT 1 FROM giao_vien_mon_hoc AS gm
               WHERE gm.giao_vien_id = d.giao_vien_id
                 AND gm.mon_hoc_id = d.mon_hoc_id
           )
         GROUP BY d.id, d.ten_de, d.mo_ta, d.mon_hoc_id, d.thoi_gian, d.ngay_tao, m.ten_mon
         ORDER BY d.ngay_tao DESC, d.id DESC"
    );
    $stmt->execute(["giao_vien_id" => $id_giao_vien]);
    $danh_sach_de_thi = $stmt->fetchAll();
} catch (Throwable $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log($e->getMessage());
    if ($e instanceof PDOException) {
        http_response_code(500);
        exit("Không thể tải hoặc lưu đề thi lúc này.");
    }
    $loi = "Không thể hoàn tất thao tác. Vui lòng kiểm tra lại dữ liệu và thử lại.";
}

$ho_ten = (string) $giao_vien["ho_ten"];
$cac_lua_chon = [
    "A" => "dap_an_a",
    "B" => "dap_an_b",
    "C" => "dap_an_c",
    "D" => "dap_an_d"
];
$dang_hien_form = !$la_xem_truoc && ($id_sua === null || $che_do_sua || $_SERVER["REQUEST_METHOD"] === "POST");
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Tạo và quản lý đề thi trắc nghiệm của giáo viên.">
    <title>Quản lý đề thi | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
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
        .panel { margin-bottom: 18px; padding: 20px 22px; border: 1px solid #e8eef7; border-radius: 14px; background: #fff; box-shadow: 0 5px 18px rgba(28,59,102,.035); }
        .panel h3 { margin: 0 0 15px; color: #203452; font-size: 13px; font-weight: 700; }
        .exam-form .form-label { color: #405572; font-size: 10px; font-weight: 600; }
        .exam-form .form-control, .exam-form .form-select { min-height: 39px; border-color: #dfe8f3; border-radius: 8px; color: #334967; font-family: var(--font); font-size: 11px; }
        .exam-form textarea.form-control { min-height: 72px; resize: vertical; }
        .exam-subject-picker { display: flex; align-items: end; gap: 9px; margin-bottom: 14px; }
        .exam-subject-picker .form-select { max-width: 340px; min-height: 39px; border-color: #dfe8f3; border-radius: 8px; font-family: var(--font); font-size: 11px; }
        .question-picker { max-height: 390px; overflow-y: auto; display: grid; gap: 8px; padding: 2px; }
        .question-option { display: flex; align-items: start; gap: 10px; padding: 11px 12px; border: 1px solid #e7edf6; border-radius: 9px; cursor: pointer; }
        .question-option:hover { border-color: #b9d6fa; background: #f8fbff; }
        .question-option input { flex: 0 0 auto; margin-top: 3px; }
        .question-option strong { display: block; margin-bottom: 4px; color: #243c5e; font-size: 10px; }
        .question-option span { display: block; color: #61728b; font-size: 10px; line-height: 1.6; }
        .question-selection-count { position: sticky; bottom: 0; margin-top: 10px; padding: 10px 12px; border: 1px solid #dceaff; border-radius: 8px; background: #f3f8ff; color: #2665ae; font-size: 10px; font-weight: 700; }
        .creation-method { padding: 11px 12px 12px; border: 1px solid #e7edf6; border-radius: 9px; background: #fbfdff; }
        .creation-method legend { margin: 0 0 7px; padding: 0 4px; color: #405572; font-size: 10px; font-weight: 600; }
        .exam-form .form-check-label { color: #334967; font-size: 11px; }
        #bankSummary.khong-du { border-color: #f3dfb8; background: #fff8e9; color: #9b6b12; }
        .exam-list { display: grid; gap: 12px; }
        .exam-card { padding: 17px 19px; border: 1px solid #e8eef7; border-radius: 12px; background: #fff; box-shadow: 0 4px 15px rgba(28,59,102,.03); }
        .exam-card-head { display: flex; align-items: start; justify-content: space-between; gap: 16px; }
        .exam-card h3 { margin: 0; color: #203452; font-size: 13px; font-weight: 700; }
        .exam-description { margin: 7px 0 0; color: #74839a; font-size: 10px; line-height: 1.65; white-space: pre-line; }
        .exam-meta { display: flex; flex-wrap: wrap; gap: 7px; margin-top: 12px; }
        .exam-tag { display: inline-flex; align-items: center; gap: 5px; padding: 6px 9px; border: 1px solid #dceaff; border-radius: 18px; background: #f3f8ff; color: #2665ae; font-size: 9px; font-weight: 600; }
        .exam-tag.locked { border-color: #f3dfb8; background: #fff8e9; color: #9b6b12; }
        .exam-actions { display: flex; flex-wrap: wrap; justify-content: end; gap: 6px; }
        .exam-actions .btn { min-height: 32px; padding: 6px 9px; font-size: 10px; white-space: nowrap; }
        .exam-empty { padding: 40px 18px; color: #7e8da3; font-size: 11px; text-align: center; }
        .exam-empty i { display: block; margin-bottom: 12px; color: #8ebcf4; font-size: 34px; }
        .preview-header { margin-bottom: 18px; padding: 21px 23px; border-radius: 14px; background: linear-gradient(112deg,#0a67d8 0%,#1686ff 100%); color: #fff; }
        .preview-header h2 { margin: 0; font-size: 18px; font-weight: 700; }
        .preview-header p { margin: 8px 0 0; color: #e5f1ff; font-size: 11px; white-space: pre-line; }
        .preview-question { margin-bottom: 12px; padding: 17px 19px; border: 1px solid #e8eef7; border-radius: 12px; background: #fff; }
        .preview-question h3 { margin: 0 0 12px; color: #203452; font-size: 12px; font-weight: 600; line-height: 1.7; white-space: pre-line; }
        .preview-answers { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .preview-answer { padding: 8px 10px; border: 1px solid #edf1f7; border-radius: 8px; color: #64748b; font-size: 10px; line-height: 1.55; }
        .preview-answer strong { margin-right: 5px; color: #426182; }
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
            .exam-subject-picker { align-items: stretch; flex-direction: column; }
            .exam-subject-picker .form-select { max-width: none; }
        }
        @media (max-width: 480px) {
            .page-heading { align-items: start; flex-direction: column; }
            .preview-answers { grid-template-columns: 1fr; }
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
                <a class="teacher-nav-link" href="quan_ly_cau_hoi.php"><i class="bi bi-patch-question" aria-hidden="true"></i><span>Quản lý câu hỏi</span></a>
                <a class="teacher-nav-link active" href="quan_ly_de_thi.php" aria-current="page"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><span>Quản lý đề thi</span></a>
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
                    <div><h1 class="topbar-title"><?= $la_xem_truoc ? "Xem trước đề thi" : "Quản lý đề thi" ?></h1><p class="topbar-subtitle">Tạo đề thi từ ngân hàng câu hỏi thuộc môn học được phân công</p></div>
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
                    <div><h2><?= $la_xem_truoc ? "Xem trước đề thi" : ($che_do_sua ? "Chỉnh sửa đề thi" : "Danh sách đề thi") ?></h2><p><?= $la_xem_truoc ? "Đáp án đúng được ẩn trong chế độ xem trước." : "Quản lý đề thi và câu hỏi do bạn tạo." ?></p></div>
                    <?php if ($la_xem_truoc): ?>
                        <a class="btn btn-outline-primary" href="quan_ly_de_thi.php"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Quay lại danh sách</a>
                    <?php elseif ($che_do_sua): ?>
                        <a class="btn btn-outline-primary" href="quan_ly_de_thi.php"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Quay lại danh sách</a>
                    <?php else: ?>
                        <a class="btn btn-primary" href="#formDeThi"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tạo đề thi</a>
                    <?php endif; ?>
                </div>
                <?php if ($thong_bao !== ""): ?><div class="alert alert-info small" role="status"><?= $escape($thong_bao) ?></div><?php endif; ?>
                <?php if ($loi !== ""): ?><div class="alert alert-danger small" role="alert"><?= $escape($loi) ?></div><?php endif; ?>

                <?php if ($la_xem_truoc && $de_thi_hien_tai): ?>
                    <section class="preview-header">
                        <h2><?= $escape($de_thi_hien_tai["ten_de"]) ?></h2>
                        <?php if ((string) ($de_thi_hien_tai["mo_ta"] ?? "") !== ""): ?><p><?= $escape($de_thi_hien_tai["mo_ta"]) ?></p><?php endif; ?>
                        <p><?= $escape($de_thi_hien_tai["ten_mon"]) ?> · <?= (int) $de_thi_hien_tai["thoi_gian"] ?> phút · <?= count($cac_cau_hoi_duoc_chon) ?> câu hỏi</p>
                    </section>
                    <?php if (count($cac_cau_hoi_duoc_chon) > 0): ?>
                        <?php foreach ($cac_cau_hoi_duoc_chon as $index => $cau_hoi): ?>
                            <article class="preview-question">
                                <h3>Câu <?= $index + 1 ?>. <?= $escape($cau_hoi["noi_dung"]) ?></h3>
                                <div class="preview-answers">
                                    <?php foreach ($cac_lua_chon as $chu_cai => $cot): ?>
                                        <div class="preview-answer"><strong><?= $chu_cai ?>.</strong><?= $escape($cau_hoi[$cot]) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="exam-empty" role="status"><i class="bi bi-file-earmark-x" aria-hidden="true"></i>Đề thi hiện không có câu hỏi hợp lệ để xem trước.</div>
                    <?php endif; ?>
                <?php else: ?>
                    <?php if ($dang_hien_form): ?>
                        <?php if (count($cac_mon_hoc) === 0): ?>
                            <div class="alert alert-warning small" role="status">Bạn chưa được phân công môn học nên chưa thể tạo đề thi.</div>
                        <?php endif; ?>
                        <section class="panel" id="formDeThi" aria-labelledby="formDeThiTitle">
                            <h3 id="formDeThiTitle"><?= $che_do_sua ? "Chỉnh sửa đề thi" : "Tạo đề thi mới" ?></h3>
                            <?php if ($che_do_sua && $de_thi_da_su_dung): ?>
                                <div class="alert alert-warning small mb-0" role="status">Đề thi đã được sử dụng trong kỳ thi và không thể chỉnh sửa.</div>
                            <?php else: ?>
                                <div class="exam-form">
                                    <div class="row g-3">
                                        <div class="col-lg-4">
                                            <label class="form-label" for="tenDe">Tên đề thi</label>
                                            <input class="form-control" id="tenDe" name="ten_de" type="text" maxlength="200" required form="examForm" value="<?= $escape($du_lieu_form["ten_de"]) ?>">
                                        </div>
                                        <div class="col-lg-3 col-sm-6">
                                            <label class="form-label" for="monHocDeThi">Môn học</label>
                                            <select class="form-select" id="monHocDeThi" name="mon_hoc_id" form="examForm" required <?= count($cac_mon_hoc) === 0 ? "disabled" : "" ?>>
                                                <option value="">Chọn môn học</option>
                                                <?php foreach ($cac_mon_hoc as $mon_hoc): ?>
                                                    <option value="<?= (int) $mon_hoc["id"] ?>" <?= (string) $du_lieu_form["mon_hoc_id"] === (string) $mon_hoc["id"] ? "selected" : "" ?>><?= $escape($mon_hoc["ten_mon"]) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-lg-2 col-sm-6">
                                            <label class="form-label" for="khoiLopDeThi">Khối lớp</label>
                                            <select class="form-select" id="khoiLopDeThi" name="khoi_lop" form="examForm" required disabled>
                                                <option value="">Chọn môn học trước</option>
                                            </select>
                                        </div>
                                        <div class="col-lg-3 col-sm-6">
                                            <label class="form-label" for="thoiGian">Thời gian (phút)</label>
                                            <input class="form-control" id="thoiGian" name="thoi_gian" type="number" min="1" max="600" step="1" required form="examForm" value="<?= $escape($du_lieu_form["thoi_gian"]) ?>">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="moTa">Mô tả (không bắt buộc)</label>
                                            <textarea class="form-control" id="moTa" name="mo_ta" maxlength="60000" form="examForm"><?= $escape($du_lieu_form["mo_ta"]) ?></textarea>
                                        </div>
                                        <?php $la_ngau_nhien = !$che_do_sua && $du_lieu_form["phuong_thuc"] === "ngau_nhien"; ?>
                                        <?php if (!$che_do_sua): ?>
                                            <div class="col-12">
                                                <fieldset class="creation-method">
                                                    <legend class="form-label">Phương thức tạo đề</legend>
                                                    <div class="d-flex flex-wrap gap-3">
                                                        <div class="form-check">
                                                            <input class="form-check-input method-radio" type="radio" name="phuong_thuc" id="phuongThucThoCong" value="tho_cong" form="examForm" <?= $la_ngau_nhien ? "" : "checked" ?>>
                                                            <label class="form-check-label" for="phuongThucThoCong">Chọn câu hỏi thủ công</label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input method-radio" type="radio" name="phuong_thuc" id="phuongThucNgauNhien" value="ngau_nhien" form="examForm" <?= $la_ngau_nhien ? "checked" : "" ?>>
                                                            <label class="form-check-label" for="phuongThucNgauNhien">Tạo đề ngẫu nhiên từ ngân hàng câu hỏi</label>
                                                        </div>
                                                    </div>
                                                </fieldset>
                                            </div>
                                            <div class="col-12<?= $la_ngau_nhien ? "" : " d-none" ?>" id="randomFields">
                                                <div class="row g-3">
                                                    <div class="col-lg-3 col-sm-4 col-6">
                                                        <label class="form-label" for="soCauHoi">Số câu hỏi</label>
                                                        <input class="form-control" id="soCauHoi" name="so_cau" type="number" min="1" max="<?= (int) $so_cau_hoi_toi_da ?>" step="1" form="examForm" inputmode="numeric" placeholder="Ví dụ: 10" value="<?= $escape($du_lieu_form["so_cau"]) ?>">
                                                    </div>
                                                    <div class="col-lg-9 col-sm-8 col-12">
                                                        <span class="form-label d-block" id="mucDoNhan">Lọc theo mức độ</span>
                                                        <div class="d-flex flex-wrap gap-3" role="group" aria-labelledby="mucDoNhan">
                                                            <?php foreach ($cac_muc_do as $ma_muc_do => $ten_muc_do): ?>
                                                                <div class="form-check">
                                                                    <input class="form-check-input level-checkbox" type="checkbox" name="muc_do[]" id="muc_do_<?= $escape($ma_muc_do) ?>" value="<?= $escape($ma_muc_do) ?>" form="examForm" <?= in_array($ma_muc_do, $du_lieu_form["muc_do"], true) ? "checked" : "" ?>>
                                                                    <label class="form-check-label" for="muc_do_<?= $escape($ma_muc_do) ?>"><?= $escape($ten_muc_do) ?></label>
                                                                </div>
                                                            <?php endforeach; ?>
                                                        </div>
                                                    </div>
                                                    <div class="col-12">
                                                        <div class="question-selection-count" aria-live="polite" id="bankSummary">
                                                            Ngân hàng môn học này: <?= count($cac_cau_hoi) ?> câu (<?= $escape(implode(" · ", array_map(
                                                                static function (string $ma_muc_do) use ($cac_cau_hoi, $cac_muc_do): string {
                                                                    $dem = 0;
                                                                    foreach ($cac_cau_hoi as $cau_hoi) {
                                                                        if ((string) $cau_hoi["muc_do"] === $ma_muc_do) {
                                                                            $dem++;
                                                                        }
                                                                    }
                                                                    return $cac_muc_do[$ma_muc_do] . " " . $dem;
                                                                },
                                                                $cac_ma_muc_do
                                                            ))) ?>).
                                                        </div>
                                                        <p class="text-secondary small mb-0 mt-2">Hệ thống chỉ chọn trong số câu hỏi do chính bạn tạo thuộc môn học đã chọn, không trùng nhau, và lưu cố định vào đề thi để mọi học sinh trong cùng kỳ thi làm chung một đề.</p>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                        <div class="col-12<?= $la_ngau_nhien ? " d-none" : "" ?>" id="manualPicker">
                                            <label class="form-label" for="monHocChonCauHoi">Chọn câu hỏi từ ngân hàng</label>
                                            <p class="text-secondary small mb-2">Chọn môn học ở phía trên để tải câu hỏi do bạn tạo trong môn đó.</p>
                                            <div class="question-picker" id="questionPicker">
                                                <?php if (count($cac_cau_hoi) === 0): ?>
                                                    <div class="text-secondary small py-3">Môn học này chưa có câu hỏi do bạn tạo. Hãy thêm câu hỏi trong <a href="quan_ly_cau_hoi.php">Ngân hàng câu hỏi</a>.</div>
                                                <?php else: ?>
                                                    <?php foreach ($cac_cau_hoi as $cau_hoi): ?>
                                                        <?php $selected = in_array((string) $cau_hoi["id"], $du_lieu_form["cau_hoi_ids"], true); ?>
                                                        <label class="question-option" data-muc-do="<?= $escape($cau_hoi["muc_do"]) ?>">
                                                            <input class="form-check-input question-checkbox" type="checkbox" name="cau_hoi_ids[]" value="<?= (int) $cau_hoi["id"] ?>" form="examForm" <?= $selected ? "checked" : "" ?>>
                                                            <span>
                                                                <strong><?= $escape($cac_muc_do[$cau_hoi["muc_do"]] ?? $cau_hoi["muc_do"]) ?> · Câu #<?= (int) $cau_hoi["id"] ?></strong>
                                                                <span><?= $escape($cau_hoi["noi_dung"]) ?></span>
                                                            </span>
                                                        </label>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </div>
                                            <div class="question-selection-count" aria-live="polite">Đã chọn <span id="selectedQuestionCount"><?= count($du_lieu_form["cau_hoi_ids"]) ?></span> câu hỏi</div>
                                        </div>
                                        <div class="col-12 d-flex flex-wrap gap-2">
                                            <button class="btn btn-primary" id="saveExamButton" type="submit" form="examForm" <?= count($cac_mon_hoc) === 0 ? "disabled" : "" ?>>
                                                <i class="bi bi-check2 me-1" aria-hidden="true"></i><?= $che_do_sua ? "Lưu thay đổi" : "Tạo đề thi" ?>
                                            </button>
                                            <?php if ($che_do_sua): ?><a class="btn btn-outline-secondary" href="quan_ly_de_thi.php">Hủy chỉnh sửa</a><?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </section>
                        <form id="examForm" method="post" action="quan_ly_de_thi.php<?= $che_do_sua ? "?sua=" . (int) $de_thi_hien_tai["id"] : "" ?>">
                            <input type="hidden" name="csrf_token" value="<?= $escape($_SESSION["csrf_de_thi"]) ?>">
                            <input type="hidden" name="hanh_dong" value="<?= $che_do_sua ? "cap_nhat" : "tao" ?>">
                            <?php if ($che_do_sua): ?><input type="hidden" name="de_thi_id" value="<?= (int) $de_thi_hien_tai["id"] ?>"><?php endif; ?>
                        </form>
                    <?php endif; ?>

                    <?php if ($de_thi_hien_tai && $id_sua === null): ?>
                        <section class="preview-header">
                            <h2><?= $escape($de_thi_hien_tai["ten_de"]) ?></h2>
                            <?php if ((string) ($de_thi_hien_tai["mo_ta"] ?? "") !== ""): ?><p><?= $escape($de_thi_hien_tai["mo_ta"]) ?></p><?php endif; ?>
                            <p><?= $escape($de_thi_hien_tai["ten_mon"]) ?> · <?= (int) $de_thi_hien_tai["thoi_gian"] ?> phút · <?= count($cac_cau_hoi_duoc_chon) ?> câu hỏi</p>
                        </section>
                        <?php foreach ($cac_cau_hoi_duoc_chon as $index => $cau_hoi): ?>
                            <article class="preview-question">
                                <h3>Câu <?= $index + 1 ?>. <?= $escape($cau_hoi["noi_dung"]) ?></h3>
                                <div class="preview-answers">
                                    <?php foreach ($cac_lua_chon as $chu_cai => $cot): ?>
                                        <div class="preview-answer"><strong><?= $chu_cai ?>.</strong><?= $escape($cau_hoi[$cot]) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if ($id_de_thi_hien_tai !== null && !$de_thi_hien_tai): ?>
                        <div class="alert alert-warning small">Không tìm thấy đề thi.</div>
                    <?php endif; ?>

                    <?php if ($id_de_thi_hien_tai === null): ?>
                        <section aria-labelledby="examListTitle">
                            <div class="d-flex justify-content-between align-items-end gap-3 mb-3">
                                <div><h2 id="examListTitle" class="h6 fw-bold mb-1">Đề thi của tôi</h2><p class="text-secondary small mb-0"><?= count($danh_sach_de_thi) ?> đề thi</p></div>
                            </div>
                            <?php if (count($danh_sach_de_thi) > 0): ?>
                                <div class="exam-list">
                                    <?php foreach ($danh_sach_de_thi as $de_thi): ?>
                                        <article class="exam-card">
                                            <div class="exam-card-head">
                                                <div class="flex-grow-1">
                                                    <h3><?= $escape($de_thi["ten_de"]) ?></h3>
                                                    <?php if ((string) ($de_thi["mo_ta"] ?? "") !== ""): ?><p class="exam-description"><?= $escape($de_thi["mo_ta"]) ?></p><?php endif; ?>
                                                    <div class="exam-meta">
                                                        <span class="exam-tag"><i class="bi bi-book" aria-hidden="true"></i><?= $escape($de_thi["ten_mon"]) ?></span>
                                                        <span class="exam-tag"><i class="bi bi-clock" aria-hidden="true"></i><?= (int) $de_thi["thoi_gian"] ?> phút</span>
                                                        <span class="exam-tag"><i class="bi bi-list-check" aria-hidden="true"></i><?= (int) $de_thi["so_cau_hoi"] ?> câu</span>
                                                        <?php if ((bool) $de_thi["da_su_dung"]): ?><span class="exam-tag locked"><i class="bi bi-lock-fill" aria-hidden="true"></i>Đã dùng trong kỳ thi</span><?php endif; ?>
                                                    </div>
                                                </div>
                                                <div class="exam-actions">
                                                    <a class="btn btn-outline-primary" href="quan_ly_de_thi.php?xem=<?= (int) $de_thi["id"] ?>"><i class="bi bi-eye me-1" aria-hidden="true"></i>Xem trước</a>
                                                    <?php if (!(bool) $de_thi["da_su_dung"]): ?><a class="btn btn-outline-secondary" href="quan_ly_de_thi.php?sua=<?= (int) $de_thi["id"] ?>"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Chỉnh sửa</a><?php endif; ?>
                                                </div>
                                            </div>
                                        </article>
                                    <?php endforeach; ?>
                                </div>
                            <?php else: ?>
                                <div class="exam-empty" role="status"><i class="bi bi-file-earmark-text" aria-hidden="true"></i>Bạn chưa tạo đề thi nào. Chọn “Tạo đề thi” để bắt đầu từ ngân hàng câu hỏi của mình.</div>
                            <?php endif; ?>
                        </section>
                    <?php endif; ?>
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
            const khoiLopBanDau = <?= json_encode(
                is_string($du_lieu_form["khoi_lop"]) ? $du_lieu_form["khoi_lop"] : "",
                JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
            ) ?>;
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

            const subjectSelect = document.getElementById("monHocDeThi");
            const gradeSelect = document.getElementById("khoiLopDeThi");
            const saveButton = document.getElementById("saveExamButton");
            const picker = document.getElementById("questionPicker");
            const count = document.getElementById("selectedQuestionCount");
            const manualPicker = document.getElementById("manualPicker");
            const randomFields = document.getElementById("randomFields");
            const soCauInput = document.getElementById("soCauHoi");
            const bankSummary = document.getElementById("bankSummary");
            const tenCacMucDo = { de: "Dễ", trung_binh: "Trung bình", kho: "Khó" };
            const capNhatLuaChonKhoi = (xoaLuaChon = false) => {
                if (!gradeSelect || !subjectSelect) return;
                const subjectId = subjectSelect.value;
                const cacKhoi = khoiLopTheoMon[subjectId]?.khoi_lop || [];
                const khoiCanChon = xoaLuaChon ? "" : khoiLopBanDau;
                gradeSelect.replaceChildren();
                if (!subjectId) {
                    gradeSelect.add(new Option("Chọn môn học trước", ""));
                    gradeSelect.disabled = true;
                    return;
                }
                if (cacKhoi.length === 0) {
                    gradeSelect.add(new Option("Môn học chưa có khối được phân công", ""));
                    gradeSelect.disabled = true;
                    return;
                }
                gradeSelect.add(new Option("Chọn khối lớp", ""));
                cacKhoi.forEach((khoi) => {
                    const option = new Option("Khối " + khoi, khoi);
                    option.selected = khoi === khoiCanChon;
                    gradeSelect.add(option);
                });
                gradeSelect.disabled = false;
            };
            if (subjectSelect) {
                capNhatLuaChonKhoi();
                subjectSelect.addEventListener("change", () => capNhatLuaChonKhoi(true));
            }
            const laCheDoNgauNhien = () => randomFields !== null
                && document.querySelector("input[name='phuong_thuc']:checked")?.value === "ngau_nhien";
            const docSoCau = () => {
                const soCau = soCauInput ? Number.parseInt(soCauInput.value, 10) : NaN;
                return Number.isInteger(soCau) && soCau >= 1 ? soCau : null;
            };
            const thongKeNganHang = () => {
                const theoMuc = { de: 0, trung_binh: 0, kho: 0 };
                let tong = 0;
                if (picker) {
                    picker.querySelectorAll(".question-option").forEach((item) => {
                        const muc = item.dataset.mucDo;
                        if (Object.prototype.hasOwnProperty.call(theoMuc, muc)) {
                            theoMuc[muc] += 1;
                            tong += 1;
                        }
                    });
                }
                let hopLe = 0;
                document.querySelectorAll(".level-checkbox:checked").forEach((box) => {
                    hopLe += theoMuc[box.value] || 0;
                });
                return { tong, theoMuc, hopLe };
            };
            const capNhatThongKeNganHang = () => {
                if (!bankSummary) return;
                const { tong, theoMuc, hopLe } = thongKeNganHang();
                const soCau = docSoCau();
                let text = "Ngân hàng môn học này: " + tong + " câu ("
                    + Object.keys(tenCacMucDo).map((muc) => tenCacMucDo[muc] + " " + theoMuc[muc]).join(" · ")
                    + "). Theo mức độ đang chọn: " + hopLe + " câu.";
                if (soCau !== null) {
                    text += hopLe >= soCau
                        ? " Đủ " + soCau + " câu để tạo đề."
                        : " Không đủ " + soCau + " câu, hệ thống sẽ không tạo đề thiếu câu.";
                }
                bankSummary.textContent = text;
                bankSummary.classList.toggle("khong-du", soCau !== null && hopLe < soCau);
            };
            const updateCount = () => {
                const selected = document.querySelectorAll(".question-checkbox:checked").length;
                if (count) count.textContent = String(selected);
                if (saveButton) {
                    if (!subjectSelect || subjectSelect.disabled) {
                        saveButton.disabled = true;
                    } else if (laCheDoNgauNhien()) {
                        saveButton.disabled = docSoCau() === null
                            || document.querySelectorAll(".level-checkbox:checked").length === 0;
                    } else {
                        saveButton.disabled = selected === 0;
                    }
                }
                capNhatThongKeNganHang();
            };
            const applyPhuongThuc = () => {
                const laNgauNhien = laCheDoNgauNhien();
                if (manualPicker) manualPicker.classList.toggle("d-none", laNgauNhien);
                if (randomFields) randomFields.classList.toggle("d-none", !laNgauNhien);
                if (picker) {
                    picker.querySelectorAll(".question-checkbox").forEach((box) => {
                        box.disabled = laNgauNhien;
                    });
                }
                updateCount();
            };
            const bindQuestionCheckboxes = () => {
                if (!picker) return;
                picker.querySelectorAll(".question-checkbox").forEach((checkbox) => {
                    checkbox.addEventListener("change", updateCount);
                });
                updateCount();
            };
            bindQuestionCheckboxes();
            document.querySelectorAll(".method-radio").forEach((radio) => radio.addEventListener("change", applyPhuongThuc));
            document.querySelectorAll(".level-checkbox").forEach((box) => box.addEventListener("change", updateCount));
            if (soCauInput) {
                soCauInput.addEventListener("input", updateCount);
            }
            let latestQuestionRequest = 0;
            const taiCauHoiTheoLuaChon = async () => {
                const requestId = ++latestQuestionRequest;
                if (!subjectSelect || !gradeSelect || !picker) return;
                if (!subjectSelect.value || !gradeSelect.value) {
                    picker.replaceChildren();
                    const prompt = document.createElement("p");
                    prompt.className = "text-secondary small py-3";
                    prompt.textContent = "Chọn môn học và khối lớp để tải câu hỏi phù hợp.";
                    picker.appendChild(prompt);
                    updateCount();
                    return;
                }
                picker.replaceChildren();
                const loading = document.createElement("p");
                loading.className = "text-secondary small py-3";
                loading.textContent = "Đang tải câu hỏi...";
                picker.appendChild(loading);
                updateCount();
                try {
                    const query = new URLSearchParams({
                        ajax: "cau_hoi",
                        mon_hoc_id: subjectSelect.value,
                        khoi_lop: gradeSelect.value
                    });
                    const response = await fetch(
                        "quan_ly_de_thi.php?" + query.toString(),
                        { headers: { "Accept": "application/json" } }
                    );
                    const questions = await response.json();
                    if (!response.ok || !Array.isArray(questions)) {
                        throw new Error("Không thể tải câu hỏi thuộc môn học và khối lớp này.");
                    }
                    if (requestId !== latestQuestionRequest) return;
                    picker.replaceChildren();
                    if (questions.length === 0) {
                        const empty = document.createElement("div");
                        empty.className = "text-secondary small py-3";
                        empty.textContent = "Khối lớp này chưa có câu hỏi do bạn tạo trong môn học đã chọn.";
                        picker.appendChild(empty);
                    } else {
                        questions.forEach((question) => {
                            const label = document.createElement("label");
                            label.className = "question-option";
                            label.dataset.mucDo = String(question.muc_do);
                            const checkbox = document.createElement("input");
                            checkbox.className = "form-check-input question-checkbox";
                            checkbox.type = "checkbox";
                            checkbox.name = "cau_hoi_ids[]";
                            checkbox.value = String(question.id);
                            checkbox.setAttribute("form", "examForm");
                            const wrapper = document.createElement("span");
                            const title = document.createElement("strong");
                            title.textContent = (tenCacMucDo[question.muc_do] || question.muc_do) + " · Câu #" + question.id;
                            const body = document.createElement("span");
                            body.textContent = question.noi_dung;
                            wrapper.append(title, body);
                            label.append(checkbox, wrapper);
                            picker.appendChild(label);
                        });
                    }
                    bindQuestionCheckboxes();
                    applyPhuongThuc();
                } catch (error) {
                    if (requestId !== latestQuestionRequest) return;
                    picker.replaceChildren();
                    const message = document.createElement("p");
                    message.className = "text-danger small py-3";
                    message.textContent = error.message;
                    picker.appendChild(message);
                    updateCount();
                }
            };
            if (subjectSelect && picker) {
                subjectSelect.addEventListener("change", taiCauHoiTheoLuaChon);
            }
            if (gradeSelect && picker) {
                gradeSelect.addEventListener("change", taiCauHoiTheoLuaChon);
            }
            applyPhuongThuc();

            const examForm = document.getElementById("examForm");
            if (examForm) {
                examForm.addEventListener("submit", (event) => {
                    if (laCheDoNgauNhien()) {
                        if (docSoCau() === null) {
                            event.preventDefault();
                            if (soCauInput) soCauInput.focus();
                        }
                        return;
                    }
                    if (document.querySelectorAll(".question-checkbox:checked").length === 0) {
                        event.preventDefault();
                        if (saveButton) saveButton.focus();
                    }
                });
            }
        })();
    </script>
</body>
</html>
