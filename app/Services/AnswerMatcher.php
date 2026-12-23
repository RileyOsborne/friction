<?php

namespace App\Services;

use App\Models\Answer;
use Illuminate\Support\Collection;

class AnswerMatcher
{
    public const AUTO_MATCH_THRESHOLD = 0.72;
    public const SUGGEST_THRESHOLD = 0.46;

    /**
     * Common stopwords ignored during token-set / uniqueness scoring.
     *
     * @var array<int, string>
     */
    private const STOPWORDS = [
        'the', 'a', 'an', 'of', 'in', 'on', 'at', 'to', 'for', 'by', 'with',
        'from', 'and', 'or', 'is', 'are', 'was', 'were', 'be', 'been', 'being',
        'it', 'its', 'that', 'this', 'these', 'those', 'into', 'out', 'up', 'down',
        'about', 'over', 'under', 'as', 'my', 'your', 'our', 'their', 'his', 'her',
        'you', 'we', 'they', 'he', 'she', 'who', 'what', 'when', 'where', 'why', 'how',
        'getting', 'get', 'got', 'having', 'have', 'has', 'had', 'doing', 'do', 'does',
        'song', 'movie', 'film', 'show', 'episode', 'game', 'team', 'city', 'state', 'country',
        'people', 'person', 'thing', 'things', 'time', 'day', 'year', 'way', 'most',
    ];

    /**
     * Built-in universal phrase/abbreviation expansions applied during normalization.
     *
     * @var array<string, string>
     */
    private const PHRASE_SYNONYMS = [
        '/\bu\.?\s*s\.?\s*a\.?\b/' => 'united states',
        '/\bu\.?\s*s\.?\b/' => 'united states',
        '/\bamerica\b/' => 'united states',
        '/\bu\.?\s*k\.?\b/' => 'united kingdom',
        '/\bgreat britain\b/' => 'united kingdom',
        '/\bbritain\b/' => 'united kingdom',
        '/\bnyc\b/' => 'new york city',
        '/\bvegas\b/' => 'las vegas',
        '/\bphilly\b/' => 'philadelphia',
        '/\bsf\b/' => 'san francisco',
        '/\bla\b/' => 'los angeles',
        '/\bdc\b/' => 'washington dc',
        '/\bps1\b/' => 'playstation 1',
        '/\bps2\b/' => 'playstation 2',
        '/\bps3\b/' => 'playstation 3',
        '/\bps4\b/' => 'playstation 4',
        '/\bps5\b/' => 'playstation 5',
        '/\bn64\b/' => 'nintendo 64',
        '/\bsnes\b/' => 'super nintendo',
        '/\bgba\b/' => 'game boy advance',
        '/\bxmas\b/' => 'christmas',
        '/\bgreenbay\b/' => 'green bay',
        '/\bsixers\b/' => '76ers',
        '/\bniners\b/' => '49ers',
        '/\bst\b/' => 'saint',
        '/\bmt\b/' => 'mount',
        '/\btelevision\b/' => 'tv',
        '/\bcell\s*phone\b/' => 'electronics',
        '/\bsmart\s*phone\b/' => 'electronics',
        '/\bphone\b/' => 'electronics',
        '/\blaptop\b/' => 'electronics',
        '/\bcomputer\b/' => 'electronics',
        '/\bclothes\b/' => 'clothing',
        '/\bbooze\b/' => 'alcohol',
        '/\bliquor\b/' => 'alcohol',
    ];

    /**
     * Console/edition qualifiers that distinguish separate items (e.g. "Wii" vs "Wii U").
     *
     * @var array<int, string>
     */
    private const EDITION_QUALIFIERS = ['u', 'xl', 'lite', 'pro', 'advance', 'color', 'pocket', 'mini', 'ds', '3ds'];

