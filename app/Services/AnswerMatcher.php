<?php

namespace App\Services;

use App\Models\Answer;
use Illuminate\Support\Collection;

class AnswerMatcher
{
    /**
     * Find a matching answer from a collection using fuzzy matching.
     */
    public function match(string $input, Collection $answers): ?Answer
    {
        $input = trim($input);
        $inputLower = strtolower($input);
        $inputNormalized = $this->normalize($input);

        // 1. Exact match against full text (case-insensitive)
        foreach ($answers as $answer) {
            if (strtolower($answer->text) === $inputLower) {
                return $answer;
            }
        }

        // 2. Exact match against display_text
        foreach ($answers as $answer) {
            if (strtolower($answer->display_text) === $inputLower) {
                return $answer;
            }
        }

        // 3. Normalized match (including spaceless & Roman numeral equivalence for fast typing)
        $inputCompact = str_replace(' ', '', $inputNormalized);
        foreach ($answers as $answer) {
            foreach ([$answer->text, $answer->display_text] as $target) {
                $targetNorm = $this->normalize($target);
                if ($targetNorm === $inputNormalized) {
                    return $answer;
                }
                $targetCompact = str_replace(' ', '', $targetNorm);
                if (strlen($inputCompact) >= 5 && $inputCompact === $targetCompact) {
                    return $answer;
                }
            }
        }

        // 4. Containment match (minimum length 4 to avoid false positives)
        foreach ($answers as $answer) {
            $answerNorm = $this->normalize($answer->text);
            $displayNorm = $this->normalize($answer->display_text);

            foreach ([$answerNorm, $displayNorm] as $targetNorm) {
                if (str_contains($inputNormalized, $targetNorm) || str_contains($targetNorm, $inputNormalized)) {
                    $shorter = strlen($inputNormalized) < strlen($targetNorm) ? $inputNormalized : $targetNorm;
                    if (strlen($shorter) >= 4) {
                        return $answer;
                    }
                }
            }
        }

        // 5. Similarity match using Levenshtein distance (checks both article-stripped and full cleaned forms
        // so typos in leading articles like "Tye Matrux" still match "The Matrix")
        $inputClean = $this->clean($input);
        $bestMatch = null;
        $bestRatio = PHP_FLOAT_MAX;

        foreach ($answers as $answer) {
            foreach ([$answer->text, $answer->display_text] as $target) {
                $pairs = [
                    [$inputNormalized, $this->normalize($target)],
                    [$inputClean, $this->clean($target)],
                ];

                foreach ($pairs as [$a, $b]) {
                    if ($a === '' || $b === '') {
                        continue;
                    }

                    $maxLen = max(strlen($a), strlen($b));
                    $distance = @levenshtein($a, $b);
                    if ($distance < 0) {
                        continue;
                    }

                    $maxDistance = match (true) {
                        $maxLen <= 5 => 1,
                        $maxLen <= 10 => 2,
                        $maxLen <= 18 => 3,
                        default => 4,
                    };

                    $ratio = $distance / $maxLen;
                    if ($distance <= $maxDistance && $ratio <= 0.30 && $ratio < $bestRatio) {
                        $bestRatio = $ratio;
                        $bestMatch = $answer;
                    }
                }
            }
        }

        return $bestMatch;
    }

    /**
     * Lowercase and strip punctuation/extra whitespace while keeping leading articles.
     */
    public function clean(string $text): string
    {
        $text = strtolower(trim($text));
        $text = preg_replace('/[^\w\s]/', '', $text);
        $text = preg_replace('/\s+/', ' ', $text);

        $romanMap = [
            '/\bii\b/' => '2',
            '/\biii\b/' => '3',
            '/\biv\b/' => '4',
            '/\bvi\b/' => '6',
            '/\bvii\b/' => '7',
            '/\bviii\b/' => '8',
            '/\bix\b/' => '9',
        ];
        $text = preg_replace(array_keys($romanMap), array_values($romanMap), $text);

        return trim($text);
    }

    /**
     * Normalize a string for matching (lowercase, remove articles, remove punctuation).
     */
    public function normalize(string $text): string
    {
        $text = strtolower(trim($text));
        
        $articles = [
            'the ', 'a ', 'an ', 'el ', 'la ', 'los ', 'las ', 
            'le ', 'les ', 'der ', 'die ', 'das '
        ];

        foreach ($articles as $article) {
            if (str_starts_with($text, $article)) {
                $text = substr($text, strlen($article));
                break;
            }
        }

        $text = preg_replace('/[^\w\s]/', '', $text);
        $text = preg_replace('/\s+/', ' ', $text);

        // Normalize common Roman numerals (word-bounded) so "Godfather 2" matches "Godfather II"
        $romanMap = [
            '/\bii\b/' => '2',
            '/\biii\b/' => '3',
            '/\biv\b/' => '4',
            '/\bvi\b/' => '6',
            '/\bvii\b/' => '7',
            '/\bviii\b/' => '8',
            '/\bix\b/' => '9',
        ];
        $text = preg_replace(array_keys($romanMap), array_values($romanMap), $text);

        return trim($text);
    }
}
