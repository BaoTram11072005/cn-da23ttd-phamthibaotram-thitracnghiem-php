# WEBSITE THI TRẮC NGHIỆM TRỰC TUYẾN CHO TRƯỜNG HỌC

## 1. Thông tin đồ án

- **Loại đồ án:** Đồ án chuyên ngành
- **Đề tài:** Xây dựng website thi trắc nghiệm trực tuyến cho trường học
- **Sinh viên thực hiện:** Phạm Thị Bảo Trâm
- **Mã số sinh viên:** 110123191
- **Lớp:** DA23TTD
- **Đơn vị:** Trường Kỹ thuật và Công nghệ
- **Giảng viên hướng dẫn:** ThS. Trần Văn Nam

## 2. Giới thiệu đề tài

Website thi trắc nghiệm trực tuyến được xây dựng nhằm hỗ trợ trường học quản lý và tổ chức các kỳ thi trắc nghiệm trực tuyến dành cho học sinh khối 10, 11 và 12.

Hệ thống cung cấp môi trường quản lý tập trung, hỗ trợ quản trị viên, giáo viên và học sinh thực hiện các nghiệp vụ liên quan đến quản lý lớp học, môn học, phân công giảng dạy, ngân hàng câu hỏi, đề thi, kỳ thi và kết quả thi.

Thông qua hệ thống, giáo viên có thể chủ động xây dựng đề thi, tổ chức kỳ thi và theo dõi kết quả học tập. Học sinh có thể tham gia các kỳ thi trực tuyến và tra cứu kết quả bài thi của bản thân.

## 3. Mục tiêu đề tài

- Tin học hóa quy trình tổ chức và quản lý kỳ thi trắc nghiệm trong trường học.
- Hỗ trợ quản lý tập trung thông tin giáo viên, học sinh, lớp học và môn học.
- Hỗ trợ giáo viên xây dựng ngân hàng câu hỏi và đề thi theo môn học phụ trách.
- Tạo môi trường thi trắc nghiệm trực tuyến thuận tiện cho học sinh.
- Tự động chấm điểm và lưu trữ kết quả bài thi.
- Hỗ trợ thống kê, tra cứu và đánh giá kết quả thi.
- Phân quyền sử dụng phù hợp với từng nhóm người dùng.

## 4. Công nghệ sử dụng

| Thành phần | Công nghệ |
|---|---|
| Front-end | HTML, CSS, JavaScript, Bootstrap 5 |
| Back-end | PHP |
| Cơ sở dữ liệu | MySQL |
| Kết nối cơ sở dữ liệu | PHP PDO |
| Biểu đồ thống kê | Chart.js |
| Môi trường phát triển | XAMPP |
| Công cụ lập trình | Visual Studio Code |
| Quản lý mã nguồn | Git và GitHub |

## 5. Chức năng hệ thống

### 5.1. Quản trị viên (Admin)

- Quản lý tài khoản giáo viên và học sinh.
- Quản lý và xét duyệt tài khoản người dùng.
- Quản lý khối lớp, lớp học và môn học.
- Quản lý phân công giảng dạy cho giáo viên.
- Quản lý thông tin kỳ thi và kết quả thi.
- Thống kê kết quả thi theo lớp học, môn học và kỳ thi.
- Xem danh sách học sinh đạt, chưa đạt và chưa tham gia kỳ thi.
- Tìm kiếm học sinh theo họ tên hoặc tên đăng nhập.
- Hiển thị biểu đồ thống kê kết quả thi.
- Xuất báo cáo thống kê.
- Quản lý tin tức và thông tin liên hệ.

### 5.2. Giáo viên

- Đăng nhập và quản lý thông tin cá nhân.
- Quản lý ngân hàng câu hỏi theo môn học phụ trách.
- Phân loại câu hỏi theo khối lớp.
- Tạo và quản lý đề thi trắc nghiệm.
- Tổ chức kỳ thi theo phạm vi được phân công.
- Thiết lập thời gian bắt đầu, thời gian kết thúc và thời lượng làm bài.
- Theo dõi và quản lý các kỳ thi.
- Xem kết quả bài thi của học sinh.

### 5.3. Học sinh

- Đăng ký và đăng nhập tài khoản.
- Quản lý thông tin cá nhân.
- Xem thông tin lớp học của bản thân.
- Xem danh sách các kỳ thi được phép tham gia.
- Thực hiện bài thi trắc nghiệm trực tuyến.
- Theo dõi thời gian làm bài.
- Lưu và tiếp tục bài làm trong thời gian cho phép.
- Nộp bài và nhận kết quả chấm điểm.
- Tra cứu điểm số và lịch sử bài thi của bản thân.

