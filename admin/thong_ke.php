<?php
// Buffer noi dung de nhanh xuat Excel co the huy toan bo output da sinh truoc do
// (cau_hinh ket_noi_csdl.php co 2 byte CRLF nam truoc the <?php).
ob_start();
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
    error_log("Admin statistics verification error: " . $e->getMessage());
    http_response_code(500);
    exit("Không thể xác minh quyền quản trị lúc này.");
}

$escape = static function ($value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
};
$nguong_dat = 5.0;
$loi_tai_du_lieu = false;
$loi_bo_loc = false;
$danh_sach_lop = [];
$danh_sach_mon = [];
$danh_sach_ky_thi = [];
$thong_ke = [
    "so_hoc_sinh" => 0,
    "so_ky_thi" => 0,
    "so_bai_nop" => 0,
    "so_bai_co_diem" => 0,
    "diem_trung_binh" => null,
    "so_ket_qua_hoc_sinh" => 0,
    "so_dat" => 0,
    "so_chua_dat" => 0,
];
$ty_le_dat = null;
$ty_le_chua_dat = null;
$phan_bo_diem = array_fill(0, 6, 0);
$nhan_nhom_diem = ["Dưới 2", "2 đến dưới 4", "4 đến dưới 5", "5 đến dưới 7", "7 đến dưới 9", "Từ 9 trở lên"];
$ket_qua_theo_mon = [];
$bang_theo_nhom = [];

$read_filter_id = static function (string $key) use (&$loi_bo_loc): ?int {
    if (!array_key_exists($key, $_GET) || $_GET[$key] === "") {
        return null;
    }
    if (!is_string($_GET[$key])) {
        $loi_bo_loc = true;
        return null;
    }
    $id = filter_var($_GET[$key], FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]]);
    if ($id === false) {
        $loi_bo_loc = true;
        return null;
    }
    return (int) $id;
};

$lop_hoc_id = $read_filter_id("lop_hoc_id");
$mon_hoc_id = $read_filter_id("mon_hoc_id");
$ky_thi_id = $read_filter_id("ky_thi_id");
$export_csv = isset($_GET["export"]) && is_string($_GET["export"]) && $_GET["export"] === "csv";
$export_xlsx = isset($_GET["export"]) && is_string($_GET["export"]) && $_GET["export"] === "xlsx";

$where = [];
$params = [];
if ($lop_hoc_id !== null) {
    $where[] = "k.lop_hoc_id = :filter_lop_hoc_id";
    $params["filter_lop_hoc_id"] = $lop_hoc_id;
}
if ($mon_hoc_id !== null) {
    $where[] = "d.mon_hoc_id = :filter_mon_hoc_id";
    $params["filter_mon_hoc_id"] = $mon_hoc_id;
}
if ($ky_thi_id !== null) {
    $where[] = "k.id = :filter_ky_thi_id";
    $params["filter_ky_thi_id"] = $ky_thi_id;
}
if ($loi_bo_loc) {
    $where[] = "1 = 0";
}
$where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";
$from_sql = "
    FROM bai_lam bl
    INNER JOIN ky_thi k ON k.id = bl.ky_thi_id
    INNER JOIN de_thi d ON d.id = k.de_thi_id
    INNER JOIN mon_hoc m ON m.id = d.mon_hoc_id
    INNER JOIN lop_hoc l ON l.id = k.lop_hoc_id
    INNER JOIN nguoi_dung hs ON hs.id = bl.hoc_sinh_id AND hs.vai_tro = 'hocsinh'
";

if (array_key_exists("detail", $_GET)) {
    $respond_json = static function (array $payload, int $status = 200): void {
        if (ob_get_level() > 0) {
            ob_clean();
        }
        http_response_code($status);
        header("Content-Type: application/json; charset=UTF-8");
        header("Cache-Control: no-store");
        header("X-Content-Type-Options: nosniff");
        try {
            echo json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
            );
        } catch (JsonException $e) {
            error_log("Admin statistics detail JSON encoding error: " . $e->getMessage());
            http_response_code(500);
            echo '{"success":false,"message":"Không thể tạo phản hồi dữ liệu."}';
        }
    };

    $detail_action = $_GET["detail"];
    $detail_exam_raw = $_GET["ky_thi_id"] ?? null;
    $detail_group = $_GET["nhom"] ?? null;
    $detail_search_raw = $_GET["tu_khoa"] ?? "";
    $detail_exam_id = is_string($detail_exam_raw)
        ? filter_var($detail_exam_raw, FILTER_VALIDATE_INT, ["options" => ["min_range" => 1]])
        : false;

    if (
        ($_SERVER["REQUEST_METHOD"] ?? "") !== "GET"
        || !is_string($detail_action)
        || $detail_action !== "students"
        || $detail_exam_id === false
        || !is_string($detail_group)
        || !in_array($detail_group, ["dat", "chua_dat"], true)
        || !is_string($detail_search_raw)
    ) {
        $respond_json(["success" => false, "message" => "Yêu cầu xem danh sách không hợp lệ."], 400);
        exit;
    }

    $detail_search = trim($detail_search_raw);
    if (mb_strlen($detail_search, "UTF-8") > 100) {
        $respond_json(["success" => false, "message" => "Từ khóa tìm kiếm không được vượt quá 100 ký tự."], 400);
        exit;
    }

    try {
        $stmt = $conn->prepare(
            "SELECT k.id AS ky_thi_id, k.ten_ky_thi,
                    l.id AS lop_hoc_id, l.ten_lop, l.nam_hoc,
                    m.id AS mon_hoc_id, m.ten_mon
             FROM ky_thi k
             INNER JOIN lop_hoc l ON l.id = k.lop_hoc_id
             INNER JOIN de_thi d ON d.id = k.de_thi_id
             INNER JOIN mon_hoc m ON m.id = d.mon_hoc_id
             WHERE k.id = :ky_thi_id
             LIMIT 1"
        );
        $stmt->execute(["ky_thi_id" => (int) $detail_exam_id]);
        $exam = $stmt->fetch();
        if (!$exam) {
            $respond_json(["success" => false, "message" => "Không tìm thấy kỳ thi được yêu cầu."], 404);
            exit;
        }

        $student_sql = "
            SELECT hs.id, hs.ho_ten, hs.ten_dang_nhap,
                   MAX(CASE
                       WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                        AND bl.thoi_gian_nop IS NOT NULL
                        AND bl.diem IS NOT NULL THEN bl.diem
                   END) AS diem_cao_nhat,
                   COUNT(bl.id) AS so_bai_lam
            FROM ky_thi k
            INNER JOIN lop_hoc l ON l.id = k.lop_hoc_id
            INNER JOIN nguoi_dung hs
                ON hs.lop_hoc_id = l.id
               AND hs.vai_tro = 'hocsinh'
            LEFT JOIN bai_lam bl
                ON bl.ky_thi_id = k.id
               AND bl.hoc_sinh_id = hs.id
            WHERE k.id = :ky_thi_id
        ";
        $student_params = ["ky_thi_id" => (int) $detail_exam_id];
        if ($detail_search !== "") {
            $student_sql .= "
                AND (hs.ho_ten LIKE :search_ho_ten
                     OR hs.ten_dang_nhap LIKE :search_ten_dang_nhap)
            ";
            $search_like = "%" . $detail_search . "%";
            $student_params["search_ho_ten"] = $search_like;
            $student_params["search_ten_dang_nhap"] = $search_like;
        }
        $student_sql .= "
            GROUP BY hs.id, hs.ho_ten, hs.ten_dang_nhap
            ORDER BY hs.ho_ten, hs.id
        ";

        $stmt = $conn->prepare($student_sql);
        $stmt->execute($student_params);
        $students = [];
        foreach ($stmt->fetchAll() as $row) {
            $score = $row["diem_cao_nhat"] === null ? null : (float) $row["diem_cao_nhat"];
            $passed = $score !== null && $score >= $nguong_dat;
            if (($detail_group === "dat") !== $passed) {
                continue;
            }

            if ($passed) {
                $status = "Đạt";
            } elseif ($score !== null) {
                $status = "Không đạt";
            } elseif ((int) $row["so_bai_lam"] === 0) {
                $status = "Chưa tham gia";
            } else {
                $status = "—";
            }

            $students[] = [
                "id" => (int) $row["id"],
                "ho_ten" => (string) $row["ho_ten"],
                "ten_dang_nhap" => (string) $row["ten_dang_nhap"],
                "diem" => $score,
                "trang_thai" => $status,
            ];
        }

        $respond_json([
            "success" => true,
            "exam" => [
                "ten_lop" => (string) $exam["ten_lop"],
                "ten_mon" => (string) $exam["ten_mon"],
                "ten_ky_thi" => (string) $exam["ten_ky_thi"],
                "nam_hoc" => (string) $exam["nam_hoc"],
            ],
            "nhom" => $detail_group,
            "so_hoc_sinh" => count($students),
            "hoc_sinh" => $students,
        ]);
        exit;
    } catch (PDOException $e) {
        error_log("Admin statistics detail query error: " . $e->getMessage());
        $respond_json(["success" => false, "message" => "Không thể tải danh sách học sinh lúc này."], 500);
        exit;
    }
}

