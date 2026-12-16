<?php

namespace App\Services\IdScan;

/**
 * Looks for the school's printed text (for example "LAGUNA COLLEGE") in the OCR lines.
 * Pure logic: the settings come through the constructor, so no app or database is needed to test it.
 */
final class SchoolTextDetector
{
    /** @var list<string> normalized phrases */
    private array $phrases;

    /** @param list<string> $phrases */
    public function __construct(
        array $phrases,
        private float $minSimilarity,   // 0-100
        private float $minConfidence,   // 0-1
    ) {
        $this->phrases = array_values(array_filter(
            array_map(fn (string $p) => Names::norm($p), $phrases),
            fn (string $p) => $p !== ''
        ));
    }

    public static function fromConfig(): self
    {
        $c = config('verifigate.school');

        return new self(
            (array) $c['id_text'],
            (float) $c['id_text_min_similarity'],
            (float) $c['id_text_min_confidence'],
        );
    }

    /**
     * @param array<int, array{text: string, confidence: float}> $lines
     * @return array{found: bool, similarity: float, confidence: float}
     */
    public function check(array $lines): array
    {
        $best = ['found' => false, 'similarity' => 0.0, 'confidence' => 0.0];

        foreach ($this->candidates($lines) as [$text, $confidence]) {
            if ($confidence < $this->minConfidence) {
                continue;
            }
            $similarity = $this->similarity($text);
            if ($similarity > $best['similarity']) {
                $best = ['found' => false, 'similarity' => $similarity, 'confidence' => $confidence];
            }
        }

        $best['found'] = $best['similarity'] > 0 && $best['similarity'] >= $this->minSimilarity;

        return $best;
    }

    /**
     * Every line, plus every pair of adjacent lines (OCR sometimes splits a phrase in two).
     *
     * @param array<int, array{text: string, confidence: float}> $lines
     * @return iterable<array{0: string, 1: float}>
     */
    private function candidates(array $lines): iterable
    {
        $lines = array_values($lines);

        foreach ($lines as $i => $line) {
            yield [$line['text'], (float) $line['confidence']];

            if (isset($lines[$i + 1])) {
                yield [
                    $line['text'] . ' ' . $lines[$i + 1]['text'],
                    (float) min($line['confidence'], $lines[$i + 1]['confidence']),
                ];
            }
        }
    }

    /** Best similarity (0-100) between any phrase and any run of words in the text. */
    private function similarity(string $text): float
    {
        $words = array_values(array_filter(explode(' ', Names::norm($text)), fn ($w) => $w !== ''));
        $best = 0.0;

        foreach ($this->phrases as $phrase) {
            $n = count(explode(' ', $phrase));
            // One word fewer or more than the phrase, so merged or split words still match
            for ($size = max(1, $n - 1); $size <= $n + 1; $size++) {
                for ($i = 0; $i + $size <= count($words); $i++) {
                    $window = implode(' ', array_slice($words, $i, $size));
                    $best = max($best, Names::ratio($window, $phrase));
                }
            }
        }

        return $best;
    }
}
