<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function assertHttpTest(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function request(string $url, ?array $fields = null, string $testCase = 'success'): array
{
    $curl = curl_init($url);
    $headers = [];
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['X-Test-Case: ' . $testCase],
        CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower($name)] = trim($value);
            }
            return strlen($line);
        },
    ]);
    if ($fields !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $fields);
    }
    try {
        $body = curl_exec($curl);
        assertHttpTest(is_string($body), 'HTTP request failed: ' . curl_error($curl));
        return [curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $headers, $body];
    } finally {
        curl_close($curl);
    }
}

$root = dirname(__DIR__);
$scratch = realpath(sys_get_temp_dir()) . DIRECTORY_SEPARATOR . 'sheettools-http-' . bin2hex(random_bytes(8));
assertHttpTest(mkdir($scratch, 0700), 'Cannot create the test directory.');
$workRoot = $scratch . DIRECTORY_SEPARATOR . 'work';
$log = $scratch . DIRECTORY_SEPARATOR . 'server.log';
$process = null;
$socket = null;
$xml = "<?xml version=\"1.0\"?>\r\n<score-partwise><part id=\"P1\"><measure number=\"1\"><note><rest/></note></measure></part></score-partwise>\r\n";

try {
    assertHttpTest(mkdir($workRoot, 0700), 'Cannot create the conversion root.');
    file_put_contents($scratch . '/expected.xml', $xml);
    $router = <<<'PHP'
<?php

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/index.php') {
    return false;
}

function transcribePdf(string $pdfPath, string $workDir): array
{
    if ($pdfPath !== $workDir . DIRECTORY_SEPARATOR . 'input.pdf'
        || dirname($workDir) !== realpath(__DIR__ . '/work')
        || file_get_contents($pdfPath, false, null, 0, 5) !== '%PDF-') {
        throw new LogicException('The conversion did not receive an internally named PDF in its work directory.');
    }

    file_put_contents(__DIR__ . '/calls.txt', $workDir . PHP_EOL, FILE_APPEND);
    $exportDir = $workDir . DIRECTORY_SEPARATOR . 'exports';
    mkdir($exportDir);
    $export = $exportDir . DIRECTORY_SEPARATOR . 'result.xml';
    copy(__DIR__ . '/expected.xml', $export);

    return match ($_SERVER['HTTP_X_TEST_CASE']) {
        'tool-failure' => throw new RuntimeException('Audiveris exited with code 1.'),
        'timeout' => throw new RuntimeException('Audiveris timed out.'),
        'invalid-output' => [],
        default => [$export],
    };
}

function readMusicXml(array $exportPaths): string
{
    if (count($exportPaths) !== 1) {
        throw new UnexpectedValueException('Expected exactly one MusicXML export.');
    }
    if (basename($exportPaths[0]) !== 'result.xml') {
        throw new LogicException('The reader did not receive the transcription output.');
    }
    return file_get_contents($exportPaths[0]);
}

