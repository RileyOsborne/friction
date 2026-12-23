<?php

namespace App\Services;

use App\Models\Game;

class GameStatsService
{
    /**
     * Compute per-player stats and fun end-of-game awards for a game.
     *
     * @return array{
     *   totals: array<string, int|float>,
     *   players: array<int, array<string, mixed>>,
     *   awards: array<int, array{key: string, title: string, winner: string, color: string, stat: string, detail: string, tone: string}>
     * }
     */
    public function forGame(Game $game): array
    {
        $game->loadMissing(['players', 'rounds.playerAnswers.answer', 'rounds.playerAnswers.player']);

        $topCount = max(1, (int) ($game->top_answers_count ?? 10));
        $activePlayers = $game->players->filter(fn ($p) => $p->isActive())->values();
        $rounds = $game->rounds->sortBy('round_number')->values();
        $totalRounds = max(1, $rounds->count());
        $halfway = (int) ceil($totalRounds / 2);

        $stats = [];
        foreach ($activePlayers as $p) {
            $stats[$p->id] = [
                'id' => $p->id,
                'name' => $p->name,
                'color' => $p->color,
                'score' => (int) $p->total_score,
                'top10_hits' => 0,
                'bullseyes' => 0,
                'friction_hits' => 0,
                'near_miss_friction' => 0, // #11-#12 (just over #10!)
                'friction_ranks' => [],
                'off_list' => 0,
                'no_answer' => 0,
                'ranks' => [],
                'best_double' => null,
                'worst_double' => null,
                'second_half_pts' => 0,
                'speed_deltas' => [],
                'first_submits' => 0,
                'worst_typo' => null, // ['raw' => ..., 'matched' => ..., 'dist' => ...]
            ];
        }

        $totalAnswers = 0;
        $totalTop10 = 0;
        $totalFriction = 0;
        $totalNearMiss = 0;

        foreach ($rounds as $round) {
            $pas = $round->playerAnswers;
            $validTimes = $pas
                ->filter(fn ($pa) => $pa->input_text !== null && trim((string) $pa->input_text) !== '' && $pa->created_at !== null)
                ->map(fn ($pa) => $pa->created_at->timestamp);
            $earliestTs = $validTimes->isNotEmpty() ? $validTimes->min() : null;

            foreach ($pas as $pa) {
                if (!isset($stats[$pa->player_id])) {
                    continue;
                }
                $totalAnswers++;
                $st = &$stats[$pa->player_id];

                $raw = $pa->input_text;
                $isUnanswered = $raw === null || trim((string) $raw) === '' || $raw === 'Timed Out';
                $pos = $pa->answer?->position;
                $pts = (int) $pa->points_awarded;

                if ($round->round_number > $halfway) {
                    $st['second_half_pts'] += $pts;
                }

                if ($isUnanswered) {
                    $st['no_answer']++;
                } elseif ($pos === null) {
                    $st['off_list']++;
                } elseif ($pos <= $topCount) {
                    $st['top10_hits']++;
                    $st['ranks'][] = $pos;
                    $totalTop10++;
                    if ($pos === $topCount) {
                        $st['bullseyes']++;
                    }
                } else {
                    $st['friction_hits']++;
                    $st['friction_ranks'][] = $pos;
                    $totalFriction++;
                    if ($pos <= $topCount + 2) {
                        $st['near_miss_friction']++;
                        $totalNearMiss++;
                    }
                }

                // Track best & worst 2x Double plays (when multiplier > 1)
                if ($pa->was_doubled && (int) $game->double_multiplier > 1) {
                    $entry = [
                        'round' => $round->round_number,
                        'pts' => $pts,
                        'pos' => $pos,
                        'text' => $pa->answer?->display_text ?? ($isUnanswered ? 'No Answer' : $raw),
                    ];
                    if ($st['best_double'] === null || $pts > $st['best_double']['pts']) {
                        $st['best_double'] = $entry;
                    }
                    if ($st['worst_double'] === null || $pts < $st['worst_double']['pts']) {
                        $st['worst_double'] = $entry;
                    }
                }

                // Track Blind Mode speed deltas relative to first submitter
                if ($game->isBlindMode() && !$isUnanswered && $earliestTs !== null && $pa->created_at !== null) {
                    $dt = max(0, $pa->created_at->timestamp - $earliestTs);
                    $st['speed_deltas'][] = $dt;
                    if ($dt === 0) {
                        $st['first_submits']++;
                    }
                }

                // Track biggest typo that STILL matched a real list answer!
                if (!$isUnanswered && $pa->answer !== null) {
                    $cleanRaw = strtolower(trim(preg_replace('/[^\w\s]/', '', (string) $raw)));
                    $cleanTarget = strtolower(trim(preg_replace('/[^\w\s]/', '', (string) preg_replace('/\s*\([^)]*\)/', '', $pa->answer->text))));
                    if ($cleanRaw !== '' && $cleanTarget !== '' && $cleanRaw !== $cleanTarget && !str_contains($cleanTarget, $cleanRaw)) {
                        $dist = @levenshtein($cleanRaw, $cleanTarget);
                        $maxLen = max(strlen($cleanRaw), strlen($cleanTarget));
                        // Genuine typo (not a short synonym like "tv" -> "what to watch on tv")
                        if ($dist >= 1 && $dist <= 6 && ($dist / max(1, $maxLen)) <= 0.45) {
                            if ($st['worst_typo'] === null || $dist > $st['worst_typo']['dist']) {
                                $st['worst_typo'] = [
                                    'raw' => $raw,
                                    'matched' => $pa->answer->display_text,
                                    'dist' => $dist,
                                ];
                            }
                        }
                    }
                }
                unset($st);
            }
        }

        // Finalize per-player rows sorted by score desc
        $playerRows = [];
        foreach ($stats as $st) {
            $answeredTotal = $st['top10_hits'] + $st['friction_hits'] + $st['off_list'] + $st['no_answer'];
            $denom = max(1, $answeredTotal);
            $avgRank = !empty($st['ranks']) ? round(array_sum($st['ranks']) / count($st['ranks']), 1) : null;
            $avgSpeed = !empty($st['speed_deltas']) ? round(array_sum($st['speed_deltas']) / count($st['speed_deltas']), 1) : null;

            $playerRows[] = [
                'id' => $st['id'],
                'name' => $st['name'],
                'color' => $st['color'],
                'score' => $st['score'],
                'top10_hits' => $st['top10_hits'],
                'rounds_played' => $answeredTotal,
                'hit_rate' => (int) round(($st['top10_hits'] / $denom) * 100),
                'avg_rank' => $avgRank,
                'bullseyes' => $st['bullseyes'],
                'friction_hits' => $st['friction_hits'],
                'near_miss_friction' => $st['near_miss_friction'],
                'friction_ranks' => $st['friction_ranks'],
                'off_list' => $st['off_list'],
                'no_answer' => $st['no_answer'],
                'second_half_pts' => $st['second_half_pts'],
                'avg_speed' => $avgSpeed,
                'first_submits' => $st['first_submits'],
                'best_double' => $st['best_double'],
                'worst_double' => $st['worst_double'],
                'worst_typo' => $st['worst_typo'],
            ];
        }

        usort($playerRows, fn ($a, $b) => $b['score'] <=> $a['score']);

        // Compute fun Match Awards (only included when genuinely earned)
        $awards = [];

        // 1. Sharpest Sniper (most #10 bullseyes, or deepest avg Top 10 rank)
        $sniper = collect($playerRows)
            ->filter(fn ($p) => $p['bullseyes'] > 0 || ($p['top10_hits'] >= 2 && $p['avg_rank'] !== null))
            ->sortByDesc(fn ($p) => ($p['bullseyes'] * 100) + ($p['avg_rank'] ?? 0))
            ->first();
        if ($sniper) {
            $awards[] = [
                'key' => 'sniper',
                'title' => 'Sharpest Sniper',
                'winner' => $sniper['name'],
                'color' => $sniper['color'],
                'stat' => $sniper['bullseyes'] > 0
                    ? $sniper['bullseyes'] . '× #' . $topCount . ' Bullseye' . ($sniper['bullseyes'] > 1 ? 's' : '')
                    : 'Avg #' . $sniper['avg_rank'],
                'detail' => $sniper['avg_rank'] !== null
                    ? "Averaged #{$sniper['avg_rank']} across {$sniper['top10_hits']} Top {$topCount} hits"
                    : "Locked in #{$topCount} bullseye precision",
                'tone' => 'gold',
            ];
        }

        // 2. Friction Magnet (most #11-#15 hits, explicitly highlighting #11-#12 near-misses!)
        $magnet = collect($playerRows)
            ->filter(fn ($p) => $p['friction_hits'] > 0)
            ->sortByDesc(fn ($p) => ($p['friction_hits'] * 10) + $p['near_miss_friction'])
            ->first();
        if ($magnet) {
            $ranksStr = implode(', ', array_map(fn ($r) => '#' . $r, $magnet['friction_ranks']));
            $nearNote = $magnet['near_miss_friction'] > 0
                ? " ({$magnet['near_miss_friction']} just over #{$topCount} at #" . ($topCount + 1) . '–#' . ($topCount + 2) . '!)'
                : '';
            $awards[] = [
                'key' => 'friction_magnet',
                'title' => 'Friction Magnet',
                'winner' => $magnet['name'],
                'color' => $magnet['color'],
                'stat' => $magnet['friction_hits'] . '× Friction',
                'detail' => "Hit {$ranksStr}{$nearNote}",
                'tone' => 'friction',
            ];
        }

        // 3. Most Consistent (highest Top 10 hit rate, min 2 hits)
        $consistent = collect($playerRows)
            ->filter(fn ($p) => $p['top10_hits'] >= 2)
            ->sortByDesc(fn ($p) => ($p['hit_rate'] * 100) + $p['top10_hits'])
            ->first();
        if ($consistent) {
            $awards[] = [
                'key' => 'consistent',
                'title' => 'Most Consistent',
                'winner' => $consistent['name'],
                'color' => $consistent['color'],
                'stat' => $consistent['hit_rate'] . '% Top ' . $topCount,
                'detail' => "{$consistent['top10_hits']}/{$consistent['rounds_played']} rounds on the board",
                'tone' => 'safe',
            ];
        }

        // 4. Biggest Double Swing (best positive 2x, or worst 2x backfire if none succeeded)
        $bestDblPlayer = collect($playerRows)
            ->filter(fn ($p) => $p['best_double'] !== null && $p['best_double']['pts'] > 0)
            ->sortByDesc(fn ($p) => $p['best_double']['pts'])
            ->first();
        if ($bestDblPlayer) {
            $d = $bestDblPlayer['best_double'];
            $awards[] = [
                'key' => 'double_hero',
                'title' => 'Clutch Double',
                'winner' => $bestDblPlayer['name'],
                'color' => $bestDblPlayer['color'],
                'stat' => '+' . $d['pts'] . ' pts (2×)',
                'detail' => "R{$d['round']}: {$d['text']}" . ($d['pos'] ? " (#{$d['pos']})" : ''),
                'tone' => 'gold',
            ];
        } else {
            $worstDblPlayer = collect($playerRows)
                ->filter(fn ($p) => $p['worst_double'] !== null && $p['worst_double']['pts'] < 0)
                ->sortBy(fn ($p) => $p['worst_double']['pts'])
                ->first();
            if ($worstDblPlayer) {
                $d = $worstDblPlayer['worst_double'];
                $awards[] = [
                    'key' => 'double_pain',
                    'title' => 'Painful Double',
                    'winner' => $worstDblPlayer['name'],
                    'color' => $worstDblPlayer['color'],
                    'stat' => $d['pts'] . ' pts (2×)',
                    'detail' => "R{$d['round']}: {$d['text']}" . ($d['pos'] ? " (#{$d['pos']})" : ''),
                    'tone' => 'friction',
                ];
            }
        }

        // 5. Fastest Fingers (Blind Mode response speed)
        if ($game->isBlindMode()) {
            $fastest = collect($playerRows)
                ->filter(fn ($p) => $p['avg_speed'] !== null)
                ->sortBy('avg_speed')
                ->first();
            if ($fastest) {
                $awards[] = [
                    'key' => 'fastest',
                    'title' => 'Fastest Fingers',
                    'winner' => $fastest['name'],
                    'color' => $fastest['color'],
                    'stat' => $fastest['first_submits'] > 0 ? "{$fastest['first_submits']}× First In" : "+{$fastest['avg_speed']}s avg",
                    'detail' => $fastest['avg_speed'] == 0.0
                        ? 'Beat everyone to the buzzer every round!'
                        : "Averaged +{$fastest['avg_speed']}s behind fastest submitter",
                    'tone' => 'signal',
                ];
            }
        }

        // 6. Typo Survivor (biggest typo that still matched!)
        $typoChamp = collect($playerRows)
            ->filter(fn ($p) => $p['worst_typo'] !== null)
            ->sortByDesc(fn ($p) => $p['worst_typo']['dist'])
            ->first();
        if ($typoChamp) {
            $t = $typoChamp['worst_typo'];
            $awards[] = [
                'key' => 'typo',
                'title' => 'Typo Survivor',
                'winner' => $typoChamp['name'],
                'color' => $typoChamp['color'],
                'stat' => 'Still Counted!',
                'detail' => '"' . $t['raw'] . '" → ' . $t['matched'],
                'tone' => 'signal',
            ];
        }

        // 7. Second-Half Surge (if game had >= 4 rounds and someone scored > 0 in the back half)
        if ($totalRounds >= 4 && count($awards) < 6) {
            $closer = collect($playerRows)
                ->filter(fn ($p) => $p['second_half_pts'] > 0)
                ->sortByDesc('second_half_pts')
                ->first();
            if ($closer) {
                $awards[] = [
                    'key' => 'closer',
                    'title' => 'Strongest Finisher',
                    'winner' => $closer['name'],
                    'color' => $closer['color'],
                    'stat' => '+' . $closer['second_half_pts'] . ' pts late',
                    'detail' => 'Highest score across the second half of the game',
                    'tone' => 'safe',
                ];
            }
        }

        return [
            'totals' => [
                'answers' => $totalAnswers,
                'top10' => $totalTop10,
                'hit_rate' => $totalAnswers > 0 ? (int) round(($totalTop10 / $totalAnswers) * 100) : 0,
                'friction' => $totalFriction,
                'near_miss_friction' => $totalNearMiss,
            ],
            'players' => $playerRows,
            'awards' => array_slice($awards, 0, 6),
        ];
    }
}
