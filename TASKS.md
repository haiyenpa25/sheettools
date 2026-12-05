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

- [x] **File được phép sửa** — `src/Audiveris.php`, `tests/AudiverisTest.php`.
- **Tiêu chí hoàn thành**
  - `transcribePdf()` chạy Audiveris ở chế độ batch bằng danh sách đối số và chỉ dùng thư mục làm việc được cấp cho đầu ra. Đường dẫn Windows có khoảng trắng hoạt động.
  - Xuất XML không nén và trả đầy đủ các đường dẫn đầu ra để bước đọc có thể phát hiện trường hợp nhiều bản nhạc.
  - Giới hạn thời gian mặc định 120 giây và dừng tiến trình khi quá hạn. Kiểm tra bằng tiến trình giả lập cho các trường hợp thành công, thiếu cấu hình, mã thoát lỗi và quá thời gian.

### Task 02 — Kiểm tra đầu ra MusicXML

- [x] **File được phép sửa** — `src/MusicXml.php`, `tests/MusicXmlTest.php`.
- **Tiêu chí hoàn thành**
  - `readMusicXml()` trả nguyên nội dung XML đọc được khi đầu ra duy nhất có phần tử gốc `score-partwise` hoặc `score-timewise` và ít nhất một ô nhịp chứa nốt hoặc dấu lặng.
  - Bộ đọc XML tắt tải tài nguyên và mở rộng thực thể bên ngoài. Dữ liệu mẫu bao phủ hai phần tử gốc, XML hỏng, sai phần tử gốc, bản nhạc rỗng, thiếu file và nhiều file đầu ra.

### Task 03 — Giao diện tải PDF và tải kết quả

- [x] **File được phép sửa** — `index.php`, `assets/pdf-to-musicxml.css`, `tests/PdfToMusicXmlHttpTest.php`.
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

## Kế hoạch tối ưu PDF → MusicXML

Kết quả đọc mã hiện tại (`src/Audiveris.php`, `src/MusicXml.php`, `index.php`): luồng chạy đúng hợp đồng, nhưng còn các điểm yếu sau.
- Trên Windows, `proc_terminate()` có thể chỉ dừng trình khởi chạy, còn tiến trình Java con vẫn chạy và giữ khóa file khi dọn thư mục.
- Toàn bộ log của Audiveris bị bỏ vào `NUL`.
- Lỗi quá thời gian được nhận biết bằng cách so sánh chuỗi thông báo.
- `index.php` chưa xử lý trường hợp vượt `post_max_size`.
- Bước dọn thư mục trong `finally` có thể ném lỗi và che mất phản hồi.
- Chưa giới hạn số lượt chuyển đổi chạy đồng thời.
- Giao diện không báo cho người dùng biết hệ thống đang xử lý trong khoảng thời gian có thể kéo dài tới 2 phút.

Mỗi task nhỏ, chỉ sửa các file được liệt kê và tự kiểm tra được. Thứ tự gợi ý: nhóm A → B → C → D.

### A. Độ tin cậy tiến trình Audiveris

- [ ] **A1 — Dừng cả cây tiến trình khi quá hạn** — `src/Audiveris.php`, `tests/AudiverisTest.php`.
  - Trên Windows, chạy `taskkill /T /F /PID <pid>` (dùng mảng đối số, không qua shell). Trên hệ khác, giữ cách dùng `proc_terminate()`.
  - Kiểm tra bằng tiến trình giả lập sinh tiến trình con. Sau khi quá hạn, tiến trình con không còn chạy và thư mục làm việc xóa được.
- [ ] **A2 — Ngoại lệ quá thời gian riêng** — `src/Audiveris.php`, `index.php`, các test liên quan.
  - Thêm `AudiverisTimeoutException extends RuntimeException`. Trong `index.php`, dùng `catch` theo kiểu ngoại lệ thay cho việc so sánh chuỗi `'Audiveris timed out.'`.
- [ ] **A3 — Ghi log Audiveris để chẩn đoán** — `src/Audiveris.php`, `tests/AudiverisTest.php`.
  - Chuyển stdout/stderr vào `audiveris.log` trong thư mục làm việc. Khi mã thoát khác 0, đưa tối đa 2 KB cuối của log vào `error_log` và không trả nội dung log cho người dùng.
- [ ] **A4 — Cấu hình thời gian chờ và bộ nhớ JVM** — `src/Audiveris.php`, `index.php`, `tests/AudiverisTest.php`.
  - Đọc `SHEETTOOLS_AUDIVERIS_TIMEOUT` (số giây, mặc định 120, giới hạn trong khoảng 10–600). Tính `set_time_limit()` bằng thời gian chờ cộng 30 giây.
  - Cho phép truyền tùy chọn JVM (ví dụ `-Xmx`) qua biến môi trường nếu tệp chạy hỗ trợ.

### B. Xử lý upload và luồng HTTP

