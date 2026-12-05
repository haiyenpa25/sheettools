<?php

declare(strict_types=1);

function runFakeAudiveris(string $mode, array $arguments): void
{
    $workDir = getcwd();
    $expected = [
        '-batch',
        '-transcribe',
        '-export',
        '-constant', 'org.audiveris.omr.sheet.BookManager.useCompression=false',
        '-constant', 'org.audiveris.omr.sheet.BookManager.useOpus=false',
        '-output', $workDir,
        '--', dirname($workDir) . DIRECTORY_SEPARATOR . 'score input.pdf',
    ];
    if ($arguments !== $expected || !is_file($expected[count($expected) - 1])) {
        exit(70);
    }

    switch ($mode) {
        case 'success':
            mkdir('movements');
            file_put_contents('movement 1.musicxml', '<score-partwise/>');
            file_put_contents('movements/movement 2.xml', '<score-partwise/>');
            file_put_contents('ignored.mxl', '');
            file_put_contents('ignored.omr', '');
            exit(0);
        case 'failure':
            exit(23);
        case 'timeout':
            file_put_contents('started', '');
            sleep(4);
            exit(0);
        default:
            exit(71);
    }
}

if (($argv[1] ?? null) === '--fake-audiveris') {
    runFakeAudiveris($argv[2], array_slice($argv, 3));
}

require_once __DIR__ . '/../src/Audiveris.php';

function expectAudiverisError(callable $run, string $expectedMessage): void
{
    try {
        $run();
    } catch (RuntimeException $error) {
        if ($error->getMessage() === $expectedMessage) {
            return;
        }
        throw new RuntimeException('Unexpected error: ' . $error->getMessage(), 0, $error);
    }
    throw new RuntimeException('Expected an error: ' . $expectedMessage);
}

$testDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'SheetTools Audiveris ' . bin2hex(random_bytes(8));
if (!mkdir($testDir)) {
    throw new RuntimeException('Could not create the Audiveris test directory.');
}
$testDir = realpath($testDir);
$workDir = $testDir . DIRECTORY_SEPARATOR . 'working output';
$pdfPath = $testDir . DIRECTORY_SEPARATOR . 'score input.pdf';
$fixture = $testDir . DIRECTORY_SEPARATOR . 'fake Audiveris.php';
$originalPath = getenv('SHEETTOOLS_AUDIVERIS_PATH');

try {
    mkdir($workDir);
    file_put_contents($pdfPath, '%PDF-1.4');
    copy(__FILE__, $fixture);
    $run = static function (string $mode, float $timeout = 10.0) use ($fixture, $pdfPath, $workDir): array {
        return transcribeWithAudiveris([PHP_BINARY, $fixture, '--fake-audiveris', $mode], $pdfPath, $workDir, $timeout);
    };

    putenv('SHEETTOOLS_AUDIVERIS_PATH');
    expectAudiverisError(
        static fn () => transcribePdf($pdfPath, $workDir),
        'SHEETTOOLS_AUDIVERIS_PATH is not configured.'
    );

    putenv('SHEETTOOLS_AUDIVERIS_PATH=' . $testDir . DIRECTORY_SEPARATOR . 'missing executable.exe');
    expectAudiverisError(
        static fn () => transcribePdf($pdfPath, $workDir),
        'SHEETTOOLS_AUDIVERIS_PATH must point to an absolute executable file.'
    );

    // An XML file outside the supplied output directory must not be returned.
    file_put_contents($testDir . DIRECTORY_SEPARATOR . 'outside.xml', '<score-partwise/>');
    $expected = [
        $workDir . DIRECTORY_SEPARATOR . 'movement 1.musicxml',
        $workDir . DIRECTORY_SEPARATOR . 'movements' . DIRECTORY_SEPARATOR . 'movement 2.xml',
    ];
    if ($run('success') !== $expected) {
        throw new RuntimeException('The result did not contain exactly the two MusicXML exports.');
    }

    expectAudiverisError(static fn () => $run('failure'), 'Audiveris exited with code 23.');

    $startedAt = hrtime(true);
    expectAudiverisError(static fn () => $run('timeout', 0.75), 'Audiveris timed out.');
    if (!is_file($workDir . DIRECTORY_SEPARATOR . 'started') || hrtime(true) - $startedAt >= 3_000_000_000) {
        throw new RuntimeException('The fake process did not start and terminate before its natural exit.');
    }

    echo "Audiveris tests passed.\n";
} finally {
    putenv($originalPath === false ? 'SHEETTOOLS_AUDIVERIS_PATH' : 'SHEETTOOLS_AUDIVERIS_PATH=' . $originalPath);
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($testDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $file) {
        if ($file->isDir()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($testDir);
}