require $_SERVER['DOCUMENT_ROOT'] . '/index.php';
PHP;
    file_put_contents($scratch . '/router.php', $router);

    $socket = stream_socket_server('tcp://127.0.0.1:0');
    assertHttpTest(is_resource($socket), 'Cannot reserve an HTTP port.');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);
    $socket = null;

    $process = proc_open(
        [PHP_BINARY, '-d', 'upload_max_filesize=21M', '-d', 'post_max_size=24M',
            '-d', 'sys_temp_dir=' . $workRoot, '-S', $address, '-t', $root, $scratch . '/router.php'],
        [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']],
        $pipes,
        $root,
        null,
        ['bypass_shell' => true],
    );
    assertHttpTest(is_resource($process), 'Cannot start the PHP HTTP server.');
    fclose($pipes[0]);

    $deadline = microtime(true) + 5;
    do {
        $connection = @stream_socket_client('tcp://' . $address, $errno, $errstr, 0.1);
        if (is_resource($connection)) {
            fclose($connection);
            break;
        }
        usleep(25_000);
    } while (microtime(true) < $deadline && proc_get_status($process)['running']);
    assertHttpTest($connection !== false, 'PHP HTTP server did not start.');

    $baseUrl = 'http://' . $address;
    $url = $baseUrl . '/index.php';
    [$status, $headers, $body] = request($url);
    assertHttpTest($status === 200 && $headers['content-type'] === 'text/html; charset=UTF-8', 'GET did not return HTML.');
    foreach (['enctype="multipart/form-data"', 'name="pdf"', 'name="format"', 'value="musicxml"',
        'value="xml"', 'type="submit"', 'assets/pdf-to-musicxml.css'] as $markup) {
        assertHttpTest(str_contains($body, $markup), 'Upload form is missing ' . $markup);
    }
    [$status, $headers] = request($baseUrl . '/assets/pdf-to-musicxml.css');
    assertHttpTest($status === 200 && str_starts_with($headers['content-type'], 'text/css'), 'CSS is unavailable.');

    $pdfPath = $scratch . '/fixture.pdf';
    file_put_contents($pdfPath, "%PDF-1.4\n%%EOF\n");
    $pdf = new CURLFile($pdfPath, 'application/pdf', 'original-score.pdf');
    $limit = 20 * 1024 * 1024;
    $largePath = $scratch . '/large.pdf';
    copy($pdfPath, $largePath);
    $largeFile = fopen($largePath, 'r+b');
    try {
        assertHttpTest(ftruncate($largeFile, $limit), 'Cannot prepare the 20 MiB test file.');
        $largePdf = new CURLFile($largePath, 'application/pdf', 'large.pdf');

        foreach ([
            ['musicxml', ['pdf' => $pdf]],
            ['musicxml', ['pdf' => $pdf, 'format' => 'musicxml']],
            ['xml', ['pdf' => $largePdf, 'format' => 'xml']],
        ] as [$extension, $fields]) {
            [$status, $headers, $body] = request($url, $fields);
            assertHttpTest($status === 200, 'Conversion failed for .' . $extension);
            assertHttpTest($headers['content-type'] === 'application/vnd.recordare.musicxml+xml', 'Wrong download MIME type.');
            assertHttpTest($headers['content-disposition'] === 'attachment; filename="score.' . $extension . '"', 'Wrong download filename.');
            assertHttpTest($body === $xml, 'MusicXML body differs from the reader output.');
            assertHttpTest(scandir($workRoot) === ['.', '..'], 'Successful conversion left temporary files.');
        }

        assertHttpTest(ftruncate($largeFile, $limit + 1), 'Cannot prepare the oversized test file.');
        $nonPdfPath = $scratch . '/not-a-pdf.pdf';
        file_put_contents($nonPdfPath, 'Plain text with a fake extension and MIME type.');
        $failures = [
            ['missing-file', ['format' => 'xml'], 400, 'Vui lòng chọn một tệp PDF'],
            ['invalid-type', ['pdf' => new CURLFile($nonPdfPath, 'application/pdf')], 415, 'Tệp tải lên phải là PDF'],
            ['too-large', ['pdf' => $largePdf], 413, 'vượt quá 20 MiB'],
            ['invalid-format', ['pdf' => $pdf, 'format' => 'zip'], 400, 'Định dạng tải xuống phải là'],
            ['array-format', ['pdf' => $pdf, 'format[]' => 'xml'], 400, 'Định dạng tải xuống phải là'],
            ['form-size', ['MAX_FILE_SIZE' => '1', 'pdf' => $pdf], 413, 'vượt giới hạn tải lên'],
            ['tool-failure', ['pdf' => $pdf], 502, 'Công cụ nhận dạng bản nhạc gặp lỗi'],
            ['timeout', ['pdf' => $pdf], 504, 'Công cụ nhận dạng đã quá thời gian'],
            ['invalid-output', ['pdf' => $pdf], 422, 'Không tìm thấy bản nhạc MusicXML hợp lệ'],
        ];

        $rejectedPath = $scratch . '/server-limit.pdf';
        copy($pdfPath, $rejectedPath);
        $rejectedFile = fopen($rejectedPath, 'r+b');
        try {
            assertHttpTest(ftruncate($rejectedFile, 22 * 1024 * 1024), 'Cannot prepare the PHP upload-limit test file.');
        } finally {
            fclose($rejectedFile);
        }
        $failures[] = ['php-upload-limit', ['pdf' => new CURLFile($rejectedPath)], 413, 'vượt giới hạn tải lên'];

        foreach ($failures as [$case, $fields, $expectedStatus, $message]) {
            [$status, $headers, $body] = request($url, $fields, $case);
            assertHttpTest($status === $expectedStatus, "$case returned HTTP $status, expected $expectedStatus.");
            assertHttpTest($headers['content-type'] === 'text/html; charset=UTF-8', "$case did not return HTML.");
            assertHttpTest(!isset($headers['content-disposition']), "$case returned a download.");
            assertHttpTest(str_contains($body, $message), "$case did not show the expected Vietnamese message.");
            assertHttpTest(scandir($workRoot) === ['.', '..'], "$case left temporary files.");
        }
    } finally {
        fclose($largeFile);
    }

    $calls = file($scratch . '/calls.txt', FILE_IGNORE_NEW_LINES);
    assertHttpTest(count($calls) === 6, 'Unexpected number of conversion calls.');
    assertHttpTest(count(array_unique($calls)) === count($calls), 'Conversion directories were reused.');
    echo "PDF to MusicXML HTTP tests passed.\n";
} catch (Throwable $exception) {
    if (is_file($log)) {
        fwrite(STDERR, file_get_contents($log));
    }
    throw $exception;
} finally {
    if (is_resource($socket)) {
        fclose($socket);
    }
    if (is_resource($process)) {
        proc_terminate($process);
        proc_close($process);
    }
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($scratch, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($entries as $entry) {
        $entry->isDir() && !$entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    unset($entries);
    rmdir($scratch);
}
