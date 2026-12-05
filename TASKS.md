# Danh sách Task - SheetTools

## Chuyển PDF bản nhạc sang MusicXML

Người dùng tải lên một PDF chứa bản nhạc in, kể cả bản scan rõ, rồi tải xuống bản nhạc có thể chỉnh sửa dưới dạng `.musicxml`. Tùy chọn `.xml` xuất cùng nội dung MusicXML với phần mở rộng khác. Bản đầu hỗ trợ một bản nhạc liền mạch có thể dài nhiều trang. Kết quả nhận dạng có thể cần sửa nốt trong trình soạn nhạc.

Repo hiện chỉ có tài liệu và cấu hình Git, nên các đường dẫn bên dưới là file mới cho ứng dụng PHP chạy trên Windows/XAMPP. Mỗi task chỉ sửa các file được liệt kê và có thể triển khai, kiểm tra riêng với dữ liệu mẫu hoặc hàm giả lập theo hợp đồng chung.

### Hợp đồng chung

- `POST /SheetTools/index.php` nhận `multipart/form-data` với trường tệp `pdf` và trường `format` nhận `musicxml` (mặc định) hoặc `xml`. Khi thành công, trình duyệt tải xuống `score.musicxml` hoặc `score.xml` với kiểu nội dung `application/vnd.recordare.musicxml+xml`.
- `transcribePdf(string $pdfPath, string $workDir): array` nhận đường dẫn tuyệt đối đến PDF và thư mục tạm riêng của lượt chuyển đổi, rồi trả danh sách đường dẫn tuyệt đối đến các file XML xuất được. Hàm ném `RuntimeException` nếu thiếu công cụ, quá thời gian hoặc tiến trình báo lỗi.
- `readMusicXml(array $exportPaths): string` nhận danh sách đầu ra và trả nội dung của đúng một bản nhạc MusicXML. Hàm ném `UnexpectedValueException` nếu thiếu đầu ra, có nhiều bản nhạc hoặc nội dung không hợp lệ.
- Audiveris nhận dạng ký hiệu nhạc ở chế độ CLI và xuất XML không nén. Biến môi trường `SHEETTOOLS_AUDIVERIS_PATH` chứa đường dẫn tuyệt đối tới tệp chạy. [Tài liệu CLI Audiveris](https://audiveris.github.io/audiveris/_pages/guides/advanced/cli/), [Cấu hình xuất Audiveris](https://audiveris.github.io/audiveris/_pages/reference/outputs/mxl/), [Định dạng MusicXML](https://www.w3.org/2021/06/musicxml40/listings/container.xsd/).

### Task 01 — Nhận dạng bản nhạc bằng Audiveris

- [ ] **File được phép sửa** — `src/Audiveris.php`, `tests/AudiverisTest.php`.
- **Tiêu chí hoàn thành**
  - `transcribePdf()` chạy Audiveris ở chế độ batch bằng danh sách đối số và chỉ dùng thư mục làm việc được cấp cho đầu ra. Đường dẫn Windows có khoảng trắng hoạt động.
  - Xuất XML không nén và trả đầy đủ các đường dẫn đầu ra để bước đọc có thể phát hiện trường hợp nhiều bản nhạc.
  - Giới hạn thời gian mặc định 120 giây và dừng tiến trình khi quá hạn. Kiểm tra bằng tiến trình giả lập cho các trường hợp thành công, thiếu cấu hình, mã thoát lỗi và quá thời gian.

### Task 02 — Kiểm tra đầu ra MusicXML

- [ ] **File được phép sửa** — `src/MusicXml.php`, `tests/MusicXmlTest.php`.
- **Tiêu chí hoàn thành**
  - `readMusicXml()` trả nguyên nội dung XML đọc được khi đầu ra duy nhất có phần tử gốc `score-partwise` hoặc `score-timewise` và ít nhất một ô nhịp chứa nốt hoặc dấu lặng.
  - Bộ đọc XML tắt tải tài nguyên và mở rộng thực thể bên ngoài. Dữ liệu mẫu bao phủ hai phần tử gốc, XML hỏng, sai phần tử gốc, bản nhạc rỗng, thiếu file và nhiều file đầu ra.

### Task 03 — Giao diện tải PDF và tải kết quả

- [ ] **File được phép sửa** — `index.php`, `assets/pdf-to-musicxml.css`, `tests/PdfToMusicXmlHttpTest.php`.
- **Tiêu chí hoàn thành**
  - Trang có ô chọn PDF, lựa chọn `.musicxml` hoặc `.xml` và nút chuyển đổi. Yêu cầu hợp lệ gọi hai hàm theo hợp đồng và trả tên file cùng nội dung tải xuống tương ứng.
  - Kiểm tra lỗi upload, loại tệp, giới hạn 20 MiB và giá trị `format` ở máy chủ. Hiển thị thông báo tiếng Việt cho tệp bị từ chối, lỗi công cụ, quá thời gian hoặc đầu ra không dùng được.
  - Mỗi yêu cầu dùng thư mục tạm riêng ngoài thư mục web và tên PDF nội bộ do ứng dụng đặt. Dọn toàn bộ thư mục làm việc ở cả luồng thành công và luồng lỗi. Kiểm tra luồng HTTP bằng hàm giả lập cho hai phần mở rộng và các lỗi nêu trên.

### Task 04 — Hướng dẫn cài đặt và kiểm tra trên XAMPP

- [ ] **File được phép sửa** — `docs/pdf-to-musicxml.md`, `tests/fixtures/musicxml/printed-score.pdf`, `tests/fixtures/musicxml/scanned-score.pdf`, `tests/fixtures/musicxml/expected-notes.md`.
- **Tiêu chí hoàn thành**
  - Tài liệu ghi phiên bản PHP và Audiveris đã kiểm tra, cách cấu hình tệp chạy cho Apache, cách đặt giới hạn upload và thời gian xử lý, cùng cách chạy Audiveris trực tiếp với PDF mẫu để kiểm tra cài đặt.
  - Chuẩn bị PDF bản in nhiều trang và PDF scan rõ, dùng bản nhạc tự tạo hoặc được phép sử dụng. Ghi nốt, trường độ và số ô nhịp cần đối chiếu. Có thể chuẩn bị và kiểm tra các mẫu bằng Audiveris trực tiếp song song với các task khác.
  - Khi ghép các task, tải cả hai mẫu qua trang XAMPP, mở kết quả của cả hai phần mở rộng trong trình soạn nhạc và đối chiếu các ô nhịp mẫu, gồm ít nhất một ô nhịp ở trang cuối. Gửi thêm một PDF không chứa bản nhạc để xác nhận trang báo lỗi và không trả tệp tải xuống.