try {
    $danh_sach_lop = $conn->query(
        "SELECT id, ten_lop, khoi_lop, nam_hoc
         FROM lop_hoc
         ORDER BY khoi_lop, ten_lop, id"
    )->fetchAll();
    $danh_sach_mon = $conn->query(
        "SELECT id, ten_mon
         FROM mon_hoc
         ORDER BY ten_mon, id"
    )->fetchAll();
    $danh_sach_ky_thi = $conn->query(
        "SELECT id, ten_ky_thi
         FROM ky_thi
         ORDER BY ngay_bat_dau DESC, id DESC"
    )->fetchAll();

    $exam_where = [];
    $exam_params = [];
    if ($lop_hoc_id !== null) {
        $exam_where[] = "k.lop_hoc_id = :exam_filter_lop_hoc_id";
        $exam_params["exam_filter_lop_hoc_id"] = $lop_hoc_id;
    }
    if ($mon_hoc_id !== null) {
        $exam_where[] = "d.mon_hoc_id = :exam_filter_mon_hoc_id";
        $exam_params["exam_filter_mon_hoc_id"] = $mon_hoc_id;
    }
    if ($ky_thi_id !== null) {
        $exam_where[] = "k.id = :exam_filter_ky_thi_id";
        $exam_params["exam_filter_ky_thi_id"] = $ky_thi_id;
    }
    if ($loi_bo_loc) {
        $exam_where[] = "1 = 0";
    }
    $stmt = $conn->prepare(
        "SELECT COUNT(DISTINCT k.id)
         FROM ky_thi k
         INNER JOIN de_thi d ON d.id = k.de_thi_id
         " . ($exam_where ? "WHERE " . implode(" AND ", $exam_where) : "")
    );
    $stmt->execute($exam_params);
    $thong_ke["so_ky_thi"] = (int) $stmt->fetchColumn();

    $stmt = $conn->prepare(
        "SELECT COUNT(DISTINCT CASE
                    WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                     AND bl.thoi_gian_nop IS NOT NULL
                    THEN bl.hoc_sinh_id
                END) AS so_hoc_sinh,
                COUNT(CASE
                    WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                     AND bl.thoi_gian_nop IS NOT NULL THEN 1
                END) AS so_bai_nop,
                COUNT(CASE
                    WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                     AND bl.thoi_gian_nop IS NOT NULL
                     AND bl.diem IS NOT NULL THEN 1
                END) AS so_bai_co_diem,
                AVG(CASE
                    WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                     AND bl.thoi_gian_nop IS NOT NULL
                     AND bl.diem IS NOT NULL THEN bl.diem
                END) AS diem_trung_binh
         " . $from_sql . "
         " . $where_sql
    );
    $stmt->execute($params);
    $thong_ke = array_merge($thong_ke, $stmt->fetch() ?: []);

    foreach (["so_hoc_sinh", "so_bai_nop", "so_bai_co_diem"] as $cot_so) {
        $thong_ke[$cot_so] = (int) $thong_ke[$cot_so];
    }

    $student_exam_sql = "
        SELECT bl.hoc_sinh_id, k.id AS ky_thi_id, MAX(bl.diem) AS diem_cao_nhat
        " . $from_sql . "
        " . ($where ? "WHERE " . implode(" AND ", array_merge(
            $where,
            [
                "bl.trang_thai IN ('da_nop', 'da_cham')",
                "bl.thoi_gian_nop IS NOT NULL",
                "bl.diem IS NOT NULL",
            ]
        )) : "WHERE bl.trang_thai IN ('da_nop', 'da_cham')
                  AND bl.thoi_gian_nop IS NOT NULL
                  AND bl.diem IS NOT NULL") . "
        GROUP BY bl.hoc_sinh_id, k.id
    ";
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS so_ket_qua_hoc_sinh,
                SUM(CASE WHEN diem_cao_nhat >= :nguong_dat THEN 1 ELSE 0 END) AS so_dat,
                SUM(CASE WHEN diem_cao_nhat < :nguong_chua_dat THEN 1 ELSE 0 END) AS so_chua_dat
         FROM (" . $student_exam_sql . ") AS ket_qua_hoc_sinh"
    );
    $stmt->execute([
        "nguong_dat" => $nguong_dat,
        "nguong_chua_dat" => $nguong_dat,
    ] + $params);
    $thong_ke = array_merge($thong_ke, $stmt->fetch() ?: []);
    foreach (["so_ket_qua_hoc_sinh", "so_dat", "so_chua_dat"] as $cot_so) {
        $thong_ke[$cot_so] = (int) $thong_ke[$cot_so];
    }
    if ($thong_ke["so_ket_qua_hoc_sinh"] > 0) {
        $ty_le_dat = $thong_ke["so_dat"] / $thong_ke["so_ket_qua_hoc_sinh"] * 100;
        $ty_le_chua_dat = $thong_ke["so_chua_dat"] / $thong_ke["so_ket_qua_hoc_sinh"] * 100;
    }

    $stmt = $conn->prepare(
        "SELECT CASE
                    WHEN bl.diem < 2 THEN 0
                    WHEN bl.diem < 4 THEN 1
                    WHEN bl.diem < 5 THEN 2
                    WHEN bl.diem < 7 THEN 3
                    WHEN bl.diem < 9 THEN 4
                    ELSE 5
                END AS nhom_diem,
                COUNT(*) AS so_luong
         " . $from_sql . "
         " . ($where ? "WHERE " . implode(" AND ", array_merge(
            $where,
            [
                "bl.trang_thai IN ('da_nop', 'da_cham')",
                "bl.thoi_gian_nop IS NOT NULL",
                "bl.diem IS NOT NULL",
            ]
        )) : "WHERE bl.trang_thai IN ('da_nop', 'da_cham')
                  AND bl.thoi_gian_nop IS NOT NULL
                  AND bl.diem IS NOT NULL") . "
         GROUP BY nhom_diem
         ORDER BY nhom_diem"
    );
    $stmt->execute($params);
    foreach ($stmt->fetchAll() as $row) {
        $phan_bo_diem[(int) $row["nhom_diem"]] = (int) $row["so_luong"];
    }

    $stmt = $conn->prepare(
        "SELECT m.id AS mon_hoc_id, m.ten_mon,
                COUNT(*) AS so_bai_co_diem, AVG(bl.diem) AS diem_trung_binh
         FROM bai_lam bl
         INNER JOIN ky_thi k ON k.id = bl.ky_thi_id
         INNER JOIN de_thi d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc m ON m.id = d.mon_hoc_id
         INNER JOIN lop_hoc l ON l.id = k.lop_hoc_id
         INNER JOIN nguoi_dung hs
             ON hs.id = bl.hoc_sinh_id
            AND hs.vai_tro = 'hocsinh'
            AND hs.lop_hoc_id = k.lop_hoc_id
         " . ($where ? "WHERE " . implode(" AND ", array_merge(
            $where,
            [
                "bl.trang_thai IN ('da_nop', 'da_cham')",
                "bl.thoi_gian_nop IS NOT NULL",
                "bl.diem IS NOT NULL",
            ]
        )) : "WHERE bl.trang_thai IN ('da_nop', 'da_cham')
                  AND bl.thoi_gian_nop IS NOT NULL
                  AND bl.diem IS NOT NULL") . "
         GROUP BY m.id, m.ten_mon
         ORDER BY m.ten_mon, m.id"
    );
    $stmt->execute($params);
    $ket_qua_theo_mon = $stmt->fetchAll();

    $stmt = $conn->prepare(
        "SELECT l.ten_lop, l.khoi_lop, l.nam_hoc,
                m.ten_mon, k.id AS ky_thi_id, k.ten_ky_thi,
                COUNT(DISTINCT CASE
                    WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                     AND bl.thoi_gian_nop IS NOT NULL THEN bl.hoc_sinh_id
                END) AS so_hoc_sinh,
                COUNT(CASE
                    WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                     AND bl.thoi_gian_nop IS NOT NULL THEN 1
                END) AS so_bai_nop,
                COUNT(CASE
                    WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                     AND bl.thoi_gian_nop IS NOT NULL
                     AND bl.diem IS NOT NULL THEN 1
                END) AS so_bai_co_diem,
                AVG(CASE
                    WHEN bl.trang_thai IN ('da_nop', 'da_cham')
                     AND bl.thoi_gian_nop IS NOT NULL
                     AND bl.diem IS NOT NULL THEN bl.diem
                END) AS diem_trung_binh,
                COUNT(DISTINCT CASE
                    WHEN kq.diem_cao_nhat >= :nguong_dat THEN hs.id
                END) AS so_dat,
                COUNT(DISTINCT hs.id) - COUNT(DISTINCT CASE
                    WHEN kq.diem_cao_nhat >= :nguong_dat_chua_dat THEN hs.id
                END) AS so_chua_dat
         FROM ky_thi k
         INNER JOIN de_thi d ON d.id = k.de_thi_id
         INNER JOIN mon_hoc m ON m.id = d.mon_hoc_id
         INNER JOIN lop_hoc l ON l.id = k.lop_hoc_id
         LEFT JOIN nguoi_dung hs
             ON hs.lop_hoc_id = l.id
            AND hs.vai_tro = 'hocsinh'
         LEFT JOIN bai_lam bl
             ON bl.ky_thi_id = k.id
            AND bl.hoc_sinh_id = hs.id
         LEFT JOIN (
             SELECT ky_thi_id, hoc_sinh_id, MAX(diem) AS diem_cao_nhat
             FROM bai_lam
             WHERE trang_thai IN ('da_nop', 'da_cham')
               AND thoi_gian_nop IS NOT NULL
               AND diem IS NOT NULL
             GROUP BY ky_thi_id, hoc_sinh_id
         ) AS kq ON kq.ky_thi_id = k.id AND kq.hoc_sinh_id = hs.id
         " . $where_sql . "
         GROUP BY l.id, l.ten_lop, l.khoi_lop, l.nam_hoc,
                  m.id, m.ten_mon, k.id, k.ten_ky_thi
         ORDER BY l.khoi_lop, l.ten_lop, m.ten_mon, k.ten_ky_thi"
    );
    $stmt->execute([
        "nguong_dat" => $nguong_dat,
        "nguong_dat_chua_dat" => $nguong_dat,
    ] + $params);
    $bang_theo_nhom = $stmt->fetchAll();

    if ($export_csv && !$loi_bo_loc) {
        $safe_csv_value = static function ($value): string {
            $value = (string) ($value ?? "");
            return preg_match('/\A[\s]*[=+\-@]/u', $value) === 1 ? "'" . $value : $value;
        };
        $output = fopen("php://output", "wb");
        if ($output === false) {
            throw new RuntimeException("Không thể mở luồng xuất CSV.");
        }
        header("Content-Type: text/csv; charset=UTF-8");
        header("Content-Disposition: attachment; filename=\"bao-cao-thong-ke.csv\"");
        header("X-Content-Type-Options: nosniff");
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, [
            "Lớp học",
            "Khối",
            "Năm học",
            "Môn học",
            "Kỳ thi",
            "Số học sinh đã nộp",
            "Số bài đã nộp",
            "Số bài đã chấm",
            "Điểm trung bình",
            "Kết quả học sinh đạt",
            "Kết quả học sinh chưa đạt",
        ], ",", '"', "");
        foreach ($bang_theo_nhom as $row) {
            fputcsv($output, [
                $safe_csv_value($row["ten_lop"]),
                $safe_csv_value($row["khoi_lop"]),
                $safe_csv_value($row["nam_hoc"]),
                $safe_csv_value($row["ten_mon"]),
                $safe_csv_value($row["ten_ky_thi"]),
                (int) $row["so_hoc_sinh"],
                (int) $row["so_bai_nop"],
                (int) $row["so_bai_co_diem"],
                $row["diem_trung_binh"] === null ? "" : (string) $row["diem_trung_binh"],
                (int) $row["so_dat"],
                (int) $row["so_chua_dat"],
            ], ",", '"', "");
        }
        fclose($output);
        exit;
    }

    if ($export_xlsx && !$loi_bo_loc) {
        // Xua hoan toan buffer: 2 byte CRLF lac abat tu file cau hinh lam hong file zip
        // (dau file khong con la "PK\x03\x04" va offset thu muc trung tam lech 2 byte).
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        ini_set("display_errors", "0");
        require_once __DIR__ . "/../include/xuat_excel.php";

        $tim_dong_loc = static function (?int $id, array $danh_sach): ?array {
            if ($id === null) {
                return null;
            }
            foreach ($danh_sach as $dong) {
                if ((int) $dong["id"] === $id) {
                    return $dong;
                }
            }
            return null;
        };

        $lop_chon = $tim_dong_loc($lop_hoc_id, $danh_sach_lop);
        $mon_chon = $tim_dong_loc($mon_hoc_id, $danh_sach_mon);
        $ky_thi_chon = $tim_dong_loc($ky_thi_id, $danh_sach_ky_thi);
        $ten_bo_loc_lop = $lop_hoc_id === null
            ? "Tất cả lớp"
            : ($lop_chon === null
                ? "Không xác định (id " . $lop_hoc_id . ")"
                : $lop_chon["ten_lop"] . " · Khối " . $lop_chon["khoi_lop"] . " · " . $lop_chon["nam_hoc"]);
        $ten_bo_loc_mon = $mon_hoc_id === null
            ? "Tất cả môn"
            : ($mon_chon === null ? "Không xác định (id " . $mon_hoc_id . ")" : $mon_chon["ten_mon"]);
        $ten_bo_loc_ky_thi = $ky_thi_id === null
            ? "Tất cả kỳ thi"
            : ($ky_thi_chon === null ? "Không xác định (id " . $ky_thi_id . ")" : $ky_thi_chon["ten_ky_thi"]);

        $so_bai_phan_bo = array_sum($phan_bo_diem);
        $ty_le_cac_nhom = static function (int $so_luong) use ($so_bai_phan_bo): ?float {
            return $so_bai_phan_bo > 0 ? $so_luong / $so_bai_phan_bo * 100 : null;
        };

        $dong_theo_nhom = [];
        foreach ($bang_theo_nhom as $row) {
            $dong_theo_nhom[] = [
                $row["ten_lop"],
                $row["khoi_lop"],
                $row["nam_hoc"],
                $row["ten_mon"],
                $row["ten_ky_thi"],
                ["g" => (int) $row["so_hoc_sinh"], "k" => "so_nguyen"],
                ["g" => (int) $row["so_bai_nop"], "k" => "so_nguyen"],
                ["g" => (int) $row["so_bai_co_diem"], "k" => "so_nguyen"],
                [
                    "g" => $row["diem_trung_binh"] === null ? null : (float) $row["diem_trung_binh"],
                    "k" => "so_thap_phan"
                ],
                ["g" => (int) $row["so_dat"], "k" => "so_nguyen"],
                ["g" => (int) $row["so_chua_dat"], "k" => "so_nguyen"],
            ];
        }

        $dong_phan_bo = [];
        foreach ($nhan_nhom_diem as $index => $nhan) {
            $dong_phan_bo[] = [
                $nhan,
                ["g" => (int) $phan_bo_diem[$index], "k" => "so_nguyen"],
                ["g" => $ty_le_cac_nhom((int) $phan_bo_diem[$index]), "k" => "phan_tram"],
            ];
        }
        $dong_phan_bo[] = [
            ["g" => "Tổng cộng", "k" => "nhan"],
            ["g" => (int) $so_bai_phan_bo, "k" => "so_nguyen"],
            ["g" => $so_bai_phan_bo > 0 ? 100 : null, "k" => "phan_tram"],
        ];

        $dong_theo_mon = [];
        foreach ($ket_qua_theo_mon as $row) {
            $dong_theo_mon[] = [
                $row["ten_mon"],
                ["g" => (int) $row["so_bai_co_diem"], "k" => "so_nguyen"],
                [
                    "g" => $row["diem_trung_binh"] === null ? null : (float) $row["diem_trung_binh"],
                    "k" => "so_thap_phan"
                ],
            ];
        }

        $cac_sheet = [
            [
                "ten" => "Tổng hợp",
                "tieude_trang" => "Báo cáo thống kê kết quả thi",
                "do_rong_cot" => [38, 30],
                "dong" => [
                    [["g" => "Chỉ tiêu", "k" => "cot"], ["g" => "Giá trị", "k" => "cot"]],
                    ["Bộ lọc: Lớp học", $ten_bo_loc_lop],
                    ["Bộ lọc: Môn học", $ten_bo_loc_mon],
                    ["Bộ lọc: Kỳ thi", $ten_bo_loc_ky_thi],
                    ["Ngưỡng điểm đạt", ["g" => (float) $nguong_dat, "k" => "so_thap_phan"]],
                    ["Ngày lập báo cáo", ["g" => date("Y-m-d H:i:s"), "k" => "ngay_gio"]],
                    null,
                    ["Tổng số kỳ thi", ["g" => (int) $thong_ke["so_ky_thi"], "k" => "so_nguyen"]],
                    ["Học sinh đã nộp bài", ["g" => (int) $thong_ke["so_hoc_sinh"], "k" => "so_nguyen"]],
                    ["Bài thi đã nộp", ["g" => (int) $thong_ke["so_bai_nop"], "k" => "so_nguyen"]],
                    ["Bài đã chấm có điểm", ["g" => (int) $thong_ke["so_bai_co_diem"], "k" => "so_nguyen"]],
                    ["Điểm trung bình", [
                        "g" => $thong_ke["diem_trung_binh"] === null ? null : (float) $thong_ke["diem_trung_binh"],
                        "k" => "so_thap_phan"
                    ]],
                    null,
                    ["Kết quả học sinh đã chấm (theo cặp học sinh – kỳ thi)", [
                        "g" => (int) $thong_ke["so_ket_qua_hoc_sinh"], "k" => "so_nguyen"
                    ]],
                    ["Số kết quả học sinh đạt", ["g" => (int) $thong_ke["so_dat"], "k" => "so_nguyen"]],
                    ["Số kết quả học sinh chưa đạt", ["g" => (int) $thong_ke["so_chua_dat"], "k" => "so_nguyen"]],
                    ["Tỷ lệ học sinh đạt", ["g" => $ty_le_dat, "k" => "phan_tram"]],
                    ["Tỷ lệ học sinh chưa đạt", ["g" => $ty_le_chua_dat, "k" => "phan_tram"]],
                    null,
                    ["Ghi chú", "Tỷ lệ đạt tính trên từng cặp học sinh – kỳ thi đã chấm, dùng điểm cao nhất;"
                        . " điểm trung bình và phân bố điểm tính trên các bài đã nộp có điểm."],
                ],
            ],
            [
                "ten" => "Theo lớp – môn – kỳ thi",
                "tieude_trang" => "Kết quả theo lớp, môn học và kỳ thi",
                "do_rong_cot" => [16, 8, 14, 20, 34, 20, 16, 16, 14, 20, 22],
                "dong_loc" => 2,
                "dong" => array_merge(
                    [[
                        ["g" => "Lớp học", "k" => "cot"],
                        ["g" => "Khối", "k" => "cot"],
                        ["g" => "Năm học", "k" => "cot"],
                        ["g" => "Môn học", "k" => "cot"],
                        ["g" => "Kỳ thi", "k" => "cot"],
                        ["g" => "Số học sinh đã nộp", "k" => "cot"],
                        ["g" => "Số bài đã nộp", "k" => "cot"],
                        ["g" => "Số bài đã chấm", "k" => "cot"],
                        ["g" => "Điểm trung bình", "k" => "cot"],
                        ["g" => "Kết quả học sinh đạt", "k" => "cot"],
                        ["g" => "Kết quả học sinh chưa đạt", "k" => "cot"],
                    ]],
                    $dong_theo_nhom
                ),
            ],
            [
                "ten" => "Phân bố điểm",
                "tieude_trang" => "Phân bố điểm thi",
                "do_rong_cot" => [24, 14, 16],
                "dong" => array_merge(
                    [[
                        ["g" => "Khoảng điểm", "k" => "cot"],
                        ["g" => "Số bài", "k" => "cot"],
                        ["g" => "Tỷ lệ số bài", "k" => "cot"],
                    ]],
                    $dong_phan_bo
                ),
            ],
            [
                "ten" => "Theo môn",
                "tieude_trang" => "Điểm trung bình theo môn học",
                "do_rong_cot" => [28, 20, 20],
                "dong" => array_merge(
                    [[
                        ["g" => "Môn học", "k" => "cot"],
                        ["g" => "Số bài đã chấm", "k" => "cot"],
                        ["g" => "Điểm trung bình", "k" => "cot"],
                    ]],
                    $dong_theo_mon
                ),
            ],
        ];

        $duong_dan_tam = tempnam(sys_get_temp_dir(), "baocao-thong-ke-xlsx");
        if ($duong_dan_tam === false) {
            throw new RuntimeException("Khong the tao file tam de xuat Excel.");
        }
        $thong_tin_file = tao_bang_tinh_xlsx($cac_sheet, $duong_dan_tam);

        header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
        header("Content-Disposition: attachment; filename=\"bao-cao-thong-ke.xlsx\"");
        header("X-Content-Type-Options: nosniff");
        header("Content-Length: " . (int) $thong_tin_file["kich_thuoc"]);

        readfile($duong_dan_tam);
        unlink($duong_dan_tam);
        exit;
    }
} catch (PDOException | RuntimeException $e) {
    error_log("Admin statistics report error: " . $e->getMessage());
    $loi_tai_du_lieu = true;
    $danh_sach_lop = [];
    $danh_sach_mon = [];
    $danh_sach_ky_thi = [];
    $bang_theo_nhom = [];
    $ket_qua_theo_mon = [];
    $phan_bo_diem = array_fill(0, 6, 0);
    $thong_ke = [
        "so_hoc_sinh" => 0,
        "so_ky_thi" => 0,
        "so_bai_nop" => 0,
        "so_bai_co_diem" => 0,
        "diem_trung_binh" => null,
        "so_ket_qua_hoc_sinh" => 0,
        "so_dat" => 0,
        "so_chua_dat" => 0,
    ];
    $ty_le_dat = null;
    $ty_le_chua_dat = null;
}

