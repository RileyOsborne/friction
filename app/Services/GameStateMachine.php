<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Enums\RoundStatus;
use App\Events\GameStateUpdated;
use App\Exceptions\InvalidStateTransitionException;
use App\Models\Game;
use App\Models\Round;
use App\Models\Category;
use App\Models\RoundDouble;
use App\Models\TeamRoundSignal;
use App\Models\TeamSuggestion;
use App\Models\TeamSuggestionVote;
use App\Services\AnswerMatcher;
use App\Services\ScoringService;
use App\Services\TeamHuddleService;
use App\DTOs\GameStateDTO;
use Illuminate\Support\Facades\DB;

class GameStateMachine
{
    protected AnswerMatcher $matcher;
    protected ScoringService $scorer;
    protected TeamHuddleService $teamHuddle;

    public function __construct(
        protected Game $game
    ) {
        $this->game->load(['players', 'rounds.category.answers', 'rounds.playerAnswers.player', 'rounds.playerAnswers.answer', 'rounds.roundDoubles']);
        $this->matcher = new AnswerMatcher();
        $this->scorer = new ScoringService();
        $this->teamHuddle = new TeamHuddleService();
    }

    /**
     * Get the current round model.
     */
    public function getCurrentRound(): ?Round
    {
        return $this->game->rounds->firstWhere('round_number', $this->game->current_round);
    }

    /**
     * Start the game - transition from ready to playing.
     */
    public function startGame(): void
    {
        $this->transitionGame(GameStatus::Playing);

        // Set first round to intro if not already
        $round = $this->getCurrentRound();
        if ($round && $round->status === RoundStatus::Pending->value) {
            $round->update(['status' => RoundStatus::Intro->value, 'current_slide' => 0]);
        }

        // Show rules on round 1 & ensure total_rounds reflects assigned rounds
        $maxRound = (int) ($this->game->rounds->max('round_number') ?? 0);
        $updates = ['show_rules' => $this->game->current_round === 1];
        if ($maxRound > $this->game->total_rounds) {
            $updates['total_rounds'] = $maxRound;
        }
        $this->game->update($updates);

        $this->broadcast();
    }

    /**
     * Complete the game.
     */
    public function completeGame(): void
    {
        $this->transitionGame(GameStatus::Completed);

        // Mark all categories used in this game as played
        $categoryIds = $this->game->rounds->pluck('category_id');
        Category::whereIn('id', $categoryIds)->whereNull('played_at')->update(['played_at' => now()]);

        $this->broadcast();
    }

    /**
     * Return to setup/lobby state.
     */
    public function returnToSetup(): void
    {
        $this->game->update([
            'status' => GameStatus::Ready->value,
            'show_rules' => true,
            'timer_running' => false,
            'timer_started_at' => null,
        ]);

        // Reset all rounds to initial state
        $this->game->rounds()->update(['status' => RoundStatus::Pending->value, 'current_slide' => 0]);

        $this->game->refresh();
        $this->broadcast();
    }

