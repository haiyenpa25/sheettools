<?php

declare(strict_types=1);

/**
 * @throws UnexpectedValueException If the export is missing, ambiguous, or unusable.
 */
function readMusicXml(array $exportPaths): string
{
    if (count($exportPaths) !== 1) {
        throw new UnexpectedValueException('Expected exactly one MusicXML export.');
    }

    $path = $exportPaths[array_key_first($exportPaths)];
    if (!is_string($path) || !is_file($path)) {
        throw new UnexpectedValueException('MusicXML export file is missing.');
    }

    $xml = @file_get_contents($path);
    if ($xml === false || $xml === '') {
        throw new UnexpectedValueException('MusicXML export file is unreadable or empty.');
    }

    $document = new DOMDocument();
    $document->resolveExternals = false;
    $document->substituteEntities = false;
    $document->validateOnParse = false;
    if (!$document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
        throw new UnexpectedValueException('MusicXML export is malformed.');
    }

    // A MusicXML rest is also represented by a note element.
    $xpath = new DOMXPath($document);
    $hasNotes = $xpath->evaluate(
        'boolean(/score-partwise/part/measure/note | /score-timewise/measure/part/note)'
    );
    if (!$hasNotes) {
        throw new UnexpectedValueException('MusicXML export contains no playable score.');
    }

    return $xml;
}