    /**
     * Find the best confident matching answer from a collection.
     */
    public function match(string $input, Collection $answers): ?Answer
    {
        $ranked = $this->scoreCandidates($input, $answers);
        if (empty($ranked)) {
            return null;
        }

        $top = $ranked[0];
        if ($top['score'] < self::AUTO_MATCH_THRESHOLD) {
            return null;
        }

        // Ambiguity guard: for moderate-confidence matches (< 0.80) where two answers are nearly tied,
        // hold back auto-match and let the GM decide via suggestion chips.
        // For strong matches (>= 0.80) with near-ties (e.g. "Ornaments" matching #12 and #15),
        // prefer the more prominent (lower position) entry!
        if (isset($ranked[1]) && $top['score'] < 0.80 && ($top['score'] - $ranked[1]['score']) < 0.04) {
            return null;
        }

        return $top['answer'];
    }

    /**
     * Return up to $limit borderline/runner-up suggested matches for the GM console.
     *
     * @return array<int, array{answer: Answer, score: float, reason: string}>
     */
    public function suggestTop(string $input, Collection $answers, int $limit = 2): array
    {
        $ranked = $this->scoreCandidates($input, $answers);
        return array_slice(
            array_values(array_filter($ranked, fn (array $r) => $r['score'] >= self::SUGGEST_THRESHOLD)),
            0,
            $limit
        );
    }

    /**
     * Return a borderline suggested match for the GM console (when auto-match returned null).
     *
     * @return array{answer: Answer, score: float, reason: string}|null
     */
    public function suggest(string $input, Collection $answers): ?array
    {
        $ranked = $this->scoreCandidates($input, $answers);
        if (empty($ranked)) {
            return null;
        }

        $top = $ranked[0];
        if ($top['score'] >= self::SUGGEST_THRESHOLD) {
            return $top;
        }

        return null;
    }

