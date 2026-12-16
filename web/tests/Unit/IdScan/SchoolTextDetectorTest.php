<?php

use App\Services\IdScan\SchoolTextDetector;

function schoolTextDetector(array $phrases = ['LAGUNA COLLEGE']): SchoolTextDetector
{
    return new SchoolTextDetector($phrases, 90.0, 0.6);
}

function schoolTextLine(string $text, float $confidence = 0.95): array
{
    return ['text' => $text, 'confidence' => $confidence];
}

it('finds the school text on its own line', function () {
    $r = schoolTextDetector()->check([schoolTextLine('LAGUNA COLLEGE')]);

    expect($r['found'])->toBeTrue()->and($r['similarity'])->toBe(100.0);
});

it('finds the school text inside a longer line', function () {
    $r = schoolTextDetector()->check([schoolTextLine('LAGUNA COLLEGE SAN PABLO CITY')]);

    expect($r['found'])->toBeTrue();
});

it('ignores letter case', function () {
    expect(schoolTextDetector()->check([schoolTextLine('Laguna College')])['found'])->toBeTrue();
});

it('tolerates a small OCR slip', function () {
    $r = schoolTextDetector()->check([schoolTextLine('LAGUNA COLEGE')]);

    expect($r['found'])->toBeTrue()->and($r['similarity'])->toBeGreaterThanOrEqual(90.0);
});

it('finds the text when OCR splits it across two lines', function () {
    $r = schoolTextDetector()->check([schoolTextLine('LAGUNA'), schoolTextLine('COLLEGE')]);

    expect($r['found'])->toBeTrue();
});

it('finds the text when OCR merges the two words', function () {
    expect(schoolTextDetector()->check([schoolTextLine('LAGUNACOLLEGE')])['found'])->toBeTrue();
});

it('ignores the text when the OCR confidence is too low', function () {
    $r = schoolTextDetector()->check([schoolTextLine('LAGUNA COLLEGE', 0.5)]);

    expect($r['found'])->toBeFalse()->and($r['similarity'])->toBe(0.0);
});

it('does not find the text on another kind of ID', function () {
    $r = schoolTextDetector()->check([
        schoolTextLine('REPUBLIC OF THE PHILIPPINES'),
        schoolTextLine('PAMBANSANG PAGKAKAKILANLAN'),
        schoolTextLine('LAST NAME'),
    ]);

    expect($r['found'])->toBeFalse();
});

it('does not accept a different school name', function () {
    expect(schoolTextDetector()->check([schoolTextLine('LAGUNA STATE COLLEGE')])['found'])->toBeFalse();
});

it('accepts any configured phrase', function () {
    $detector = schoolTextDetector(['LAGUNA COLLEGE', 'SAMPLE SCHOOL']);

    expect($detector->check([schoolTextLine('SAMPLE SCHOOL')])['found'])->toBeTrue();
});

it('reports the best match and its confidence', function () {
    $r = schoolTextDetector()->check([schoolTextLine('SAN PABLO CITY', 0.9), schoolTextLine('LAGUNA COLLEGE', 0.88)]);

    expect($r['similarity'])->toBe(100.0)->and($r['confidence'])->toBe(0.88);
});

it('finds nothing when no phrase is configured', function () {
    expect(schoolTextDetector([])->check([schoolTextLine('LAGUNA COLLEGE')])['found'])->toBeFalse();
});

it('finds nothing in an empty read', function () {
    expect(schoolTextDetector()->check([])['found'])->toBeFalse();
});
