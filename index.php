<?php

declare(strict_types=1);

const MAX_PDF_BYTES = 20 * 1024 * 1024;

function createConversionDirectory(): string
{
    $tempRoot = realpath(sys_get_temp_dir());
    $documentRoot = realpath(($_SERVER['DOCUMENT_ROOT'] ?? '') ?: __DIR__);
    if ($tempRoot === false || $documentRoot === false) {
        throw new RuntimeException('Cannot resolve the temporary directory or document root.');
    }

    $tempPrefix = rtrim(str_replace('\\', '/', $tempRoot), '/') . '/';
    foreach ([$documentRoot, __DIR__] as $webRoot) {
        $webPrefix = rtrim(str_replace('\\', '/', $webRoot), '/') . '/';
        $insideWebRoot = DIRECTORY_SEPARATOR === '\\'
            ? str_starts_with(strtolower($tempPrefix), strtolower($webPrefix))
            : str_starts_with($tempPrefix, $webPrefix);
        if ($insideWebRoot) {
            throw new RuntimeException('The temporary directory must be outside the web root.');
        }
    }

    $workDir = $tempRoot . DIRECTORY_SEPARATOR . 'sheettools-' . bin2hex(random_bytes(16));
    if (!@mkdir($workDir, 0700)) {
        throw new RuntimeException('Cannot create a conversion directory.');
    }

    return $workDir;
}

function removeConversionDirectory(string $workDir): void
{
    $entries = new FilesystemIterator($workDir, FilesystemIterator::SKIP_DOTS);
    foreach ($entries as $entry) {
        $path = $entry->getPathname();
        if ($entry->isLink() || !$entry->isDir()) {
            unlink($path);
        } else {
            removeConversionDirectory($path);
        }
    }
    unset($entries);
    rmdir($workDir);
}

function handlePdfUpload(): array
{
    $format = array_key_exists('format', $_POST) ? $_POST['format'] : 'musicxml';
    if (!in_array($format, ['musicxml', 'xml'], true)) {
        return [400, 'Định dạng tải xuống phải là .musicxml hoặc .xml.'];
    }

    $upload = $_FILES['pdf'] ?? [];
    $uploadError = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($uploadError !== UPLOAD_ERR_OK) {
        return match ($uploadError) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => [413, 'Tệp PDF vượt giới hạn tải lên. Dung lượng tối đa là 20 MiB.'],
            UPLOAD_ERR_NO_FILE => [400, 'Vui lòng chọn một tệp PDF để tải lên.'],
            UPLOAD_ERR_PARTIAL => [400, 'Tệp PDF tải lên chưa hoàn tất. Vui lòng thử lại.'],
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => [500, 'Máy chủ không thể nhận tệp PDF. Vui lòng thử lại sau.'],
            default => [400, 'Tệp PDF tải lên không hợp lệ.'],
        };
    }

    if ($upload['size'] > MAX_PDF_BYTES) {
        return [413, 'Tệp PDF vượt quá 20 MiB.'];
    }
    if ((new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']) !== 'application/pdf') {
        return [415, 'Tệp tải lên phải là PDF hợp lệ.'];
    }

    $workDir = null;
    try {
        $workDir = createConversionDirectory();
        $pdfPath = $workDir . DIRECTORY_SEPARATOR . 'input.pdf';
        if (!@move_uploaded_file($upload['tmp_name'], $pdfPath)) {
            return [500, 'Máy chủ không thể lưu tệp PDF để chuyển đổi.'];
        }

        if (!function_exists('transcribePdf')) {
            require_once __DIR__ . '/src/Audiveris.php';
        }
        if (!function_exists('readMusicXml')) {
            require_once __DIR__ . '/src/MusicXml.php';
        }

        // Give Audiveris time to enforce its own 120-second deadline on Windows.
        set_time_limit(150);
        try {
            $exportPaths = transcribePdf($pdfPath, $workDir);
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'Audiveris timed out.') {
                return [504, 'Công cụ nhận dạng đã quá thời gian xử lý.'];
            }
            error_log($exception->getMessage());
            return [502, 'Công cụ nhận dạng bản nhạc gặp lỗi. Vui lòng thử lại sau.'];
        }

        return [200, readMusicXml($exportPaths), $format];
    } catch (UnexpectedValueException $exception) {
        return [422, 'Không tìm thấy bản nhạc MusicXML hợp lệ trong kết quả chuyển đổi.'];
    } catch (RuntimeException $exception) {
        error_log($exception->getMessage());
        return [500, 'Máy chủ không thể chuẩn bị tệp PDF để chuyển đổi.'];
    } finally {
        if ($workDir !== null) {
            removeConversionDirectory($workDir);
        }
    }
}

$error = null;
$selectedFormat = ($_POST['format'] ?? null) === 'xml' ? 'xml' : 'musicxml';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $response = handlePdfUpload();
    http_response_code($response[0]);
    if ($response[0] === 200) {
        header('Content-Type: application/vnd.recordare.musicxml+xml');
        header('Content-Disposition: attachment; filename="score.' . $response[2] . '"');
        echo $response[1];
        exit;
    }
    $error = $response[1];
}
header('Content-Type: text/html; charset=UTF-8');
?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Chuyển PDF bản nhạc sang MusicXML | SheetTools</title>
    <link rel="stylesheet" href="assets/pdf-to-musicxml.css">
</head>
<body>
    <main>
        <h1>Chuyển PDF bản nhạc sang MusicXML</h1>
        <?php if ($error !== null): ?>
            <p class="error" role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data">
            <div>
                <label for="pdf">Tệp PDF bản nhạc</label>
                <input id="pdf" name="pdf" type="file" accept=".pdf,application/pdf" aria-describedby="pdf-limit" required>
                <p id="pdf-limit">Dung lượng tối đa 20 MiB.</p>
            </div>
            <div>
                <label for="format">Định dạng tải xuống</label>
                <select id="format" name="format">
                    <option value="musicxml"<?= $selectedFormat === 'musicxml' ? ' selected' : '' ?>>.musicxml</option>
                    <option value="xml"<?= $selectedFormat === 'xml' ? ' selected' : '' ?>>.xml</option>
                </select>
            </div>
            <button type="submit">Chuyển đổi</button>
        </form>
    </main>
</body>
</html>