    /**
     * Score and rank all candidate answers for the given input.
     *
     * @return array<int, array{answer: Answer, score: float, reason: string}>
     */
    public function scoreCandidates(string $input, Collection $answers): array
    {
        $rawInput = trim($input);
        if ($rawInput === '' || $answers->isEmpty()) {
            return [];
        }

        $inputLower = mb_strtolower($this->foldAccents($rawInput));
        $inputClean = $this->clean($rawInput);
        $inputNorm = $this->normalize($rawInput);
        $inputExpanded = $this->expandSynonyms($inputNorm);
        $inputCompact = str_replace(' ', '', $inputExpanded);
        $inputIsPureNumber = (bool) preg_match('/^\d+$/', $inputClean);

        if ($inputClean === '') {
            return [];
        }

        // Pre-compute category-wide document frequency (IDF) for stemmed content tokens
        $df = [];
        $answerMeta = [];
        $n = $answers->count();

        foreach ($answers as $answer) {
            $variants = $this->buildTargetVariants($answer);
            $allTokens = [];
            foreach ($variants as $v) {
                foreach ($v['stems'] as $st) {
                    $allTokens[$st] = true;
                }
            }
            foreach (array_keys($allTokens) as $st) {
                $df[$st] = ($df[$st] ?? 0) + 1;
            }
            $answerMeta[$answer->id ?? spl_object_id($answer)] = $variants;
        }

        $idf = [];
        foreach ($df as $st => $count) {
            $idf[$st] = log(($n + 1.0) / ($count + 0.5)) + 0.35;
        }
        $maxPossibleIdf = log(($n + 1.0) / 1.5) + 0.35;

        $inputStems = $this->contentStems($inputExpanded);
        $inputNumbers = $this->extractEditionNumbers($inputExpanded);
        $inputQualifiers = $this->extractEditionQualifiers($inputExpanded);

        $scored = [];

        foreach ($answers as $answer) {
            $key = $answer->id ?? spl_object_id($answer);
            $variants = $answerMeta[$key];

            $bestScore = 0.0;
            $bestReason = '';

            // --- STRICT NUMERIC PROTECTION ---
            $primaryClean = $variants[0]['clean'];
            $targetIsPureNumber = (bool) preg_match('/^\d+$/', $primaryClean);

            if ($inputIsPureNumber || $targetIsPureNumber) {
                // Only exact numeric equality (on primary text or explicit alias) is ever allowed!
                foreach ($variants as $v) {
                    if ($v['kind'] === 'context') {
                        continue;
                    }
                    if ($v['clean'] === $inputClean) {
                        $bestScore = 1.0;
                        $bestReason = 'exact_number';
                        break;
                    }
                    // Allow standalone number match inside a date/title ONLY if input is pure number and matches alias
                    if ($inputIsPureNumber && $v['kind'] === 'alias' && $v['clean'] === $inputClean) {
                        $bestScore = 0.98;
                        $bestReason = 'alias_number';
                        break;
                    }
                }
                if ($bestScore > 0.0) {
                    $scored[] = ['answer' => $answer, 'score' => $bestScore, 'reason' => $bestReason];
                }
                continue;
            }

            // Extract target edition numbers & qualifiers from the primary stripped expanded title
            $primaryStripped = $variants[1]['expanded'] ?? $variants[0]['expanded'];
            $targetNumbers = $this->extractEditionNumbers($primaryStripped);
            $targetQualifiers = $this->extractEditionQualifiers($primaryStripped);
            $editionPenalty = $this->computeEditionPenalty($inputNumbers, $targetNumbers, $inputQualifiers, $targetQualifiers);

            foreach ($variants as $v) {
                $isContext = $v['kind'] === 'context';
                $vScale = $isContext ? 0.90 : 1.0;

                // Signal A: Exact / Normalized / Alias / Spaceless match
                if ($v['lower'] === $inputLower || $v['clean'] === $inputClean) {
                    $score = ($v['kind'] === 'full' || $v['kind'] === 'stripped' || $v['kind'] === 'alias') ? 1.0 : 0.96;
                    $score = max(0.0, $score * $vScale - ($v['kind'] === 'alias' ? 0.0 : $editionPenalty));
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestReason = 'exact_' . $v['kind'];
                    }
                    continue;
                }

                if ($v['expanded'] === $inputExpanded && $inputExpanded !== '') {
                    $score = max(0.0, 0.97 * $vScale - ($v['kind'] === 'alias' ? 0.0 : $editionPenalty));
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestReason = 'normalized_' . $v['kind'];
                    }
                    continue;
                }

                if (strlen($inputCompact) >= 5 && $v['compact'] === $inputCompact) {
                    $score = max(0.0, 0.95 * $vScale - ($v['kind'] === 'alias' ? 0.0 : $editionPenalty));
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestReason = 'compact_' . $v['kind'];
                    }
                    continue;
                }