    /**
     * Restart an in-progress or completed game back to Setup.
     * Preserves all configured settings, assigned categories, and joined players/sessions,
     * while clearing all submitted answers and resetting scores & doubles.
     */
    public function restartGame(): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () {
            $roundIds = $this->game->rounds()->pluck('id');

            if ($roundIds->isNotEmpty()) {
                \App\Models\PlayerAnswer::whereIn('round_id', $roundIds)->delete();
                RoundDouble::whereIn('round_id', $roundIds)->delete();
                TeamRoundSignal::whereIn('round_id', $roundIds)->delete();
                TeamSuggestionVote::whereIn('round_id', $roundIds)->delete();
                TeamSuggestion::whereIn('round_id', $roundIds)->delete();
            }

            $this->game->players()->update([
                'total_score' => 0,
                'double_used' => false,
            ]);

            $this->game->rounds()->update([
                'status' => RoundStatus::Pending->value,
                'current_slide' => 0,
            ]);

            $this->game->update([
                'status' => GameStatus::Ready->value,
                'current_round' => 1,
                'show_rules' => true,
                'show_join_overlay' => false,
                'timer_running' => false,
                'timer_started_at' => null,
            ]);
        });

        $this->game->refresh();
        $this->game->load(['players', 'rounds']);
        $this->broadcast();
    }

    /**
     * Dismiss rules and continue.
     */
    public function dismissRules(): void
    {
        $this->game->update(['show_rules' => false]);
        $this->broadcast();
    }

    /**
     * Temporarily interrupt presentation with the Join QR / Lobby view (or resume exact slide).
     */
    public function toggleJoinOverlay(): bool
    {
        $next = !((bool) $this->game->show_join_overlay);
        $this->game->update(['show_join_overlay' => $next]);
        $this->refresh();
        $this->broadcast();

        return $next;
    }

    /**
     * Toggle a solo player's 2x Double activation during the Intro phase (before answering begins).
     */
    public function toggleRoundDouble(string $playerId): bool
    {
        $round = $this->getCurrentRound();
        if (!$round || $round->status !== RoundStatus::Intro->value) {
            return false;
        }

        $player = $this->game->players()->find($playerId);
        if (!$player || !$player->isActive()) {
            return false;
        }

        $existing = RoundDouble::where('round_id', $round->id)
            ->where('player_id', $player->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $this->refresh();
            $this->broadcast();
            return false;
        }

        if (!$player->canUseDouble()) {
            return false;
        }

        RoundDouble::create([
            'round_id' => $round->id,
            'player_id' => $player->id,
        ]);

        $this->refresh();
        $this->broadcast();

        return true;
    }

    /**
     * Check whether a player/team locked in 2x Double for a given round during Intro.
     */
    public function hasRoundDouble(Round $round, string $playerId): bool
    {
        return RoundDouble::where('round_id', $round->id)
            ->where('player_id', $playerId)
            ->exists();
    }

    /**
     * Check whether an answer text duplicates a submission already recorded in this round
     * (either matching normalized raw text OR fuzzy-matching the same list answer).
     */
    public function isDuplicateSubmission(Round $round, string $answerText, ?string $excludePlayerId = null): bool
    {
        $normalized = $this->matcher->normalize($answerText);
        if ($normalized === '') {
            return false;
        }

        $round->loadMissing('category.answers');
        $matchedAnswer = $this->matcher->match($answerText, $round->category->answers);

        $existing = \App\Models\PlayerAnswer::where('round_id', $round->id)
            ->when($excludePlayerId, fn ($q) => $q->where('player_id', '!=', $excludePlayerId))
            ->get(['input_text', 'answer_id']);

        foreach ($existing as $pa) {
            if ($matchedAnswer !== null && $pa->answer_id !== null && $pa->answer_id === $matchedAnswer->id) {
                return true;
            }

            if ($pa->input_text !== null && trim($pa->input_text) !== '' && $pa->input_text !== 'Timed Out'
                && $this->matcher->normalize($pa->input_text) === $normalized) {
                return true;
            }
        }

        return false;
    }

    /**
     * Reset the active turn's countdown when a player's submission collides with an
     * opponent's already-taken answer, giving them a fresh turn timer (15s default).
     * Returns the fresh duration in seconds (0 if untimed).
     */
    public function refreshTurnTimerOnDuplicate(): int
    {
        $this->refresh();
        $turnInfo = $this->getCurrentTurnInfo();

        if ($turnInfo['allAnswered'] || $turnInfo['timerMode'] !== 'countdown' || $turnInfo['turnDuration'] <= 0) {
            return 0;
        }

        if (!$this->game->timer_running) {
            return 0;
        }

        $this->game->update([
            'timer_running' => true,
            'timer_started_at' => now(),
        ]);
        $this->refresh();
        $this->broadcast();

        return (int) $turnInfo['turnDuration'];
    }

    /**
     * Start collecting answers for the current round.
     * Finalizes Intro 2x double locks and starts the timer when enabled.
     */
    public function startCollecting(): void
    {
        $round = $this->getCurrentRound();
        if (!$round) return;

        $fromIntro = $round->status === RoundStatus::Intro->value;

        // Finalize Team Mode Intro 2x double votes when transitioning from Intro
        if ($fromIntro && $this->game->isTeamMode()) {
            foreach ($this->game->players->filter(fn ($p) => $p->isActive()) as $team) {
                $this->teamHuddle->syncTeamRoundDouble($round, $team);
            }
        }

        $this->transitionRound($round, RoundStatus::Collecting);

        $firstPlayerLimit = $this->getTurnTimeLimit(0);
        if ($fromIntro && $firstPlayerLimit > 0) {
            $this->game->update([
                'timer_running' => true,
                'timer_started_at' => now(),
            ]);
        } else {
            $this->game->update([
                'timer_running' => false,
                'timer_started_at' => null,
            ]);
        }
        $this->refresh();

        $this->broadcast();
    }

    /**
     * Start revealing answers.
     */
    public function startRevealing(): void
    {
        $round = $this->getCurrentRound();
        if (!$round) return;

        $this->transitionRound($round, RoundStatus::Revealing);
        $round->update(['current_slide' => 0]);
        $this->stopTimer();
        $this->broadcast();
    }

    /**
     * Reveal the next answer.
     */
    public function revealNext(): int
    {
        $round = $this->getCurrentRound();
        if (!$round) return 0;

        $maxAnswers = $round->category->answers->count();
        $newSlide = min($round->current_slide + 1, $maxAnswers);

        $round->update(['current_slide' => $newSlide]);

        // Update status based on position using game config
        if ($newSlide > $this->game->top_answers_count && $round->status !== RoundStatus::Friction->value) {
            $this->transitionRound($round, RoundStatus::Friction);
        }

        $this->broadcast();

        return $newSlide;
    }

    /**
     * Reveal all answers at once.
     */
    public function revealAll(): void
    {
        $round = $this->getCurrentRound();
        if (!$round) return;

        $maxAnswers = $round->category->answers->count();
        $targetStatus = $maxAnswers > $this->game->top_answers_count ? RoundStatus::Friction : RoundStatus::Revealing;

        $round->update(['current_slide' => $maxAnswers]);
        
        if ($round->status !== $targetStatus->value) {
            $this->transitionRound($round, $targetStatus);
        }

        $this->broadcast();
    }

    /**
     * Show scores for the current round.
     */
    public function showScores(): void
    {
        $round = $this->getCurrentRound();
        if (!$round) return;

        $this->transitionRound($round, RoundStatus::Scoring);
        $this->scorer->recalculateScores($this->game);
        $this->broadcast();
    }

    /**
     * Move to the next round.
     */
    public function nextRound(): bool
    {
        $round = $this->getCurrentRound();
        if ($round) {
            $this->transitionRound($round, RoundStatus::Complete);
        }

        $this->game->load('rounds');
        $nextRoundNum = $this->game->current_round + 1;
        $nextRound = $this->game->rounds->firstWhere('round_number', $nextRoundNum);
        $maxRound = (int) ($this->game->rounds->max('round_number') ?? 0);
        $effectiveTotal = max((int) $this->game->total_rounds, $maxRound);

        if (!$nextRound && $nextRoundNum > $effectiveTotal) {
            $this->completeGame();
            return false;
        }

        if ($nextRoundNum > $effectiveTotal) {
            $this->completeGame();
            return false;
        }

        $updates = ['current_round' => $nextRoundNum, 'show_rules' => false];
        if ($effectiveTotal > $this->game->total_rounds) {
            $updates['total_rounds'] = $effectiveTotal;
        }
        $this->game->update($updates);

        if ($nextRound) {
            $nextRound->update(['status' => RoundStatus::Intro->value, 'current_slide' => 0]);
        }

        $this->game->refresh();
        $this->broadcast();

        return true;
    }

    /**
     * Go back to the intro phase from collecting.
     */
    public function goBackToIntro(): void
    {
        $round = $this->getCurrentRound();
        if (!$round) return;

        $this->transitionRound($round, RoundStatus::Intro);
        $this->stopTimer();
        $this->broadcast();
    }

    /**
     * Go back to collecting phase from revealing.
     */
    public function goBackToCollecting(): void
    {
        $round = $this->getCurrentRound();
        if (!$round) return;

        $this->transitionRound($round, RoundStatus::Collecting);
        $round->update(['current_slide' => 0]);

        // Restart the timer when going back to collecting
        $this->game->update([
            'timer_running' => true,
            'timer_started_at' => now(),
        ]);
        $this->game->refresh();

        $this->broadcast();
    }

    /**
     * Go back to revealing phase from scoring or friction.
     */
    public function goBackToRevealing(): void
    {
        $round = $this->getCurrentRound();
        if (!$round) return;

        // Keep the current slide position so we don't lose progress
        $this->transitionRound($round, RoundStatus::Revealing);
        $this->broadcast();
    }

    /**
     * Start the thinking timer.
     */
    public function startTimer(): void
    {
        $this->game->update([
            'timer_running' => true,
            'timer_started_at' => now(),
        ]);
        $this->game->refresh();
    }

    /**
     * Stop the thinking timer.
     */
    public function stopTimer(): void
    {
        $this->game->update([
            'timer_running' => false,
            'timer_started_at' => null,
        ]);
        $this->game->refresh();
    }

    /**
     * Get the countdown limit (in seconds) for a turn index (0 = no countdown).
     */
    public function getTurnTimeLimit(int $turnIndex): int
    {
        return $turnIndex === 0
            ? max(0, (int) ($this->game->thinking_time ?? 60))
            : max(0, (int) ($this->game->turn_time ?? 15));
    }

    /**
     * Get current turn info derived from who has submitted answers.
     * Returns: [currentPlayer, currentTurnIndex, timerMode, turnDuration, allAnswered]
     */
    public function getCurrentTurnInfo(): array
    {
        $round = $this->getCurrentRound();
        if (!$round || $round->status !== RoundStatus::Collecting->value) {
            return [
                'currentPlayer' => null,
                'currentTurnIndex' => null,
                'timerMode' => null,
                'turnDuration' => 0,
                'allAnswered' => false,
            ];
        }

        // Force reload the relationship to ensure we have the latest answers
        $round->load('playerAnswers');

        $turnOrder = collect($this->game->getTurnOrderForRound($this->game->current_round))
            ->filter(fn($p) => $p->isActive())
            ->values();

        $submittedPlayerIds = $round->playerAnswers->pluck('player_id')->toArray();

        // Blind Solo mode: everyone answers simultaneously on one shared countdown
        if ($this->game->isBlindMode()) {
            $allAnswered = $turnOrder->every(fn ($p) => in_array($p->id, $submittedPlayerIds, true));
            $roundDuration = max(0, (int) ($this->game->thinking_time ?? 45));
            $timerMode = $allAnswered ? null : ($roundDuration > 0 ? 'countdown' : 'none');

            return [
                'currentPlayer' => null,
                'currentTurnIndex' => 0,
                'timerMode' => $timerMode,
                'turnDuration' => $allAnswered ? 0 : $roundDuration,
                'allAnswered' => $allAnswered,
            ];
        }

        // Classic & Team modes: sequential turn order
        $currentPlayer = null;
        $currentTurnIndex = null;

        foreach ($turnOrder as $index => $player) {
            if (!in_array($player->id, $submittedPlayerIds)) {
                $currentPlayer = $player;
                $currentTurnIndex = $index;
                break;
            }
        }

        $allAnswered = $currentPlayer === null;
        $turnDuration = $allAnswered ? 0 : $this->getTurnTimeLimit($currentTurnIndex);
        $timerMode = $allAnswered ? null : ($turnDuration > 0 ? 'countdown' : 'none');

        return [
            'currentPlayer' => $currentPlayer,
            'currentTurnIndex' => $currentTurnIndex,
            'timerMode' => $timerMode,
            'turnDuration' => $turnDuration,
            'allAnswered' => $allAnswered,
        ];
    }

    /**
     * Advance to next turn - called after a player submits or times out.
     * In Blind mode, keeps the shared timer running until everyone has answered.
     */
    public function advanceTurn(): void
    {
        // Refresh the whole game and current round to get latest submissions
        $this->refresh();
        $turnInfo = $this->getCurrentTurnInfo();

        if ($this->game->isBlindMode()) {
            if ($turnInfo['allAnswered']) {
                $this->stopTimer();
            }
            return;
        }

        if ($turnInfo['allAnswered'] || $turnInfo['timerMode'] !== 'countdown') {
            $this->stopTimer();
        } else {
            $this->game->update([
                'timer_running' => true,
                'timer_started_at' => now(),
            ]);
            $this->game->refresh();
        }
    }

    /**
     * Handle timer expiration across Classic, Blind, and Team modes.
     * - Blind mode: marks all unsubmitted players as Timed Out when the shared clock hits 0.
     * - Team mode: auto-locks the team's highest-voted suggestion if any was pitched; otherwise Timed Out.
     * - Classic mode: records Timed Out for the active player and advances to the next turn.
     */
    public function checkAndHandleTimeout(): bool
    {
        $this->refresh();
        $round = $this->getCurrentRound();

        if (!$round || $round->status !== RoundStatus::Collecting->value) {
            return false;
        }

        if (!$this->game->timer_running || !$this->game->timer_started_at) {
            return false;
        }

        $turnInfo = $this->getCurrentTurnInfo();
        if ($turnInfo['allAnswered'] || $turnInfo['timerMode'] !== 'countdown' || $turnInfo['turnDuration'] <= 0) {
            return false;
        }

        $elapsed = now()->timestamp - $this->game->timer_started_at->timestamp;
        if ($elapsed < $turnInfo['turnDuration']) {
            return false;
        }

        // Blind mode: time out all remaining unsubmitted players at once
        if ($this->game->isBlindMode()) {
            $activePlayers = $this->game->players->filter(fn ($p) => $p->isActive())->values();
            $recordedAny = DB::transaction(function () use ($round, $activePlayers) {
                $submittedIds = \App\Models\PlayerAnswer::where('round_id', $round->id)->pluck('player_id')->all();
                $nextOrder = (\App\Models\PlayerAnswer::where('round_id', $round->id)->max('answer_order') ?? 0) + 1;
                $any = false;

                foreach ($activePlayers as $player) {
                    if (in_array($player->id, $submittedIds, true)) {
                        continue;
                    }
                    $wasDoubled = $this->hasRoundDouble($round, $player->id) && $player->canUseDouble();
                    $penalty = (int) $this->game->not_on_list_penalty * ($wasDoubled ? $this->game->double_multiplier : 1);

                    \App\Models\PlayerAnswer::create([
                        'round_id' => $round->id,
                        'player_id' => $player->id,
                        'answer_id' => null,
                        'input_text' => null,
                        'points_awarded' => $penalty,
                        'was_doubled' => $wasDoubled,
                        'answer_order' => $nextOrder++,
                    ]);
                    $any = true;
                }

                return $any;
            });

            $this->stopTimer();
            if ($recordedAny) {
                $this->game->refresh();
                $this->scorer->recalculateScores($this->game);
            }
            $this->refresh();
            $this->broadcast();

            return $recordedAny;
        }

        if (!$turnInfo['currentPlayer']) {
            return false;
        }

        $timedOutPlayer = $turnInfo['currentPlayer'];

        // Team mode: resolve atomically under a short lock so concurrent phone/GM polls
        // can NEVER double-run timeout resolution or race on votes!
        if ($this->game->isTeamMode()) {
            $lock = \Illuminate\Support\Facades\Cache::lock("game_timeout:{$this->game->id}:{$round->id}", 5);
            if (!$lock->get()) {
                return false;
            }

            try {
                // Re-verify fresh DB timer state inside the lock
                $this->refresh();
                $round = $this->getCurrentRound();
                if (!$round || $round->status !== RoundStatus::Collecting->value || !$this->game->timer_running || !$this->game->timer_started_at) {
                    return false;
                }
                $freshTurn = $this->getCurrentTurnInfo();
                if (($freshTurn['currentPlayer']?->id ?? null) !== $timedOutPlayer->id || $freshTurn['turnDuration'] <= 0) {
                    return false;
                }
                $freshElapsed = now()->timestamp - $this->game->timer_started_at->timestamp;
                if ($freshElapsed < $freshTurn['turnDuration']) {
                    return false;
                }

                $outcome = $this->teamHuddle->resolveTimeoutOutcome($this, $round, $timedOutPlayer);

                if ($outcome['action'] === 'lock' && !empty($outcome['text'])) {
                    $this->submitPlayerAnswer($timedOutPlayer->id, $outcome['text'], null);
                    $this->broadcast();
                    return true;
                }

                if ($outcome['action'] === 'runoff') {
                    $runoffSeconds = min($freshTurn['turnDuration'], TeamHuddleService::RUNOFF_SECONDS);
                    $newStart = now()->subSeconds(max(0, $freshTurn['turnDuration'] - $runoffSeconds));

                    $this->game->update([
                        'timer_running' => true,
                        'timer_started_at' => $newStart,
                    ]);

                    $this->refresh();
                    $this->broadcast();
                    return true;
                }
            } finally {
                $lock->release();
            }
        }

        $recorded = DB::transaction(function () use ($round, $timedOutPlayer) {
            $alreadyExists = \App\Models\PlayerAnswer::where('round_id', $round->id)
                ->where('player_id', $timedOutPlayer->id)
                ->exists();

            if ($alreadyExists) {
                return false;
            }

            $nextOrder = (\App\Models\PlayerAnswer::where('round_id', $round->id)->max('answer_order') ?? 0) + 1;
            $wasDoubled = $this->hasRoundDouble($round, $timedOutPlayer->id) && $timedOutPlayer->canUseDouble();
            $penalty = (int) $this->game->not_on_list_penalty * ($wasDoubled ? $this->game->double_multiplier : 1);

            \App\Models\PlayerAnswer::create([
                'round_id' => $round->id,
                'player_id' => $timedOutPlayer->id,
                'answer_id' => null,
                'input_text' => null,
                'points_awarded' => $penalty,
                'was_doubled' => $wasDoubled,
                'answer_order' => $nextOrder,
            ]);

            return true;
        });

        if (!$recorded) {
            return false;
        }

        $this->game->refresh();
        $this->scorer->recalculateScores($this->game);
        $this->advanceTurn();
        $this->broadcast();

        return true;
    }

    /**
     * Process and save a player's or team's answer submission.
     * Respects Intro-locked 2x Double from round_doubles (or explicit $useDouble when passed by GM/tests).
     */
    public function submitPlayerAnswer(string $playerId, string $answerText, ?bool $useDouble = null): void
    {
        $round = $this->getCurrentRound();
        if (!$round) return;

        $player = \App\Models\Player::find($playerId);
        if (!$player) return;

        $introLockedDouble = $this->hasRoundDouble($round, $playerId);
        $effectiveDouble = $useDouble === null
            ? $introLockedDouble
            : ($useDouble || $introLockedDouble);

        // Clear any active team tiebreaker runoff state once an answer is recorded
        TeamHuddleService::clearRunoffMode($round->id, $playerId);

        // Delete any existing answer for this player in this round
        \App\Models\PlayerAnswer::where('round_id', $round->id)
            ->where('player_id', $playerId)
            ->delete();

        // Find matching answer using the matcher service
        $answer = $this->matcher->match($answerText, $round->category->answers);

        // Calculate points using scoring service
        $points = $this->scorer->calculatePoints($answer?->points, $this->game, $effectiveDouble, $player);

        // Create player answer record
        \App\Models\PlayerAnswer::create([
            'round_id' => $round->id,
            'player_id' => $playerId,
            'answer_id' => $answer?->id,
            'input_text' => $answerText,
            'points_awarded' => (int) $points,
            'was_doubled' => $effectiveDouble && $player->canUseDouble(),
        ]);

        $this->game->refresh();
        $this->scorer->recalculateScores($this->game);
        
        // Final state refresh and turn advancement
        $this->advanceTurn();
    }

    /**
     * Override which list answer a player's submitted raw text maps to,
     * without changing the player's raw input_text shown on TV/phones.
     */
    public function overridePlayerAnswerMatch(string $playerId, ?string $answerId): void
    {
        $round = $this->getCurrentRound();
        if (!$round) return;

        $playerAnswer = \App\Models\PlayerAnswer::where('round_id', $round->id)
            ->where('player_id', $playerId)
            ->first();

        if (!$playerAnswer) return;

        $answer = ($answerId !== null && $answerId !== '')
            ? $round->category->answers->firstWhere('id', $answerId)
            : null;

        $points = $answer?->points ?? $this->game->not_on_list_penalty;
        if ($playerAnswer->was_doubled) {
            $points *= $this->game->double_multiplier;
        }

        $playerAnswer->update([
            'answer_id' => $answer?->id,
            'points_awarded' => (int) $points,
        ]);

        $this->game->refresh();
        $this->scorer->recalculateScores($this->game);
        $this->refresh();
    }

    /**
     * Build the current state array for broadcasting.
     */
    public function buildState(): array
    {
        return GameStateDTO::fromModel(
            $this->game,
            $this->getCurrentRound(),
            $this->getCurrentTurnInfo()
        )->toArray();
    }

    /**
     * Broadcast the current state to all views.
     */
    public function broadcast(): array
    {
        $state = $this->buildState();

        // Broadcast to player devices via Reverb/WebSocket
        safe_broadcast(new GameStateUpdated($this->game, $state));

        return $state;
    }

    /**
     * Transition the game to a new status with validation.
     */
    protected function transitionGame(GameStatus $target): void
    {
        $current = GameStatus::tryFrom($this->game->status);

        if ($current && !$current->canTransitionTo($target)) {
            throw new InvalidStateTransitionException($current, $target, 'game');
        }

        $this->game->update(['status' => $target->value]);
    }

    /**
     * Transition a round to a new status with validation.
     */
    protected function transitionRound(Round $round, RoundStatus $target): void
    {
        $current = RoundStatus::tryFrom($round->status);

        if ($current && !$current->canTransitionTo($target)) {
            throw new InvalidStateTransitionException($current, $target, "round {$round->round_number}");
        }

        $round->update(['status' => $target->value]);
    }

    /**
     * Get the game instance.
     */
    public function getGame(): Game
    {
        return $this->game;
    }

    /**
     * Refresh the game from the database.
     */
    public function refresh(): self
    {
        $this->game->refresh();
        $this->game->load(['players', 'rounds.category.answers', 'rounds.playerAnswers.player', 'rounds.playerAnswers.answer', 'rounds.roundDoubles']);
        return $this;
    }
}