### 5.4. Chức năng đang phát triển và hoàn thiện

- Tổ chức kỳ thi lại cho học sinh chưa đạt hoặc chưa tham gia kỳ thi gốc.
- Kiểm tra điều kiện tham gia kỳ thi lại.
- Quản lý kết quả kỳ thi lại độc lập với kết quả kỳ thi gốc.
- Hỗ trợ giáo viên xem danh sách lớp học và học sinh được phân công giảng dạy.
- Hỗ trợ học sinh xem danh sách giáo viên bộ môn của lớp mình.

## 6. Cấu trúc Repository

```text
thi_trac_nghiem/
├── admin/
├── giao_vien/
├── hoc_sinh/
├── cau_hinh/
├── setup/
├── progress-report/
├── thesis/
│   └── abs/
│       └── poster/
├── .gitignore
└── README.md
```

| Thư mục / Tệp | Mô tả |
|---|---|
| `admin/` | Mã nguồn chức năng quản trị viên |
| `giao_vien/` | Mã nguồn chức năng giáo viên |
| `hoc_sinh/` | Mã nguồn chức năng học sinh |
| `cau_hinh/` | Cấu hình hệ thống và kết nối cơ sở dữ liệu |
| `setup/` | Thư mục dành cho tài liệu cài đặt |
| `progress-report/` | Báo cáo tiến độ thực hiện đồ án |
| `thesis/` | Báo cáo đồ án và các tài liệu liên quan |
| `thesis/abs/poster/` | Poster giới thiệu đồ án |
| `.gitignore` | Cấu hình loại trừ các tệp nhạy cảm và dữ liệu riêng tư |
| `README.md` | Tài liệu giới thiệu dự án |

## 7. Hướng dẫn cài đặt

### 7.1. Yêu cầu môi trường

- XAMPP.
- PHP.
- MySQL hoặc MariaDB.
- Trình duyệt web.
- Visual Studio Code hoặc công cụ chỉnh sửa mã nguồn tương đương.

### 7.2. Các bước cài đặt cơ bản

1. Tải mã nguồn từ repository GitHub.
2. Đặt thư mục dự án vào thư mục `htdocs` của XAMPP.
3. Khởi động Apache và MySQL.
4. Tạo cơ sở dữ liệu có tên `thi_trac_nghiem`.
5. Nhập cơ sở dữ liệu được cung cấp kèm theo đồ án.
6. Cấu hình thông tin kết nối cơ sở dữ liệu trong thư mục `cau_hinh/`.
7. Truy cập website thông qua trình duyệt:

```text
http://localhost/thi_trac_nghiem/
```

Cơ sở dữ liệu cần có cấu trúc tương thích với phiên bản mã nguồn đang sử dụng.

Các tệp chứa thông tin kết nối cơ sở dữ liệu, mật khẩu, dữ liệu người dùng và bản sao lưu không được công khai trên GitHub nhằm bảo đảm an toàn thông tin.

## 8. Trạng thái thực hiện

Dự án đã triển khai các nhóm chức năng chính dành cho quản trị viên, giáo viên và học sinh.

Hệ thống tiếp tục được rà soát, kiểm thử và hoàn thiện nhằm nâng cao tính ổn định, bảo mật và khả năng sử dụng.

Chức năng thi lại đã được bổ sung mã nguồn và đang trong quá trình hoàn thiện kiểm thử.

## 9. Báo cáo tiến độ và tài liệu đồ án

Tiến độ thực hiện được cập nhật thông qua lịch sử commit trên GitHub.

- Báo cáo tiến độ hằng tuần được lưu trong thư mục `progress-report/`.
- Báo cáo đồ án và các tài liệu liên quan được lưu trong thư mục `thesis/`.
- Poster giới thiệu đồ án được lưu trong thư mục `thesis/abs/poster/`.

## 10. Hướng phát triển

- Hoàn thiện chức năng tổ chức và quản lý kỳ thi lại.
- Nâng cao khả năng thống kê và phân tích kết quả học tập.
- Hoàn thiện các chức năng hỗ trợ quản lý lớp học và phân công giảng dạy.
- Tăng cường bảo mật và kiểm soát quyền truy cập.
- Tối ưu giao diện và trải nghiệm người dùng trên nhiều thiết bị.
- Nghiên cứu triển khai hệ thống trên môi trường máy chủ trực tuyến.

---

**Đồ án chuyên ngành – Phạm Thị Bảo Trâm – DA23TTD**

**Giảng viên hướng dẫn: ThS. Trần Văn Nam**