                // Signal B: Word-aligned spaceless compound / substring containment
                // e.g. "greenbay" inside "green bay packers", "charlie brown" inside "a charlie brown christmas"
                if (strlen($inputCompact) >= 5 && $this->matchesWordAlignedCompact($inputCompact, $v['words'])) {
                    $lenRatio = strlen($inputCompact) / max(1, strlen($v['compact']));
                    $score = max(0.0, (0.86 + 0.08 * min(1.0, $lenRatio)) * $vScale - $editionPenalty);
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestReason = 'compound_' . $v['kind'];
                    }
                }

                // Exact whole-phrase containment (word-bounded, respects edition penalty;
                // skip context-only parentheticals like "(France)" when input has extra words like "Paris, France")
                if (
                    !$isContext
                    && strlen($inputExpanded) >= 4
                    && strlen($v['expanded']) >= 4
                    && (
                        preg_match('/\b' . preg_quote($inputExpanded, '/') . '\b/', $v['expanded'])
                        || preg_match('/\b' . preg_quote($v['expanded'], '/') . '\b/', $inputExpanded)
                    )
                ) {
                    $shorter = min(strlen($inputExpanded), strlen($v['expanded']));
                    $longer = max(strlen($inputExpanded), strlen($v['expanded']));
                    // Require meaningful length OR high-IDF distinctive words so "christmas" alone never triggers
                    $matchedStems = $this->contentStems(strlen($inputExpanded) <= strlen($v['expanded']) ? $inputExpanded : $v['expanded']);
                    $hasDistinctive = $this->hasHighIdfStem($matchedStems, $idf, $maxPossibleIdf);
                    if ($hasDistinctive || ($shorter / $longer) >= 0.65) {
                        $score = max(0.0, (0.82 + 0.11 * ($shorter / $longer)) * $vScale - $editionPenalty);
                        if ($score > $bestScore) {
                            $bestScore = $score;
                            $bestReason = 'phrase_' . $v['kind'];
                        }
                    }
                }

                // Signal C: Category-aware IDF-weighted token + stem + per-token fuzzy match
                if (!empty($inputStems) && !empty($v['stems'])) {
                    $tokenScore = $this->scoreTokenOverlap($inputStems, $v['stems'], $idf, $maxPossibleIdf);
                    $tokenScore = max(0.0, $tokenScore * $vScale - $editionPenalty);
                    if ($tokenScore > $bestScore) {
                        $bestScore = $tokenScore;
                        $bestReason = 'tokens_' . $v['kind'];
                    }
                }

                // Signal D: Full-string Levenshtein similarity (for multi-char typos like "Tye Matrux", "starey nught", "Furbee")
                if ($v['kind'] !== 'context') {
                    foreach ([[$inputExpanded, $v['expanded']], [$inputClean, $v['clean']]] as [$a, $b]) {
                        if ($a === '' || $b === '') {
                            continue;
                        }
                        $maxLen = max(strlen($a), strlen($b));
                        if ($maxLen < 4) {
                            continue;
                        }
                        $dist = @levenshtein($a, $b);
                        if ($dist < 0) {
                            continue;
                        }
                        $maxDist = match (true) {
                            $maxLen <= 5 => 1,
                            $maxLen <= 10 => 2,
                            $maxLen <= 18 => 3,
                            default => 4,
                        };
                        $ratio = $dist / $maxLen;
                        if ($dist <= $maxDist && $ratio <= 0.32) {
                            $levScore = max(0.0, (0.94 - $ratio * 0.75) - ($v['kind'] === 'alias' ? 0.0 : $editionPenalty));
                            if ($levScore > $bestScore) {
                                $bestScore = $levScore;
                                $bestReason = 'fuzzy_' . $v['kind'];
                            }
                        }
                    }
                }
            }

            if ($bestScore >= self::SUGGEST_THRESHOLD) {
                $scored[] = [
                    'answer' => $answer,
                    'score' => round($bestScore, 4),
                    'reason' => $bestReason,
                ];
            }
        }

        usort($scored, function (array $a, array $b) {
            // Treat scores within 0.03 as a functional tie and prefer the more prominent (lower position) list entry
            if (abs($b['score'] - $a['score']) < 0.03) {
                return ($a['answer']->position ?? 99) <=> ($b['answer']->position ?? 99);
            }
            return $b['score'] <=> $a['score'];
        });

        return $scored;
    }

    /**
     * Build structured candidate text variants for a single Answer.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildTargetVariants(Answer $answer): array
    {
        $variants = [];
        $seen = [];

        $add = function (string $text, string $kind) use (&$variants, &$seen) {
            $text = trim($text);
            if ($text === '') {
                return;
            }
            $lower = mb_strtolower($this->foldAccents($text));
            $dedupeKey = $kind . '|' . $lower;
            if (isset($seen[$dedupeKey])) {
                return;
            }
            $seen[$dedupeKey] = true;

            $clean = $this->clean($text);
            $norm = $this->normalize($text);
            $expanded = $this->expandSynonyms($norm);
            $words = $expanded !== '' ? explode(' ', $expanded) : [];

            $variants[] = [
                'kind' => $kind,
                'lower' => $lower,
                'clean' => $clean,
                'norm' => $norm,
                'expanded' => $expanded,
                'compact' => str_replace(' ', '', $expanded),
                'words' => $words,
                'stems' => $this->contentStems($expanded),
            ];
        };

        $full = $answer->text;
        $add($full, 'full');

        // Stripped of parenthetical metadata: "Nintendo Wii (Q4 2006)" -> "Nintendo Wii", "Frankfurt (Germany)" -> "Frankfurt"
        $stripped = trim((string) preg_replace('/\s*\([^)]*\)/', '', $full));
        if ($stripped !== '' && $stripped !== $full) {
            $add($stripped, 'stripped');
        }

        // Parenthetical contents as secondary context: "Mistletoe (Justin Bieber)" -> "Justin Bieber"
        if (preg_match_all('/\(([^)]+)\)/', $full, $matches)) {
            foreach ($matches[1] as $inside) {
                $inside = trim($inside);
                // Ignore pure year/quarter metadata like "Q4 2006" or "1994"
                if ($inside !== '' && !preg_match('/^(q[1-4]\s*)?\d{4}$/i', $inside)) {
                    $add($inside, 'context');
                }
            }
        }

        // City/State split: "Miami, FL" -> "Miami"
        if (preg_match('/^([^,]+),\s*[A-Za-z]{2}$/', $stripped ?: $full, $m)) {
            $add($m[1], 'segment');
        }

        // Show — "Episode" or "Item A / Item B" or "Item A & Item B" segments
        $baseForSplit = $stripped ?: $full;
        if (preg_match('/\s[—–-]\s/', $baseForSplit)) {
            foreach (preg_split('/\s[—–-]\s/', $baseForSplit) ?: [] as $seg) {
                $seg = trim($seg, " \t\n\r\0\x0B\"'");
                if (strlen($seg) >= 3) {
                    $add($seg, 'segment');
                }
            }
        }
        if (str_contains($baseForSplit, '/')) {
            foreach (explode('/', $baseForSplit) as $seg) {
                $seg = trim($seg);
                if (strlen($seg) >= 2) {
                    $add($seg, 'segment');
                }
            }
        }

        // Explicit per-answer aliases
        foreach ($answer->aliasList() as $alias) {
            $add($alias, 'alias');
        }

        return $variants;
    }

    /**
     * Check whether a spaceless compound string matches a contiguous slice of words in the target
     * (e.g. "greenbay" matches ["green", "bay"] in ["green", "bay", "packers"]).
     *
     * @param  array<int, string>  $targetWords
     */
    private function matchesWordAlignedCompact(string $inputCompact, array $targetWords): bool
    {
        $count = count($targetWords);
        for ($i = 0; $i < $count; $i++) {
            $acc = '';
            for ($j = $i; $j < $count; $j++) {
                $acc .= $targetWords[$j];
                if ($acc === $inputCompact) {
                    return true;
                }
                if (strlen($acc) >= strlen($inputCompact)) {
                    break;
                }
            }
        }

        return false;
    }

    /**
     * Score IDF-weighted token overlap with per-token typo tolerance (non-numeric tokens only).
     *
     * @param  array<int, string>  $inputStems
     * @param  array<int, string>  $targetStems
     * @param  array<string, float>  $idf
     */
    private function scoreTokenOverlap(array $inputStems, array $targetStems, array $idf, float $maxPossibleIdf): float
    {
        $inputTotalWeight = 0.0;
        $matchedWeight = 0.0;
        $matchedCount = 0;
        $maxMatchedIdf = 0.0;

        foreach ($inputStems as $inStem) {
            $inWeight = $idf[$inStem] ?? $maxPossibleIdf;
            $inputTotalWeight += $inWeight;

            $bestTokSim = 0.0;
            $bestMatchedTargetIdf = 0.0;

            foreach ($targetStems as $tStem) {
                if ($inStem === $tStem) {
                    $bestTokSim = 1.0;
                    $bestMatchedTargetIdf = max($bestMatchedTargetIdf, $idf[$tStem] ?? $maxPossibleIdf);
                    break;
                }

                // Never fuzzy-match pure-digit tokens
                if (ctype_digit($inStem) || ctype_digit($tStem)) {
                    continue;
                }

                // Prefix stem equivalence for longer words (e.g. "marri" vs "marriag", "christma" vs "christmas")
                if (strlen($inStem) >= 5 && strlen($tStem) >= 5 && (str_starts_with($tStem, $inStem) || str_starts_with($inStem, $tStem))) {
                    $prefixSim = 0.92;
                    if ($prefixSim > $bestTokSim) {
                        $bestTokSim = $prefixSim;
                        $bestMatchedTargetIdf = $idf[$tStem] ?? $maxPossibleIdf;
                    }
                    continue;
                }

                $maxLen = max(strlen($inStem), strlen($tStem));
                if ($maxLen < 4) {
                    continue;
                }

                $dist = @levenshtein($inStem, $tStem);
                if ($dist < 0) {
                    continue;
                }

                $allowedDist = $maxLen <= 6 ? 1 : 2;
                if ($dist <= $allowedDist && ($dist / $maxLen) <= 0.30) {
                    $sim = 0.88 - ($dist / $maxLen) * 0.35;
                    if ($sim > $bestTokSim) {
                        $bestTokSim = $sim;
                        $bestMatchedTargetIdf = $idf[$tStem] ?? $maxPossibleIdf;
                    }
                }
            }

            if ($bestTokSim > 0.0) {
                $matchedCount++;
                $matchedWeight += $inWeight * $bestTokSim;
                $maxMatchedIdf = max($maxMatchedIdf, $bestMatchedTargetIdf);
            }
        }

        if ($matchedCount === 0 || $inputTotalWeight <= 0.0) {
            return 0.0;
        }

        $inputCoverage = $matchedWeight / $inputTotalWeight;

        // Compute target recall too (helps rank more exact matches above looser partial matches)
        $targetTotalWeight = 0.0;
        foreach ($targetStems as $tStem) {
            $targetTotalWeight += ($idf[$tStem] ?? $maxPossibleIdf);
        }
        $targetRecall = $targetTotalWeight > 0.0 ? min(1.0, $matchedWeight / $targetTotalWeight) : 0.0;

        // Distinctiveness factor: if the ONLY matched tokens are generic/low-IDF (like "christmas" in 10 answers), cap score low!
        $distinctiveness = $maxPossibleIdf > 0 ? min(1.0, $maxMatchedIdf / $maxPossibleIdf) : 0.5;
        if ($distinctiveness < 0.55 && $targetRecall < 0.70) {
            return min(0.42, $inputCoverage * 0.45);
        }

        // Single short token (2-3 chars like "tv", "elf") must be an exact match with high distinctiveness
        if (count($inputStems) === 1 && strlen($inputStems[0]) <= 3) {
            if ($matchedCount === 1 && $inputCoverage >= 0.99 && $distinctiveness >= 0.70) {
                return 0.82 + 0.10 * $targetRecall;
            }
            return 0.0;
        }

        // Single distinctive content word (e.g. "cuts", "ornaments", "hippopotamus", "suns", "eggnog")
        if (count($inputStems) === 1 && $inputCoverage >= 0.75 && $distinctiveness >= 0.72) {
            return 0.74 + 0.16 * $inputCoverage * (0.5 + 0.5 * $targetRecall);
        }

        // Multi-token match (e.g. "Mistletoe bieber", "Maria carrey", "Hanging lights", "Getting cut")
        if ($inputCoverage >= 0.70 && $distinctiveness >= 0.58) {
            return min(0.93, 0.52 + 0.30 * $inputCoverage + 0.14 * $targetRecall);
        }

        // Partial / borderline match (surfaces as GM suggestion when >= 0.46)
        return min(0.68, ($inputCoverage * 0.65 + $targetRecall * 0.25) * (0.55 + 0.45 * $distinctiveness));
    }

    /**
     * @param  array<int, string>  $stems
     * @param  array<string, float>  $idf
     */
    private function hasHighIdfStem(array $stems, array $idf, float $maxPossibleIdf): bool
    {
        foreach ($stems as $st) {
            if (($idf[$st] ?? $maxPossibleIdf) >= $maxPossibleIdf * 0.68) {
                return true;
            }
        }

        return false;
    }

    /**
     * Extract edition/sequel numbers (ignoring 4-digit years) to prevent "Die Hard" <-> "Die Hard 2" confusion.
     *
     * @return array<int, string>
     */
    private function extractEditionNumbers(string $cleanText): array
    {
        if (!preg_match_all('/\b(\d{1,3})\b/', $cleanText, $m)) {
            return [];
        }

        return array_values(array_unique($m[1]));
    }

    /**
     * Extract console/edition qualifiers like "u" in "Wii U".
     *
     * @return array<int, string>
     */
    private function extractEditionQualifiers(string $cleanText): array
    {
        $words = $cleanText !== '' ? explode(' ', $cleanText) : [];
        return array_values(array_intersect($words, self::EDITION_QUALIFIERS));
    }

    /**
     * Penalize mismatches between edition numbers or qualifiers (e.g. "Die Hard" vs "Die Hard 2", "Wii" vs "Wii U").
     *
     * @param  array<int, string>  $inNums
     * @param  array<int, string>  $tNums
     * @param  array<int, string>  $inQuals
     * @param  array<int, string>  $tQuals
     */
    private function computeEditionPenalty(array $inNums, array $tNums, array $inQuals, array $tQuals): float
    {
        $penalty = 0.0;

        // Both have numbers, and they differ (e.g. "PlayStation 4" vs "PlayStation 2")
        if (!empty($inNums) && !empty($tNums) && empty(array_intersect($inNums, $tNums))) {
            $penalty += 0.50;
        } elseif (!empty($inNums) xor !empty($tNums)) {
            // One has an edition number and the other doesn't (e.g. "Die Hard" vs "Die Hard 2")
            // Don't penalize ordinal/count titles like "12 Angry Men" if user typed "Angry Men",
            // only small sequel/console numbers (<= 10 or 64/360)
            $extraNums = !empty($inNums) ? $inNums : $tNums;
            $hasSequelNum = false;
            foreach ($extraNums as $num) {
                $v = (int) $num;
                if (($v >= 2 && $v <= 9) || in_array($v, [64, 360], true)) {
                    $hasSequelNum = true;
                    break;
                }
            }
            if ($hasSequelNum) {
                $penalty += 0.42;
            }
        }

        if (!empty($inQuals) xor !empty($tQuals)) {
            $penalty += 0.40;
        } elseif (!empty($inQuals) && !empty($tQuals) && empty(array_intersect($inQuals, $tQuals))) {
            $penalty += 0.45;
        }

        return $penalty;
    }

    /**
     * Expand universal domain abbreviations and synonyms.
     */
    public function expandSynonyms(string $normalized): string
    {
        if ($normalized === '') {
            return '';
        }

        $expanded = preg_replace(
            array_keys(self::PHRASE_SYNONYMS),
            array_values(self::PHRASE_SYNONYMS),
            $normalized
        );

        return trim((string) preg_replace('/\s+/', ' ', (string) $expanded));
    }

    /**
     * Extract stemmed content tokens (ignoring stopwords).
     *
     * @return array<int, string>
     */
    private function contentStems(string $text): array
    {
        if ($text === '') {
            return [];
        }

        $words = explode(' ', $text);
        $stems = [];
        foreach ($words as $w) {
            if ($w === '' || in_array($w, self::STOPWORDS, true)) {
                continue;
            }
            $stems[] = $this->stem($w);
        }

        return array_values(array_unique($stems));
    }

    /**
     * Lightweight English stemmer for trivia answers (plurals, gerunds, common noun/verb forms).
     */
    private function stem(string $word): string
    {
        if (strlen($word) <= 3 || ctype_digit($word)) {
            return $word;
        }

        // Preserve alphanumeric team/product names like "76ers", "49ers", "86ers"
        if (preg_match('/^\d+[a-z]+$/', $word)) {
            return $word;
        }

        // Common irregular / trivia-specific stems
        $special = [
            'marriage' => 'marri',
            'married' => 'marri',
            'marries' => 'marri',
            'marrying' => 'marri',
            'children' => 'child',
            'babies' => 'babi',
            'parties' => 'parti',
            'families' => 'famili',
            'candies' => 'candi',
            'cookies' => 'cooki',
            'movies' => 'movi',
            'cities' => 'citi',
            'countries' => 'countri',
            'knives' => 'knife',
            'leaves' => 'leaf',
            'wives' => 'wife',
            'elves' => 'elf',
            'clothing' => 'cloth',
            'clothes' => 'cloth',
            'cutting' => 'cut',
            'cuts' => 'cut',
            'burning' => 'burn',
            'burns' => 'burn',
            'falling' => 'fall',
            'falls' => 'fall',
            'hanging' => 'hang',
            'hangs' => 'hang',
            'slipping' => 'slip',
            'slips' => 'slip',
            'cheating' => 'cheat',
            'fighting' => 'fight',
            'fights' => 'fight',
            'drinking' => 'drink',
            'drinks' => 'drink',
        ];
        if (isset($special[$word])) {
            return $special[$word];
        }

        if (strlen($word) > 5 && str_ends_with($word, 'ies')) {
            return substr($word, 0, -3) . 'i';
        }
        if (strlen($word) > 5 && str_ends_with($word, 'ing')) {
            return substr($word, 0, -3);
        }
        if (strlen($word) > 5 && str_ends_with($word, 'ed')) {
            return substr($word, 0, -2);
        }
        if (strlen($word) > 4 && str_ends_with($word, 'es') && !str_ends_with($word, 'ses') && !str_ends_with($word, 'oes')) {
            // Keep "games" -> "game", "shoes" -> "shoe", "candles" -> "candle"
            return substr($word, 0, -1);
        }
        if (strlen($word) > 3 && str_ends_with($word, 's') && !str_ends_with($word, 'ss') && !str_ends_with($word, 'us')) {
            return substr($word, 0, -1);
        }

        return $word;
    }

    /**
     * Fold common Latin accents/diacritics to ASCII so "Jose" matches "José".
     */
    private function foldAccents(string $text): string
    {
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            if ($converted !== false && $converted !== '') {
                return $converted;
            }
        }

        return strtr($text, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ñ' => 'n', 'ç' => 'c',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'Ç' => 'C',
        ]);
    }

    /**
     * Lowercase and strip punctuation/extra whitespace while keeping leading articles.
     */
    public function clean(string $text): string
    {
        $text = strtolower(trim($this->foldAccents($text)));
        // Treat hyphens and slashes as spaces so "Red-Nosed" -> "red nosed", "Cash/Money" -> "cash money"
        $text = str_replace(['-', '—', '–', '/'], ' ', $text);
        $text = preg_replace('/[^\w\s]/', '', $text);
        $text = preg_replace('/\s+/', ' ', (string) $text);

        $romanMap = [
            '/\bii\b/' => '2',
            '/\biii\b/' => '3',
            '/\biv\b/' => '4',
            '/\bvi\b/' => '6',
            '/\bvii\b/' => '7',
            '/\bviii\b/' => '8',
            '/\bix\b/' => '9',
        ];
        $text = preg_replace(array_keys($romanMap), array_values($romanMap), (string) $text);

        return trim((string) $text);
    }

    /**
     * Normalize a string for matching (lowercase, remove leading articles, remove punctuation).
     */
    public function normalize(string $text): string
    {
        $text = $this->clean($text);

        $articles = [
            'the ', 'a ', 'an ', 'el ', 'la ', 'los ', 'las ',
            'le ', 'les ', 'der ', 'die ', 'das ',
        ];

        foreach ($articles as $article) {
            if (str_starts_with($text, $article)) {
                $text = substr($text, strlen($article));
                break;
            }
        }

        return trim($text);
    }
}