- [ ] **B1 — Phát hiện request vượt `post_max_size`** — `index.php`, `tests/PdfToMusicXmlHttpTest.php`.
  - Khi `CONTENT_LENGTH` lớn hơn `post_max_size` và cả `$_POST` lẫn `$_FILES` đều rỗng, trả 413 kèm thông báo vượt 20 MiB, không trả thông báo "Vui lòng chọn tệp".
- [ ] **B2 — Dọn thư mục an toàn** — `index.php`, `tests/PdfToMusicXmlHttpTest.php`.
  - `removeConversionDirectory()` không được ném lỗi ra khỏi `finally`. Thử lại tối đa 3 lần, mỗi lần cách 200 ms, cho file bị khóa trên Windows. Nếu vẫn thất bại, ghi `error_log` và vẫn trả phản hồi gốc.
- [ ] **B3 — Kiểm tra PDF chặt hơn** — `index.php`, `tests/PdfToMusicXmlHttpTest.php`.
  - Yêu cầu `is_uploaded_file()` trả true và tệp bắt đầu bằng chữ ký `%PDF-`, ngoài việc kiểm tra bằng `finfo`.
- [ ] **B4 — Giới hạn số trang PDF** — `index.php` (hoặc `src/Pdf.php` mới), test tương ứng.
  - Đếm trang bằng cách quét các đối tượng `/Type /Page`. Nếu vượt `SHEETTOOLS_MAX_PAGES` (mặc định 30), trả 413 kèm thông báo tiếng Việt trước khi gọi Audiveris.
- [ ] **B5 — Giới hạn lượt chuyển đổi đồng thời** — `index.php` (hoặc `src/ConversionLock.php` mới), test tương ứng.
  - Dùng `flock` không chặn trên N file khóa trong thư mục tạm (`SHEETTOOLS_MAX_CONCURRENT`, mặc định 1). Khi hết chỗ, trả 503 kèm header `Retry-After` và thông báo "Hệ thống đang bận".
- [ ] **B6 — Header tải xuống** — `index.php`, `tests/PdfToMusicXmlHttpTest.php`.
  - Thêm `Content-Length`, `X-Content-Type-Options: nosniff` và `Cache-Control: no-store`.
  - Đặt tên file tải xuống theo tên PDF gốc sau khi làm sạch (chỉ giữ `[A-Za-z0-9._-]`, mặc định là `score`) và hỗ trợ `filename*` UTF-8.

### C. Đầu ra MusicXML

- [ ] **C1 — Chặn DOCTYPE có thực thể nội bộ** — `src/MusicXml.php`, `tests/MusicXmlTest.php`.
  - Từ chối tài liệu có internal subset khai báo `<!ENTITY`, để chặn tấn công mở rộng thực thể. Vẫn chấp nhận DOCTYPE MusicXML chuẩn không có internal subset.
- [ ] **C2 — Xử lý nhiều movement** — `src/Audiveris.php`, `src/MusicXml.php`, test tương ứng.
  - Khảo sát trước: với PDF nhiều trang, kiểm tra xem Audiveris có tách thành nhiều file `*.mvtN.xml` hay không.
  - Nếu có: hoặc bật `useOpus`/gộp các movement thành một bản nhạc, hoặc trả thông báo tiếng Việt rõ ràng ("PDF chứa nhiều bản nhạc"). Ghi lại lựa chọn vào hợp đồng chung.
- [ ] **C3 — Tùy chọn tải `.mxl` nén** — `index.php`, `src/MusicXml.php`, test tương ứng.
  - Thêm `format=mxl`, đóng gói bằng `ZipArchive` với `META-INF/container.xml` và kiểu nội dung `application/vnd.recordare.musicxml`. Giảm dung lượng tải xuống cho bản nhạc dài.

### D. Giao diện và công cụ phát triển

- [ ] **D1 — Trạng thái đang xử lý** — `index.php`, `assets/pdf-to-musicxml.css`, `assets/pdf-to-musicxml.js` (mới).
  - Khi gửi form: vô hiệu hóa nút, hiển thị "Đang nhận dạng… có thể mất tới 2 phút" trong vùng `aria-live`. Kiểm tra dung lượng tệp ở trình duyệt trước khi gửi. Form vẫn hoạt động khi JavaScript bị tắt.
- [ ] **D2 — Tách logic khỏi `index.php`** — `index.php`, `src/UploadHandler.php` (mới), test tương ứng.
  - Chuyển `handlePdfUpload()`, `createConversionDirectory()` và `removeConversionDirectory()` sang `src/`. `index.php` chỉ còn phần định tuyến và giao diện. Hành vi HTTP không đổi.
  - Chỉ làm sau khi xong nhóm B để tránh xung đột.
- [ ] **D3 — Lệnh chạy toàn bộ test** — `tests/run.php` (mới), `docs/pdf-to-musicxml.md`.
  - Một lệnh `php tests/run.php` chạy các test CLI, báo PASS/FAIL và trả mã thoát khác 0 khi có test lỗi. Bỏ qua test HTTP kèm cảnh báo nếu không có máy chủ XAMPP.
