<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/MusicXml.php';

function expectInvalidMusicXml(array $paths, string $case): void
{
    try {
        readMusicXml($paths);
    } catch (UnexpectedValueException) {
        return;
    }

    throw new RuntimeException("Expected UnexpectedValueException for $case.");
}

$workDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sheettools musicxml ' . bin2hex(random_bytes(8));
if (!mkdir($workDir)) {
    throw new RuntimeException('Cannot create the test directory.');
}

$partList = '<part-list><score-part id="P1"><part-name>Piano</part-name></score-part></part-list>';
$pitch = '<note><pitch><step>C</step><octave>4</octave></pitch><duration>1</duration></note>';
$rest = '<note><rest/><duration>1</duration></note>';
$partwise = "<score-partwise version=\"4.0\">$partList"
    . "<part id=\"P1\"><measure number=\"1\">$pitch</measure></part></score-partwise>";
$timewise = "<score-timewise version=\"4.0\">$partList"
    . "<measure number=\"1\"><part id=\"P1\">$rest</part></measure></score-timewise>";

$validExports = [
    'partwise.musicxml' => "\xEF\xBB\xBF<?xml version=\"1.0\"?>\r\n$partwise\r\n",
    'timewise.xml' => "<?xml version=\"1.0\"?>\n$timewise\n",
    'external-dtd.xml' => "<!DOCTYPE score-partwise SYSTEM \"musicxml.dtd\">\n$partwise",
    'external-title.xml' => '<!DOCTYPE score-partwise [<!ENTITY title SYSTEM "title.txt">]>'
        . "<score-partwise><movement-title>&title;</movement-title>$partList"
        . "<part id=\"P1\"><measure number=\"1\">$pitch</measure></part></score-partwise>",
];
$invalidExports = [
    'malformed.xml' => '<score-partwise><part></score-partwise>',
    'wrong-root.xml' => "<document>$partwise</document>",
    'empty-score.xml' => '<score-partwise><part><measure number="1"/></part></score-partwise>',
    'empty-timewise.xml' => '<score-timewise><measure number="1"><part/></measure></score-timewise>',
    'note-outside-measure.xml' => "<score-partwise><part>$pitch<measure/></part></score-partwise>",
    'empty-file.xml' => '',
];

$paths = [];
try {
    foreach ($validExports + $invalidExports as $name => $xml) {
        $path = $workDir . DIRECTORY_SEPARATOR . $name;
        if (file_put_contents($path, $xml) !== strlen($xml)) {
            throw new RuntimeException("Cannot write fixture $name.");
        }
        $paths[$name] = $path;
    }

    $externalLoads = 0;
    libxml_set_external_entity_loader(static function () use (&$externalLoads) {
        ++$externalLoads;
        return null;
    });
    try {
        foreach ($validExports as $name => $xml) {
            if (readMusicXml([$paths[$name]]) !== $xml) {
                throw new RuntimeException("MusicXML bytes changed for $name.");
            }
        }
    } finally {
        libxml_set_external_entity_loader(null);
    }
    if ($externalLoads !== 0) {
        throw new RuntimeException('The XML parser tried to load an external resource.');
    }

    foreach ($invalidExports as $name => $xml) {
        expectInvalidMusicXml([$paths[$name]], $name);
    }
    expectInvalidMusicXml([], 'no exports');
    expectInvalidMusicXml([$workDir . DIRECTORY_SEPARATOR . 'missing.xml'], 'missing file');
    expectInvalidMusicXml([$paths['partwise.musicxml'], $paths['timewise.xml']], 'multiple exports');

    echo "MusicXmlTest passed.\n";
} finally {
    foreach ($paths as $path) {
        unlink($path);
    }
    rmdir($workDir);
}
