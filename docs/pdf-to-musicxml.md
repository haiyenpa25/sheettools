# Chuyển PDF bản nhạc sang MusicXML trên XAMPP

Môi trường kiểm tra mẫu là Windows 11 x64, PHP 8.2.12 đi kèm XAMPP và Audiveris 5.11.0. Dùng PHP của XAMPP để kiểm tra phiên bản, tệp cấu hình và các mô-đun `dom`, `libxml` và `fileinfo`.

```powershell
& C:/xampp/php/php.exe -v
& C:/xampp/php/php.exe --ini
& C:/xampp/php/php.exe -m | Select-String '^(dom|libxml|fileinfo)$'
```

## Cài đặt và cấu hình

1. Cài Audiveris từ [bộ cài chính thức cho Windows](https://github.com/Audiveris/audiveris/releases/tag/5.11.0). Bản `windowsConsole-x86_64` đi kèm Java và hiển thị log CLI. Trong ví dụ, tệp chạy là `C:/Program Files/Audiveris/Audiveris.exe`.
2. Đặt bản SheetTools đã tích hợp các task tại `C:/xampp/htdocs/SheetTools`. Thêm khối sau vào `C:/xampp/apache/conf/extra/httpd-xampp.conf` hoặc tệp cấu hình đã được Apache nạp. Đảm bảo Apache nạp `mod_env` và tài khoản chạy Apache có quyền chạy Audiveris, đọc tệp upload và ghi vào thư mục tạm ngoài thư mục web (ví dụ `C:/xampp/tmp`).

   ```apache
   <Directory "C:/xampp/htdocs/SheetTools">
       SetEnv SHEETTOOLS_AUDIVERIS_PATH "C:/Program Files/Audiveris/Audiveris.exe"
   </Directory>
   ```

3. Đặt các giá trị sau trong `C:/xampp/php/php.ini`. Ứng dụng giới hạn PDF ở **20 MiB**. `post_max_size` chừa chỗ cho phần bao multipart, trường định dạng và tên tệp. `max_input_time` dành cho giai đoạn nhận dữ liệu. Audiveris có giới hạn riêng **120 giây** theo hợp đồng của ứng dụng. `max_execution_time` chừa thời gian cho PHP xử lý đầu ra và dọn thư mục tạm. Nếu có proxy hoặc đặt `LimitRequestBody` trong Apache, giữ giới hạn toàn bộ yêu cầu ít nhất 24 MiB và thời gian chờ phản hồi đủ cho các giới hạn trên.

   ```ini
   file_uploads = On
   upload_max_filesize = 20M
   post_max_size = 24M
   max_input_time = 120
   max_execution_time = 180
   ```

4. Chạy `& C:/xampp/apache/bin/httpd.exe -t` và khởi động lại Apache trong XAMPP Control Panel. Mở `http://localhost/SheetTools/index.php`. Nếu Apache chạy dưới dạng dịch vụ, kiểm tra quyền của tài khoản dịch vụ khi CLI chạy được nhưng trang chuyển đổi báo lỗi. Giữ hàm `proc_open` khả dụng trong cấu hình PHP của Apache.

## Kiểm tra Audiveris trực tiếp

Từ thư mục gốc của repo, chạy PowerShell sau. Mỗi mẫu có thư mục đầu ra mới để lần chạy trước không ảnh hưởng kết quả.

```powershell
$audiveris = 'C:/Program Files/Audiveris/Audiveris.exe'
Start-Process $audiveris -ArgumentList '-batch', '-version' -NoNewWindow -Wait

$root = Join-Path ([System.IO.Path]::GetTempPath()) ("sheettools-check-" + [guid]::NewGuid())
foreach ($sample in 'printed-score', 'scanned-score') {
    $pdf = (Resolve-Path "tests/fixtures/musicxml/$sample.pdf").Path
    $out = New-Item -ItemType Directory -Force (Join-Path $root $sample)
    $quote = [char]34
    $arguments = @(
        '-batch', '-transcribe', '-export',
        '-constant', 'org.audiveris.omr.sheet.BookManager.useCompression=false',
        '-constant', 'org.audiveris.omr.sheet.BookManager.useOpus=false',
        '-output', "$quote$($out.FullName)$quote", '--', "$quote$pdf$quote"
    )
    $process = Start-Process $audiveris -ArgumentList $arguments -NoNewWindow -Wait -PassThru
    if ($process.ExitCode -ne 0) { throw "Audiveris failed for $sample" }

    $scores = @(Get-ChildItem $out.FullName -File -Recurse |
        Where-Object { $_.Extension -in '.xml', '.musicxml' })
    if ($scores.Count -ne 1) { throw "Expected one MusicXML file for $sample" }
    $scores | Select-Object FullName
}
```

Mở mỗi đầu ra trong trình soạn nhạc và đối chiếu với [bảng nốt và trường độ](../tests/fixtures/musicxml/expected-notes.md). Kiểm tra đủ 16 ô nhịp và các ô 13–16 của trang cuối. Hai tùy chọn `-constant` yêu cầu XML không nén và xuất riêng từng bản nhạc Audiveris phát hiện. [Tài liệu CLI](https://audiveris.github.io/audiveris/_pages/guides/advanced/cli/), [tài liệu xuất MusicXML](https://audiveris.github.io/audiveris/_pages/reference/outputs/mxl/).

Trên môi trường kiểm tra, Audiveris xuất đúng một MusicXML cho mỗi mẫu. Kết quả khớp cao độ và trường độ của cả 16 ô nhịp, với ô 9 bắt đầu trang 2. PDF đối chứng chỉ chứa văn bản không sinh tệp MusicXML khi chạy CLI.

## Nghiệm thu qua XAMPP sau khi ghép các task

1. Tại `http://localhost/SheetTools/index.php`, tải lần lượt từng mẫu `printed-score.pdf` và `scanned-score.pdf` với cả hai lựa chọn `.musicxml` và `.xml` (bốn lượt). Kiểm tra trình duyệt nhận đúng tên `score.musicxml` hoặc `score.xml` và phản hồi có `Content-Type: application/vnd.recordare.musicxml+xml`.
2. Mở cả bốn tệp trong trình soạn nhạc có hỗ trợ MusicXML. So từng ô nhịp theo [bảng đối chiếu](../tests/fixtures/musicxml/expected-notes.md), gồm ô 16 ở trang cuối của PDF. Trình soạn nhạc có thể dàn trang lại, nên xác định ô theo thứ tự trong bản nhạc.
3. Tạo PDF đối chứng bằng cách in một trang văn bản thường ra PDF, chỉ chứa văn bản và không có khuông nhạc. Tải lên cùng trang và xác nhận trang hiển thị lỗi tiếng Việt, không có tệp tải xuống và phản hồi không có `Content-Disposition: attachment`.

Kiểm tra HTTP và mở các tệp tải xuống trong trình soạn nhạc được thực hiện trên bản tích hợp. Nhánh Task 04 chứa tài liệu và mẫu để chạy trực tiếp với Audiveris.
