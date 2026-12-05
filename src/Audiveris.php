<?php

declare(strict_types=1);

/**
 * @return list<string> Absolute paths to the uncompressed MusicXML exports.
 */
function transcribePdf(string $pdfPath, string $workDir): array
{
    $executable = getenv('SHEETTOOLS_AUDIVERIS_PATH');
    if ($executable === false || $executable === '') {
        throw new RuntimeException('SHEETTOOLS_AUDIVERIS_PATH is not configured.');
    }

    $absolutePath = DIRECTORY_SEPARATOR === '\\'
        ? preg_match('~^(?:[a-z]:/|//)~i', str_replace('\\', '/', $executable)) === 1
        : str_starts_with($executable, '/');
    if (!$absolutePath || !is_file($executable) || !is_executable($executable)) {
        throw new RuntimeException('SHEETTOOLS_AUDIVERIS_PATH must point to an absolute executable file.');
    }

    return transcribeWithAudiveris([$executable], $pdfPath, $workDir, 120.0);
}

/**
 * @internal The launcher and deadline can be substituted for process tests.
 * @param list<string> $launcher
 * @return list<string>
 */
function transcribeWithAudiveris(array $launcher, string $pdfPath, string $workDir, float $timeoutSeconds): array
{
    $outputDir = realpath($workDir);
    if ($outputDir === false || !is_dir($outputDir)) {
        throw new RuntimeException('The Audiveris working directory does not exist.');
    }

    $command = array_merge($launcher, [
        '-batch',
        '-transcribe',
        '-export',
        '-constant', 'org.audiveris.omr.sheet.BookManager.useCompression=false',
        '-constant', 'org.audiveris.omr.sheet.BookManager.useOpus=false',
        '-output', $outputDir,
        '--', $pdfPath,
    ]);

    if (!function_exists('proc_open')) {
        throw new RuntimeException('PHP process execution is unavailable.');
    }

    // Redirect streams to avoid blocking on a full stdout or stderr pipe.
    $nullDevice = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['file', $nullDevice, 'r'],
        1 => ['file', $nullDevice, 'w'],
        2 => ['file', $nullDevice, 'w'],
    ];
    $process = @proc_open($command, $descriptors, $pipes, $outputDir, null, ['bypass_shell' => true]);
    if ($process === false) {
        throw new RuntimeException('Could not start Audiveris.');
    }

    try {
        $deadline = hrtime(true) + $timeoutSeconds * 1_000_000_000;
        while (true) {
            $status = proc_get_status($process);
            if (!$status['running']) {
                // PHP versions before 8.3 may only report the exit code once.
                $exitCode = $status['exitcode'];
                break;
            }
            if (hrtime(true) >= $deadline) {
                proc_terminate($process, 9);
                throw new RuntimeException('Audiveris timed out.');
            }
            usleep(20_000);
        }
    } finally {
        proc_close($process);
    }

    if ($exitCode !== 0) {
        throw new RuntimeException("Audiveris exited with code {$exitCode}.");
    }

    $exports = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($outputDir, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (!$file->isLink() && $file->isFile() && in_array(strtolower($file->getExtension()), ['xml', 'musicxml'], true)) {
            $exports[] = $file->getPathname();
        }
    }
    sort($exports, SORT_STRING);

    return $exports;
}