$chart_json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$chart_phan_bo = json_encode([
    "labels" => $nhan_nhom_diem,
    "values" => $phan_bo_diem,
], $chart_json_flags);
$chart_mon_hoc = json_encode([
    "labels" => array_column($ket_qua_theo_mon, "ten_mon"),
    "averages" => array_map(
        static fn(array $row): float => (float) $row["diem_trung_binh"],
        $ket_qua_theo_mon
    ),
    "counts" => array_map(
        static fn(array $row): int => (int) $row["so_bai_co_diem"],
        $ket_qua_theo_mon
    ),
], $chart_json_flags);
if ($chart_phan_bo === false || $chart_mon_hoc === false) {
    error_log("Admin statistics report JSON encoding error.");
    $chart_phan_bo = '{"labels":[],"values":[]}';
    $chart_mon_hoc = '{"labels":[],"averages":[],"counts":[]}';
    $loi_tai_du_lieu = true;
}

$trang_hien_tai = "thong_ke.php";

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
    <title>Thống kê &amp; Báo cáo | Hệ thống thi trắc nghiệm trực tuyến THPT</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="../tai_nguyen/css/giao_dien.css">
    <style>
        body { min-height: 100vh; background: #f4f7fc; }
        .admin-nav-bar { display: flex; align-items: center; gap: 4px; overflow-x: auto; white-space: nowrap; padding: 4px 0; }
        .admin-nav-link { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 8px; color: #4b6282; font-size: 12px; font-weight: 600; text-decoration: none; transition: all .15s ease; }
        .admin-nav-link:hover { background: #edf4fe; color: #0878f9; }
        .admin-nav-link.active { background: #e1effe; color: #0878f9; font-weight: 700; }
        .filter-card, .report-card { border: 1px solid #e7edf6; border-radius: 12px; background: #fff; box-shadow: 0 3px 12px rgba(22,53,98,.04); }
        .filter-card { padding: 18px; margin-bottom: 20px; }
        .report-card { height: 100%; padding: 18px; }
        .stat-label { display: block; color: #687b9d; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .stat-value { display: block; margin-top: 5px; color: #102858; font-size: 24px; font-weight: 800; }
        .stat-note { display: block; margin-top: 5px; color: #71819a; font-size: 11px; }
        .chart-wrap { position: relative; min-height: 300px; }
        .table-custom-card { border: 1px solid #e7edf6; border-radius: 12px; background: #fff; box-shadow: 0 4px 14px rgba(22,53,98,.04); overflow: hidden; }
    </style>
</head>
<body>
    <header class="site-header">
        <nav class="navbar container page-container" aria-label="Điều hướng quản trị">
            <a class="navbar-brand brand-lockup" href="index.php">
                <svg class="brand-mark" viewBox="0 0 64 64" aria-hidden="true">
                    <path d="M8 25c9-4 17-2 24 4v25c-7-6-15-8-24-4V25Zm48 0c-9-4-17-2-24 4v25c7-6 15-8 24-4V25Z" fill="none" stroke="currentColor" stroke-width="3.4" stroke-linejoin="round"/>
                    <path d="m17 24 15-9 15 9-15 9-15-9Z" fill="currentColor"/>
                    <path d="M27 35v-9m10 9v-9m-5-11V7m0 0 16 7-16 7" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span class="brand-copy"><strong>HỆ THỐNG<br>THI TRẮC NGHIỆM TRỰC TUYẾN</strong><small>KHU VỰC QUẢN TRỊ</small></span>
            </a>
            <div class="ms-auto d-flex align-items-center gap-2">
                <span class="d-none d-md-inline-block text-secondary small me-2"><i class="bi bi-person-circle me-1" aria-hidden="true"></i>Admin: <strong><?= $escape($ho_ten_admin) ?></strong></span>
                <a class="btn btn-outline-primary btn-sm" href="index.php"><i class="bi bi-grid-fill me-1" aria-hidden="true"></i>Bảng điều khiển</a>
                <a class="btn btn-outline-danger btn-sm" href="../dang_xuat.php"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Đăng xuất</a>
            </div>
        </nav>
    </header>
    <div class="bg-white border-bottom shadow-sm">
        <div class="container page-container">
            <nav class="admin-nav-bar" aria-label="Menu chức năng quản trị">
                <a class="admin-nav-link" href="index.php"><i class="bi bi-speedometer2" aria-hidden="true"></i>Tổng quan</a>
                <a class="admin-nav-link" href="duyet_giao_vien.php"><i class="bi bi-person-check-fill" aria-hidden="true"></i>Duyệt giáo viên</a>
                <a class="admin-nav-link" href="quan_ly_hoc_sinh.php"><i class="bi bi-people-fill" aria-hidden="true"></i>Học sinh</a>
                <a class="admin-nav-link" href="quan_ly_giao_vien.php"><i class="bi bi-person-badge-fill" aria-hidden="true"></i>Giáo viên</a>
                <a class="admin-nav-link" href="quan_ly_lop_hoc.php"><i class="bi bi-diagram-3-fill" aria-hidden="true"></i>Lớp học</a>
                <a class="admin-nav-link" href="quan_ly_mon_hoc.php"><i class="bi bi-book-half" aria-hidden="true"></i>Môn học</a>
                <a class="admin-nav-link" href="quan_ly_ky_thi.php"><i class="bi bi-journal-check" aria-hidden="true"></i>Kỳ thi</a>
                <a class="admin-nav-link" href="quan_ly_ket_qua.php"><i class="bi bi-award-fill" aria-hidden="true"></i>Kết quả thi</a>
                <a class="admin-nav-link active" href="thong_ke.php" aria-current="page"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i>Báo cáo</a>
                <a class="admin-nav-link" href="quan_ly_tin_tuc.php"><i class="bi bi-newspaper" aria-hidden="true"></i>Tin tức</a>
                <a class="admin-nav-link" href="quan_ly_lien_he.php"><i class="bi bi-headset" aria-hidden="true"></i>Liên hệ</a>
            </nav>
        </div>
    </div>

    <main class="container page-container py-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3">
            <div>
                <nav aria-label="breadcrumb"><ol class="breadcrumb small mb-1"><li class="breadcrumb-item"><a href="index.php">Bảng điều khiển</a></li><li class="breadcrumb-item active" aria-current="page">Thống kê &amp; Báo cáo</li></ol></nav>
                <h1 class="h5 fw-bold text-navy mb-1"><i class="bi bi-graph-up-arrow me-2 text-primary" aria-hidden="true"></i>THỐNG KÊ &amp; BÁO CÁO</h1>
                <p class="text-secondary small mb-0">Số liệu lấy trực tiếp từ bài làm, kỳ thi, lớp học và môn học trong hệ thống.</p>
            </div>
        </div>

        <?php if ($loi_tai_du_lieu): ?>
            <div class="alert alert-danger small shadow-sm" role="alert">Không thể tải báo cáo lúc này. Vui lòng thử lại sau.</div>
        <?php endif; ?>
        <?php if ($loi_bo_loc): ?>
            <div class="alert alert-warning small" role="alert">Bộ lọc không hợp lệ. Vui lòng chọn lớp, môn học và kỳ thi từ danh sách.</div>
        <?php endif; ?>

        <section class="filter-card" aria-label="Lọc báo cáo">
            <form method="GET" action="thong_ke.php" class="row g-2 align-items-end">
                <div class="col-12 col-md-3">
                    <label for="lop_hoc_id" class="form-label small fw-semibold text-secondary mb-1">Lớp học</label>
                    <select class="form-select form-select-sm" name="lop_hoc_id" id="lop_hoc_id">
                        <option value="">Tất cả lớp</option>
                        <?php foreach ($danh_sach_lop as $lop): ?>
                            <option value="<?= (int) $lop["id"] ?>" <?= $lop_hoc_id === (int) $lop["id"] ? "selected" : "" ?>><?= $escape($lop["ten_lop"]) ?> · Khối <?= $escape($lop["khoi_lop"]) ?> · <?= $escape($lop["nam_hoc"]) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label for="mon_hoc_id" class="form-label small fw-semibold text-secondary mb-1">Môn học</label>
                    <select class="form-select form-select-sm" name="mon_hoc_id" id="mon_hoc_id">
                        <option value="">Tất cả môn</option>
                        <?php foreach ($danh_sach_mon as $mon): ?>
                            <option value="<?= (int) $mon["id"] ?>" <?= $mon_hoc_id === (int) $mon["id"] ? "selected" : "" ?>><?= $escape($mon["ten_mon"]) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label for="ky_thi_id" class="form-label small fw-semibold text-secondary mb-1">Kỳ thi</label>
                    <select class="form-select form-select-sm" name="ky_thi_id" id="ky_thi_id">
                        <option value="">Tất cả kỳ thi</option>
                        <?php foreach ($danh_sach_ky_thi as $ky_thi): ?>
                            <option value="<?= (int) $ky_thi["id"] ?>" <?= $ky_thi_id === (int) $ky_thi["id"] ? "selected" : "" ?>><?= $escape($ky_thi["ten_ky_thi"]) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 col-md-3 d-flex flex-wrap gap-2">
                    <button class="btn btn-primary btn-sm flex-grow-1" type="submit"><i class="bi bi-funnel-fill me-1" aria-hidden="true"></i>Lọc</button>
                    <button class="btn btn-outline-success btn-sm flex-grow-1 text-nowrap" type="submit" name="export" value="csv" <?= $loi_tai_du_lieu || $loi_bo_loc ? "disabled" : "" ?>><i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i>CSV</button>
                    <button class="btn btn-outline-primary btn-sm flex-grow-1 text-nowrap" type="submit" name="export" value="xlsx" <?= $loi_tai_du_lieu || $loi_bo_loc ? "disabled" : "" ?>><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Excel</button>
                    <?php if ($lop_hoc_id !== null || $mon_hoc_id !== null || $ky_thi_id !== null): ?>
                        <a href="thong_ke.php" class="btn btn-outline-secondary btn-sm" title="Xóa bộ lọc" aria-label="Xóa bộ lọc"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <?php if (!$loi_tai_du_lieu): ?>
            <section class="row g-3 mb-4" aria-label="Chỉ số báo cáo">
                <div class="col-12 col-sm-6 col-xl-3"><article class="report-card"><span class="stat-label">Học sinh đã nộp bài</span><strong class="stat-value"><?= number_format($thong_ke["so_hoc_sinh"], 0, ",", ".") ?></strong><span class="stat-note">Số học sinh khác nhau trong bộ lọc</span></article></div>
                <div class="col-12 col-sm-6 col-xl-3"><article class="report-card"><span class="stat-label">Tổng số kỳ thi</span><strong class="stat-value"><?= number_format($thong_ke["so_ky_thi"], 0, ",", ".") ?></strong><span class="stat-note">Số kỳ thi thực tế theo bộ lọc</span></article></div>
                <div class="col-12 col-sm-6 col-xl-3"><article class="report-card"><span class="stat-label">Bài thi đã nộp</span><strong class="stat-value"><?= number_format($thong_ke["so_bai_nop"], 0, ",", ".") ?></strong><span class="stat-note">Có trạng thái đã nộp/đã chấm và thời gian nộp</span></article></div>
                <div class="col-12 col-sm-6 col-xl-3"><article class="report-card"><span class="stat-label">Điểm trung bình</span><strong class="stat-value"><?= $thong_ke["diem_trung_binh"] === null ? "—" : number_format((float) $thong_ke["diem_trung_binh"], 2, ",", ".") ?></strong><span class="stat-note">Trên <?= number_format($thong_ke["so_bai_co_diem"], 0, ",", ".") ?> bài đã nộp có điểm</span></article></div>
            </section>

            <section class="row g-3 mb-4" aria-label="Tỷ lệ kết quả học sinh">
                <div class="col-12 col-lg-6"><article class="report-card"><div class="d-flex justify-content-between align-items-start gap-3"><div><span class="stat-label">Đạt từ <?= number_format($nguong_dat, 1, ",", ".") ?> điểm</span><strong class="stat-value text-success"><?= $ty_le_dat === null ? "—" : number_format($ty_le_dat, 1, ",", ".") . "%" ?></strong><span class="stat-note"><?= number_format($thong_ke["so_dat"], 0, ",", ".") ?> kết quả học sinh đạt</span></div><i class="bi bi-check-circle-fill fs-2 text-success" aria-hidden="true"></i></div></article></div>
                <div class="col-12 col-lg-6"><article class="report-card"><div class="d-flex justify-content-between align-items-start gap-3"><div><span class="stat-label">Chưa đạt dưới <?= number_format($nguong_dat, 1, ",", ".") ?> điểm</span><strong class="stat-value text-danger"><?= $ty_le_chua_dat === null ? "—" : number_format($ty_le_chua_dat, 1, ",", ".") . "%" ?></strong><span class="stat-note"><?= number_format($thong_ke["so_chua_dat"], 0, ",", ".") ?> kết quả học sinh chưa đạt</span></div><i class="bi bi-exclamation-circle-fill fs-2 text-danger" aria-hidden="true"></i></div></article></div>
                <div class="col-12"><p class="small text-secondary mb-0">Tỷ lệ đạt/chưa đạt tính trên từng cặp học sinh–kỳ thi đã chấm; nếu một học sinh có nhiều lần làm cùng kỳ thi, sử dụng điểm cao nhất. Điểm trung bình và biểu đồ phân bố tính trên các bài đã nộp có điểm.</p></div>
            </section>

            <section class="row g-3 mb-4" aria-label="Biểu đồ kết quả">
                <div class="col-12 col-xl-6">
                    <article class="report-card">
                        <h2 class="h6 fw-bold text-navy mb-3">PHÂN BỐ ĐIỂM THI</h2>
                        <?php if ($thong_ke["so_bai_co_diem"] === 0): ?>
                            <div class="text-center text-secondary py-5"><i class="bi bi-bar-chart fs-2 d-block mb-2" aria-hidden="true"></i>Chưa có điểm thi phù hợp với bộ lọc.</div>
                        <?php else: ?>
                            <div class="chart-wrap"><canvas id="chartPhanBoDiem" role="img" aria-label="Biểu đồ phân bố điểm thi"></canvas></div>
                        <?php endif; ?>
                    </article>
                </div>
                <div class="col-12 col-xl-6">
                    <article class="report-card">
                        <h2 class="h6 fw-bold text-navy mb-3">ĐIỂM TRUNG BÌNH THEO MÔN</h2>
                        <?php if (!$ket_qua_theo_mon): ?>
                            <div class="text-center text-secondary py-5"><i class="bi bi-bar-chart fs-2 d-block mb-2" aria-hidden="true"></i>Chưa có kết quả đã chấm phù hợp với bộ lọc.</div>
                        <?php else: ?>
                            <div class="chart-wrap"><canvas id="chartKetQuaMon" role="img" aria-label="Biểu đồ điểm trung bình theo môn học"></canvas></div>
                            <p class="small text-secondary mt-2 mb-0">Chú giải khi rê chuột hiển thị số bài đã chấm của từng môn.</p>
                        <?php endif; ?>
                    </article>
                </div>
            </section>

            <section class="table-custom-card" aria-labelledby="reportTableHeading">
                <div class="d-flex flex-wrap align-items-center justify-content-between p-3 border-bottom bg-light">
                    <h2 id="reportTableHeading" class="h6 fw-bold mb-0 text-navy"><i class="bi bi-table me-1 text-primary" aria-hidden="true"></i>KẾT QUẢ THEO LỚP, MÔN VÀ KỲ THI</h2>
                    <small class="text-secondary"><?= number_format(count($bang_theo_nhom), 0, ",", ".") ?> nhóm dữ liệu</small>
                </div>
                <?php if (!$bang_theo_nhom): ?>
                    <div class="text-center py-5 text-secondary"><i class="bi bi-clipboard-x fs-1 d-block text-primary opacity-50 mb-2" aria-hidden="true"></i>Chưa có bài làm phù hợp với bộ lọc.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small text-secondary"><tr><th>Lớp học</th><th>Môn học</th><th>Kỳ thi</th><th class="text-end">Học sinh nộp</th><th class="text-end">Bài đã nộp</th><th class="text-end">Điểm TB</th><th class="text-end">Đạt</th><th class="text-end">Chưa đạt</th></tr></thead>
                            <tbody>
                                <?php foreach ($bang_theo_nhom as $row): ?>
                                    <tr>
                                        <td><strong><?= $escape($row["ten_lop"]) ?></strong><small class="d-block text-secondary">Khối <?= $escape($row["khoi_lop"]) ?> · <?= $escape($row["nam_hoc"]) ?></small></td>
                                        <td><?= $escape($row["ten_mon"]) ?></td>
                                        <td><?= $escape($row["ten_ky_thi"]) ?></td>
                                        <td class="text-end"><?= number_format((int) $row["so_hoc_sinh"], 0, ",", ".") ?></td>
                                        <td class="text-end"><?= number_format((int) $row["so_bai_nop"], 0, ",", ".") ?><small class="d-block text-secondary"><?= number_format((int) $row["so_bai_co_diem"], 0, ",", ".") ?> đã chấm</small></td>
                                        <td class="text-end fw-semibold"><?= $row["diem_trung_binh"] === null ? "—" : number_format((float) $row["diem_trung_binh"], 2, ",", ".") ?></td>
                                        <td class="text-end">
                                            <button type="button" class="btn btn-link p-0 text-success fw-semibold text-decoration-none"
                                                    data-bs-toggle="modal" data-bs-target="#modalDanhSachKetQua"
                                                    data-ky-thi-id="<?= (int) $row["ky_thi_id"] ?>" data-nhom="dat"
                                                    aria-label="Xem danh sách học sinh đạt">
                                                <?= number_format((int) $row["so_dat"], 0, ",", ".") ?>
                                            </button>
                                        </td>
                                        <td class="text-end">
                                            <button type="button" class="btn btn-link p-0 text-danger fw-semibold text-decoration-none"
                                                    data-bs-toggle="modal" data-bs-target="#modalDanhSachKetQua"
                                                    data-ky-thi-id="<?= (int) $row["ky_thi_id"] ?>" data-nhom="chua_dat"
                                                    aria-label="Xem danh sách học sinh chưa đạt">
                                                <?= number_format((int) $row["so_chua_dat"], 0, ",", ".") ?>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
            <div class="modal fade" id="modalDanhSachKetQua" tabindex="-1" aria-labelledby="modalDanhSachKetQuaTitle" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header bg-light">
                            <h2 class="modal-title h6 fw-bold mb-0 text-navy" id="modalDanhSachKetQuaTitle">DANH SÁCH HỌC SINH</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button>
                        </div>
                        <div class="modal-body">
                            <dl class="row small mb-3">
                                <dt class="col-sm-3">Lớp</dt><dd class="col-sm-9 mb-1" id="chiTietTenLop">—</dd>
                                <dt class="col-sm-3">Môn học</dt><dd class="col-sm-9 mb-1" id="chiTietTenMon">—</dd>
                                <dt class="col-sm-3">Kỳ thi</dt><dd class="col-sm-9 mb-1" id="chiTietTenKyThi">—</dd>
                                <dt class="col-sm-3">Năm học</dt><dd class="col-sm-9 mb-0" id="chiTietNamHoc">—</dd>
                            </dl>
                            <div class="d-flex flex-column flex-sm-row justify-content-between gap-2 mb-3">
                                <div class="btn-group btn-group-sm" role="group" aria-label="Chọn nhóm kết quả">
                                    <button type="button" class="btn btn-outline-success" data-nhom="dat" aria-pressed="false">Đạt</button>
                                    <button type="button" class="btn btn-outline-danger" data-nhom="chua_dat" aria-pressed="false">Chưa đạt</button>
                                </div>
                                <div class="flex-grow-1" style="max-width: 360px;">
                                    <label class="visually-hidden" for="timHocSinhKetQua">Tìm học sinh</label>
                                    <input type="search" class="form-control form-control-sm" id="timHocSinhKetQua"
                                           maxlength="100" placeholder="Tìm theo họ tên hoặc tên đăng nhập">
                                </div>
                            </div>
                            <div id="loiDanhSachKetQua" class="alert alert-danger small d-none" role="alert"></div>
                            <div class="table-responsive">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr><th class="text-end">STT</th><th>Họ tên</th><th>Tên đăng nhập</th><th class="text-end">Điểm</th><th>Trạng thái</th></tr>
                                    </thead>
                                    <tbody id="danhSachHocSinhKetQua">
                                        <tr><td colspan="5" class="text-center text-secondary py-4">Đang tải danh sách...</td></tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <div class="modal-footer bg-light justify-content-between">
                            <span class="small text-secondary" aria-live="polite">Số học sinh: <strong id="soHocSinhKetQua">0</strong></span>
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Đóng</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </main>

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
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (() => {
            const modal = document.getElementById("modalDanhSachKetQua");
            if (!modal) {
                return;
            }

            const tbody = document.getElementById("danhSachHocSinhKetQua");
            const count = document.getElementById("soHocSinhKetQua");
            const errorBox = document.getElementById("loiDanhSachKetQua");
            const searchInput = document.getElementById("timHocSinhKetQua");
            const detailTitle = document.getElementById("modalDanhSachKetQuaTitle");
            const groupButtons = modal.querySelectorAll(".btn-group [data-nhom]");
            let examId = null;
            let group = "dat";
            let searchTimer = null;
            let requestNumber = 0;

            const showTableMessage = (message) => {
                tbody.replaceChildren();
                const row = document.createElement("tr");
                const cell = document.createElement("td");
                cell.colSpan = 5;
                cell.className = "text-center text-secondary py-4";
                cell.textContent = message;
                row.appendChild(cell);
                tbody.appendChild(row);
            };

            const updateGroupButtons = () => {
                groupButtons.forEach((button) => {
                    const active = button.dataset.nhom === group;
                    const successGroup = button.dataset.nhom === "dat";
                    button.classList.toggle("btn-success", active && successGroup);
                    button.classList.toggle("btn-outline-success", !active && successGroup);
                    button.classList.toggle("btn-danger", active && !successGroup);
                    button.classList.toggle("btn-outline-danger", !active && !successGroup);
                    button.setAttribute("aria-pressed", active ? "true" : "false");
                });
            };

            const renderStudents = (students) => {
                tbody.replaceChildren();
                if (students.length === 0) {
                    showTableMessage("Không có học sinh phù hợp.");
                    return;
                }

                students.forEach((student, index) => {
                    const row = document.createElement("tr");
                    const values = [
                        { value: String(index + 1), className: "text-end text-secondary" },
                        { value: student.ho_ten },
                        { value: student.ten_dang_nhap, className: "text-secondary" },
                        {
                            value: student.diem === null
                                ? "—"
                                : Number(student.diem).toLocaleString("vi-VN", {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2
                                }),
                            className: "text-end fw-semibold"
                        },
                        { value: student.trang_thai }
                    ];
                    values.forEach((item, valueIndex) => {
                        const cell = document.createElement("td");
                        cell.textContent = item.value;
                        if (item.className) {
                            cell.className = item.className;
                        }
                        if (valueIndex === 4) {
                            const badge = document.createElement("span");
                            badge.className = student.trang_thai === "Đạt"
                                ? "badge text-bg-success"
                                : student.trang_thai === "Không đạt"
                                    ? "badge text-bg-danger"
                                    : student.trang_thai === "Chưa tham gia"
                                        ? "badge text-bg-secondary"
                                        : "text-secondary";
                            badge.textContent = student.trang_thai;
                            cell.replaceChildren(badge);
                        }
                        row.appendChild(cell);
                    });
                    tbody.appendChild(row);
                });
            };

            const loadStudents = async () => {
                if (!examId) {
                    return;
                }
                const thisRequest = ++requestNumber;
                errorBox.classList.add("d-none");
                errorBox.textContent = "";
                count.textContent = "0";
                showTableMessage("Đang tải danh sách...");

                const query = new URLSearchParams({
                    detail: "students",
                    ky_thi_id: examId,
                    nhom: group,
                    tu_khoa: searchInput.value.trim()
                });
                try {
                    const response = await fetch(window.location.pathname + "?" + query.toString(), {
                        headers: { "Accept": "application/json" },
                        credentials: "same-origin"
                    });
                    let result;
                    try {
                        result = await response.json();
                    } catch (error) {
                        throw new Error("Máy chủ trả về dữ liệu không hợp lệ.");
                    }
                    if (!response.ok || !result.success) {
                        throw new Error(result.message || "Không thể tải danh sách học sinh.");
                    }
                    if (thisRequest !== requestNumber) {
                        return;
                    }

                    document.getElementById("chiTietTenLop").textContent = result.exam.ten_lop;
                    document.getElementById("chiTietTenMon").textContent = result.exam.ten_mon;
                    document.getElementById("chiTietTenKyThi").textContent = result.exam.ten_ky_thi;
                    document.getElementById("chiTietNamHoc").textContent = result.exam.nam_hoc;
                    detailTitle.textContent = group === "dat"
                        ? "DANH SÁCH HỌC SINH ĐẠT"
                        : "DANH SÁCH HỌC SINH CHƯA ĐẠT";
                    count.textContent = Number(result.so_hoc_sinh).toLocaleString("vi-VN");
                    renderStudents(result.hoc_sinh);
                } catch (error) {
                    if (thisRequest !== requestNumber) {
                        return;
                    }
                    errorBox.textContent = error instanceof Error
                        ? error.message
                        : "Không thể tải danh sách học sinh.";
                    errorBox.classList.remove("d-none");
                    showTableMessage("Không thể tải danh sách.");
                }
            };

            document.querySelectorAll('[data-bs-target="#modalDanhSachKetQua"][data-ky-thi-id]').forEach((button) => {
                button.addEventListener("click", () => {
                    examId = button.dataset.kyThiId;
                    group = button.dataset.nhom === "chua_dat" ? "chua_dat" : "dat";
                    searchInput.value = "";
                    updateGroupButtons();
                    loadStudents();
                });
            });

            groupButtons.forEach((button) => {
                button.addEventListener("click", () => {
                    group = button.dataset.nhom === "chua_dat" ? "chua_dat" : "dat";
                    updateGroupButtons();
                    loadStudents();
                });
            });

            searchInput.addEventListener("input", () => {
                window.clearTimeout(searchTimer);
                requestNumber += 1;
                searchTimer = window.setTimeout(loadStudents, 250);
            });
        })();
    </script>
    <?php if (!$loi_tai_du_lieu && $thong_ke["so_bai_co_diem"] > 0): ?>
        <script>
            const scoreData = <?= $chart_phan_bo ?>;
            const subjectData = <?= $chart_mon_hoc ?>;
            const chartFont = { family: "'Be Vietnam Pro', sans-serif" };

            const scoreCanvas = document.getElementById("chartPhanBoDiem");
            if (scoreCanvas && window.Chart) {
                new Chart(scoreCanvas, {
                    type: "bar",
                    data: {
                        labels: scoreData.labels,
                        datasets: [{
                            label: "Số bài thi",
                            data: scoreData.values,
                            backgroundColor: "#5b9cf8",
                            borderColor: "#0878f9",
                            borderWidth: 1,
                            borderRadius: 6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { ticks: { font: chartFont } },
                            y: { beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: "Số bài thi" } }
                        }
                    }
                });
            }

            const subjectCanvas = document.getElementById("chartKetQuaMon");
            if (subjectCanvas && window.Chart) {
                new Chart(subjectCanvas, {
                    type: "bar",
                    data: {
                        labels: subjectData.labels,
                        datasets: [{
                            label: "Điểm trung bình",
                            data: subjectData.averages,
                            attempts: subjectData.counts,
                            backgroundColor: "#5b9cf8",
                            borderColor: "#0878f9",
                            borderWidth: 1,
                            borderRadius: 6
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    label: (context) => `Điểm TB: ${Number(context.raw).toLocaleString("vi-VN", { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`,
                                    afterLabel: (context) => `Số bài đã chấm: ${context.dataset.attempts[context.dataIndex]}`
                                }
                            }
                        },
                        scales: {
                            x: { ticks: { font: chartFont } },
                            y: { beginAtZero: true, max: 10, title: { display: true, text: "Điểm trung bình (thang 10)" } }
                        }
                    }
                });
            }
        </script>
    <?php endif; ?>
</body>
</html>
