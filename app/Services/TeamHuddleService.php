<?php

namespace App\Services;

use App\Enums\RoundStatus;
use App\Events\TeamHuddleUpdated;
use App\Models\Game;
use App\Models\Player;
use App\Models\PlayerAnswer;
use App\Models\Round;
use App\Models\RoundDouble;
use App\Models\TeamMember;
use App\Models\TeamRoundSignal;
use App\Models\TeamSuggestion;
use App\Models\TeamSuggestionVote;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TeamHuddleService
{
    public const RUNOFF_SECONDS = 15;

    protected AnswerMatcher $matcher;

    public function __construct()
    {
        $this->matcher = new AnswerMatcher();
    }

    public static function runoffCacheKey(string $roundId, string $teamId): string
    {
        return "team_runoff:{$roundId}:{$teamId}";
    }

    public static function readyToVoteCacheKey(string $roundId, string $teamId): string
    {
        return "team_ready_vote:{$roundId}:{$teamId}";
    }

    public static function getRunoffMode(string $roundId, string $teamId): ?string
    {
        $val = Cache::get(self::runoffCacheKey($roundId, $teamId));
        return is_string($val) ? $val : null;
    }

    public static function clearRunoffMode(string $roundId, string $teamId): void
    {
        Cache::forget(self::runoffCacheKey($roundId, $teamId));
        Cache::forget(self::readyToVoteCacheKey($roundId, $teamId));
    }

    /**
     * Strict majority needed among voting members on a team.
     * Counts device-joined members when present so GM-only/couch teammates never deadlock device votes.
     */
    public function majorityNeeded(Player $team): int
    {
        $deviceCount = $team->activeTeamMembers()->whereNotNull('session_token')->count();
        $count = $deviceCount > 0 ? $deviceCount : $team->activeTeamMembers()->count();
        if ($count <= 1) {
            return 1;
        }

        return intdiv($count, 2) + 1;
    }

    /**
     * Determine whether this team is currently in 'pitching' or 'voting' phase.
     * - While waiting (not their turn): 'pitching' (teammates pre-pitch ideas).
     * - On their turn:
     *   - If in a tiebreaker/vote-required runoff -> 'voting'.
     *   - If >= 1 available pitch exists AND (majority clicked "Ready to Vote" OR >= 50% of turn time elapsed) -> 'voting'.
     *   - Otherwise -> 'pitching'.
     *
     * @return array{phase: 'pitching'|'voting', pitchSecondsLeft: int, readyCount: int, readyNeeded: int, readyMemberIds: array<int, string>}
     */
    public function getHuddlePhaseInfo(
        GameStateMachine $stateMachine,
        Round $round,
        Player $team,
        bool $hasAvailablePitches
    ): array {
        $needed = $this->majorityNeeded($team);
        $readyIds = Cache::get(self::readyToVoteCacheKey($round->id, $team->id), []);
        if (!is_array($readyIds)) {
            $readyIds = [];
        }
        $activeIds = $team->activeTeamMembers()->pluck('id')->all();
        $readyIds = array_values(array_intersect($readyIds, $activeIds));
        $readyCount = count($readyIds);

        $runoffMode = self::getRunoffMode($round->id, $team->id);
        if ($runoffMode !== null) {
            return [
                'phase' => 'voting',
                'pitchSecondsLeft' => 0,
                'readyCount' => $readyCount,
                'readyNeeded' => $needed,
                'readyMemberIds' => $readyIds,
            ];
        }

        $turnInfo = $stateMachine->getCurrentTurnInfo();
        $isMyTurn = ($turnInfo['currentPlayer']?->id ?? null) === $team->id;

        if (!$isMyTurn || !$hasAvailablePitches) {
            return [
                'phase' => 'pitching',
                'pitchSecondsLeft' => 0,
                'readyCount' => $readyCount,
                'readyNeeded' => $needed,
                'readyMemberIds' => $readyIds,
            ];
        }

        // Majority tapped "Ready to Vote" -> jump straight into Ranked-Choice Voting!
        if ($readyCount >= $needed) {
            return [
                'phase' => 'voting',
                'pitchSecondsLeft' => 0,
                'readyCount' => $readyCount,
                'readyNeeded' => $needed,
                'readyMemberIds' => $readyIds,
            ];
        }

        // Timed turn: first 50% is Pitching, second 50% automatically switches to Ranked-Choice Voting
        $game = $stateMachine->getGame();
        if ($turnInfo['timerMode'] === 'countdown' && $game->timer_running && $game->timer_started_at && $turnInfo['turnDuration'] > 0) {
            $pitchWindow = max(5, intdiv((int) $turnInfo['turnDuration'], 2));
            $elapsed = max(0, now()->timestamp - $game->timer_started_at->timestamp);
            if ($elapsed >= $pitchWindow) {
                return [
                    'phase' => 'voting',
                    'pitchSecondsLeft' => 0,
                    'readyCount' => $readyCount,
                    'readyNeeded' => $needed,
                    'readyMemberIds' => $readyIds,
                ];
            }

            return [
                'phase' => 'pitching',
                'pitchSecondsLeft' => max(0, $pitchWindow - $elapsed),
                'readyCount' => $readyCount,
                'readyNeeded' => $needed,
                'readyMemberIds' => $readyIds,
            ];
        }

        return [
            'phase' => 'pitching',
            'pitchSecondsLeft' => 0,
            'readyCount' => $readyCount,
            'readyNeeded' => $needed,
            'readyMemberIds' => $readyIds,
        ];
    }

    /**
     * Toggle a teammate's "Ready to Vote" signal during Phase 1 (Pitching).
     */
    public function toggleReadyToVote(Game $game, Round $round, TeamMember $member): bool
    {
        if ($round->status !== RoundStatus::Collecting->value || !$member->player_id) {
            return false;
        }

        $team = $member->team;
        if (!$team || !$team->isActive()) {
            return false;
        }

        $key = self::readyToVoteCacheKey($round->id, $team->id);
        $readyIds = Cache::get($key, []);
        if (!is_array($readyIds)) {
            $readyIds = [];
        }

        if (in_array($member->id, $readyIds, true)) {
            $readyIds = array_values(array_diff($readyIds, [$member->id]));
        } else {
            $readyIds[] = $member->id;
        }

        Cache::put($key, $readyIds, now()->addMinutes(10));
        safe_broadcast(new TeamHuddleUpdated($game, $team->id));

        return true;
    }

    /**
     * Record a teammate's round confidence and/or 2x Double vote during Intro.
     */
    public function updateIntroSignal(
        Game $game,
        Round $round,
        TeamMember $member,
        ?string $confidence = null,
        ?bool $voteDouble = null
    ): bool {
        if ($round->status !== RoundStatus::Intro->value || !$member->player_id) {
            return false;
        }

        $team = $member->team;
        if (!$team || !$team->isActive()) {
            return false;
        }

        $signal = TeamRoundSignal::firstOrNew([
            'round_id' => $round->id,
            'team_member_id' => $member->id,
        ]);
        $signal->player_id = $team->id;

        if ($confidence !== null && in_array($confidence, ['low', 'medium', 'high'], true)) {
            $signal->confidence = $confidence;
        }

        if ($voteDouble !== null) {
            $signal->vote_double = $voteDouble && $team->canUseDouble();
        }

        $signal->save();

        $this->syncTeamRoundDouble($round, $team);
        safe_broadcast(new TeamHuddleUpdated($game, $team->id));

        return true;
    }

    /**
     * Sync the team's RoundDouble record based on majority vote during Intro.
     */
    public function syncTeamRoundDouble(Round $round, Player $team): bool
    {
        if (!$team->canUseDouble()) {
            RoundDouble::where('round_id', $round->id)
                ->where('player_id', $team->id)
                ->delete();
            return false;
        }

        $activeMemberIds = $team->activeTeamMembers()->pluck('id');
        $needed = $this->majorityNeeded($team);

        $yesVotes = TeamRoundSignal::where('round_id', $round->id)
            ->where('player_id', $team->id)
            ->whereIn('team_member_id', $activeMemberIds)
            ->where('vote_double', true)
            ->count();

        if ($yesVotes >= $needed) {
            RoundDouble::firstOrCreate([
                'round_id' => $round->id,
                'player_id' => $team->id,
            ]);
            return true;
        }

        RoundDouble::where('round_id', $round->id)
            ->where('player_id', $team->id)
            ->delete();
        return false;
    }

    /**
     * Pitch a new answer suggestion (starts at 0 votes — teammates rank/vote in Phase 2).
     * Returns ['ok' => bool, 'locked' => bool, 'error' => ?string]
     */
    public function pitchSuggestion(
        GameStateMachine $stateMachine,
        Round $round,
        TeamMember $member,
        string $rawText,
        string $confidence = 'guess'
    ): array {
        $game = $stateMachine->getGame();

        if ($round->status !== RoundStatus::Collecting->value || !$member->player_id) {
            return ['ok' => false, 'locked' => false, 'error' => 'Round is not accepting answers right now.'];
        }

        $team = $member->team;
        if (!$team || !$team->isActive()) {
            return ['ok' => false, 'locked' => false, 'error' => 'You are not assigned to an active team.'];
        }

        if (PlayerAnswer::where('round_id', $round->id)->where('player_id', $team->id)->exists()) {
            return ['ok' => false, 'locked' => true, 'error' => 'Your team already locked in an answer.'];
        }

        if (self::getRunoffMode($round->id, $team->id) === 'tie') {
            return ['ok' => false, 'locked' => false, 'error' => 'Tiebreaker vote in progress — rank the tied answers below!'];
        }

        $text = trim($rawText);
        if ($text === '') {
            return ['ok' => false, 'locked' => false, 'error' => 'Enter an answer before pitching.'];
        }

        if (!$game->allowsDuplicates() && $stateMachine->isDuplicateSubmission($round, $text, $team->id)) {
            $turnInfo = $stateMachine->getCurrentTurnInfo();
            $freshSeconds = (($turnInfo['currentPlayer']?->id ?? null) === $team->id)
                ? $stateMachine->refreshTurnTimerOnDuplicate()
                : 0;
            $message = $freshSeconds > 0
                ? "That answer was already taken by another team — fresh {$freshSeconds}s on the clock!"
                : 'That answer was already taken by another team — try another!';
            return ['ok' => false, 'locked' => false, 'error' => $message];
        }

        if (!in_array($confidence, ['guess', 'confident', 'certain'], true)) {
            $confidence = 'guess';
        }

        $normalized = $this->matcher->normalize($text);

        $existing = TeamSuggestion::where('round_id', $round->id)
            ->where('player_id', $team->id)
            ->get()
            ->first(fn ($s) => $this->matcher->normalize($s->text) === $normalized);

        if ($existing) {
            return ['ok' => false, 'locked' => false, 'error' => 'That answer is already pitched — vote for it once voting begins!'];
        }

        TeamSuggestion::create([
            'round_id' => $round->id,
            'player_id' => $team->id,
            'team_member_id' => $member->id,
            'text' => $text,
            'confidence' => $confidence,
        ]);

        safe_broadcast(new TeamHuddleUpdated($game, $team->id));

        return ['ok' => true, 'locked' => false, 'error' => null];
    }

    /**
     * Ranked-choice vote: tap an unranked suggestion to append it as your next choice (#1, #2, #3...),
     * or tap an already-ranked suggestion to remove it and compact remaining ranks.
     * Kept under voteSuggestion() name for full API compatibility.
     */
    public function voteSuggestion(
        GameStateMachine $stateMachine,
        Round $round,
        TeamMember $member,
        string $suggestionId
    ): array {
        $game = $stateMachine->getGame();

        if ($round->status !== RoundStatus::Collecting->value || !$member->player_id) {
            return ['ok' => false, 'locked' => false, 'error' => 'Round is not accepting answers right now.'];
        }

        $team = $member->team;
        if (!$team || !$team->isActive()) {
            return ['ok' => false, 'locked' => false, 'error' => 'You are not assigned to an active team.'];
        }

        if (PlayerAnswer::where('round_id', $round->id)->where('player_id', $team->id)->exists()) {
            return ['ok' => false, 'locked' => true, 'error' => 'Your team already locked in an answer.'];
        }

        $suggestion = TeamSuggestion::where('id', $suggestionId)
            ->where('round_id', $round->id)
            ->where('player_id', $team->id)
            ->first();

        if (!$suggestion) {
            return ['ok' => false, 'locked' => false, 'error' => 'Suggestion not found.'];
        }

        if (!$game->allowsDuplicates() && $stateMachine->isDuplicateSubmission($round, $suggestion->text, $team->id)) {
            $turnInfo = $stateMachine->getCurrentTurnInfo();
            $freshSeconds = (($turnInfo['currentPlayer']?->id ?? null) === $team->id)
                ? $stateMachine->refreshTurnTimerOnDuplicate()
                : 0;
            $message = $freshSeconds > 0
                ? "Another team already took that answer — fresh {$freshSeconds}s to pick another!"
                : 'Another team already took that answer — pick a different one!';
            return ['ok' => false, 'locked' => false, 'error' => $message];
        }

        DB::transaction(function () use ($round, $member, $suggestion) {
            $myVotes = TeamSuggestionVote::where('round_id', $round->id)
                ->where('team_member_id', $member->id)
                ->orderBy('rank')
                ->get();

            $existing = $myVotes->firstWhere('team_suggestion_id', $suggestion->id);

            if ($existing) {
                // Toggle off and re-compact remaining ranks (1, 2, 3...)
                $remainingIds = $myVotes
                    ->reject(fn ($v) => $v->id === $existing->id)
                    ->pluck('team_suggestion_id')
                    ->values()
                    ->all();

                TeamSuggestionVote::where('round_id', $round->id)
                    ->where('team_member_id', $member->id)
                    ->delete();

                foreach ($remainingIds as $idx => $sId) {
                    TeamSuggestionVote::create([
                        'round_id' => $round->id,
                        'team_suggestion_id' => $sId,
                        'team_member_id' => $member->id,
                        'rank' => $idx + 1,
                    ]);
                }
            } else {
                $nextRank = ($myVotes->max('rank') ?? 0) + 1;
                TeamSuggestionVote::create([
                    'round_id' => $round->id,
                    'team_suggestion_id' => $suggestion->id,
                    'team_member_id' => $member->id,
                    'rank' => $nextRank,
                ]);
            }
        });

        // Check if strict majority now has the same #1 choice on this team's turn -> auto-lock immediately!
        $locked = $this->tryLockMajorityOnTurn($stateMachine, $round, $team, $suggestion);
        safe_broadcast(new TeamHuddleUpdated($game, $team->id));

        return ['ok' => true, 'locked' => $locked, 'error' => null];
    }

    /**
     * Clear a teammate's ranked-choice ballot so they can re-order from scratch.
     */
    public function clearBallot(Game $game, Round $round, TeamMember $member): void
    {
        if (!$member->player_id) {
            return;
        }

        TeamSuggestionVote::where('round_id', $round->id)
            ->where('team_member_id', $member->id)
            ->delete();

        safe_broadcast(new TeamHuddleUpdated($game, $member->player_id));
    }

    /**
     * If it is currently this team's turn and the given suggestion reached strict majority
     * of #1 choices, lock it in as the team's official answer and advance the turn.
     */
    public function tryLockMajorityOnTurn(
        GameStateMachine $stateMachine,
        Round $round,
        Player $team,
        TeamSuggestion $suggestion
    ): bool {
        $turnInfo = $stateMachine->getCurrentTurnInfo();
        if (($turnInfo['currentPlayer']?->id ?? null) !== $team->id) {
            return false;
        }

        $game = $stateMachine->getGame();
        if (!$game->allowsDuplicates() && $stateMachine->isDuplicateSubmission($round, $suggestion->text, $team->id)) {
            return false;
        }

        $activeMemberIds = $team->activeTeamMembers()->pluck('id');
        $needed = $this->majorityNeeded($team);

        $firstChoiceVotes = TeamSuggestionVote::where('team_suggestion_id', $suggestion->id)
            ->where('rank', 1)
            ->whereIn('team_member_id', $activeMemberIds)
            ->count();

        if ($firstChoiceVotes < $needed) {
            return false;
        }

        self::clearRunoffMode($round->id, $team->id);
        $stateMachine->submitPlayerAnswer($team->id, $suggestion->text, null);
        $stateMachine->broadcast();

        return true;
    }

    /**
     * Run Instant-Runoff Voting (Ranked Choice) across all active teammates' ballots
     * for available (non-taken) suggestions.
     *
     * @param  Collection<int, TeamSuggestion>  $available
     * @param  Collection<int, TeamSuggestionVote>  $votes
     * @return array{winner: ?TeamSuggestion, tiedIds: array<int, string>, totalBallots: int}
     */
    public function computeInstantRunoff(Collection $available, Collection $votes): array
    {
        if ($available->isEmpty()) {
            return ['winner' => null, 'tiedIds' => [], 'totalBallots' => 0];
        }

        $availableMap = $available->keyBy('id');
        $remainingIds = $available->pluck('id')->all();

        // Group each voter's ballot in rank order (filtered to available suggestions only)
        $ballots = [];
        foreach ($votes->groupBy('team_member_id') as $memberVotes) {
            $ordered = $memberVotes
                ->sortBy('rank')
                ->pluck('team_suggestion_id')
                ->filter(fn ($id) => isset($availableMap[$id]))
                ->values()
                ->all();
            if (!empty($ordered)) {
                $ballots[] = $ordered;
            }
        }

        if (empty($ballots)) {
            return ['winner' => null, 'tiedIds' => $remainingIds, 'totalBallots' => 0];
        }

        while (count($remainingIds) > 1) {
            $counts = array_fill_keys($remainingIds, 0);
            $activeBallots = 0;

            foreach ($ballots as $ballot) {
                foreach ($ballot as $choiceId) {
                    if (isset($counts[$choiceId])) {
                        $counts[$choiceId]++;
                        $activeBallots++;
                        break;
                    }
                }
            }

            if ($activeBallots === 0) {
                return ['winner' => null, 'tiedIds' => $remainingIds, 'totalBallots' => count($ballots)];
            }

            $maxVotes = max($counts);
            $minVotes = min($counts);

            // Strict majority of active ballots -> instant winner!
            if ($maxVotes * 2 > $activeBallots) {
                $winnerId = array_search($maxVotes, $counts, true);
                return [
                    'winner' => $availableMap[$winnerId],
                    'tiedIds' => [],
                    'totalBallots' => count($ballots),
                ];
            }

            // If all remaining candidates are tied on first-choice votes, check ranked-choice Borda score
            // so 2nd/3rd choices automatically break a 1-1-1 tie when possible!
            if ($maxVotes === $minVotes) {
                $borda = array_fill_keys($remainingIds, 0);
                $nRem = count($remainingIds);
                foreach ($ballots as $ballot) {
                    $pos = 0;
                    foreach ($ballot as $choiceId) {
                        if (isset($borda[$choiceId])) {
                            $borda[$choiceId] += max(1, $nRem - $pos);
                            $pos++;
                        }
                    }
                }

                $minBorda = min($borda);
                $maxBorda = max($borda);
                if ($minBorda === $maxBorda) {
                    // Genuine mathematical tie (every remaining option has identical #1 votes AND ranked score)
                    return ['winner' => null, 'tiedIds' => $remainingIds, 'totalBallots' => count($ballots)];
                }

                // Eliminate the lowest ranked-choice scorer(s) so their voters' next choices transfer!
                $remainingIds = array_values(array_filter($remainingIds, fn ($id) => $borda[$id] > $minBorda));
                continue;
            }

            // Standard IRV elimination: drop all candidates at $minVotes (including 0-vote pitches!)
            $remainingIds = array_values(array_filter($remainingIds, fn ($id) => $counts[$id] > $minVotes));
        }

        if (count($remainingIds) === 1) {
            return [
                'winner' => $availableMap[$remainingIds[0]],
                'tiedIds' => [],
                'totalBallots' => count($ballots),
            ];
        }

        return ['winner' => null, 'tiedIds' => $remainingIds, 'totalBallots' => count($ballots)];
    }

    /**
     * Decide what happens when a team's countdown expires without hitting early majority lock:
     * - No valid (non-taken) suggestions -> 'timeout' (records null / No Answer Provided)
     * - Ranked-Choice IRV produces a clear winner -> 'lock' with that winning suggestion
     * - Exact mathematical tie OR 0 ballots cast on existing pitches -> 'runoff'
     *   (prunes eliminated/taken pitches, clears votes on contenders, forces a fresh 15s vote!)
     *
     * @return array{action: 'lock'|'runoff'|'timeout', text?: string, mode?: 'tie'|'no_votes'}
     */
    public function resolveTimeoutOutcome(GameStateMachine $stateMachine, Round $round, Player $team): array
    {
        $game = $stateMachine->getGame();
        $activeMemberIds = $team->activeTeamMembers()->pluck('id');

        $suggestions = TeamSuggestion::where('round_id', $round->id)
            ->where('player_id', $team->id)
            ->orderBy('created_at')
            ->get();

        $available = $suggestions->filter(
            fn (TeamSuggestion $s) => $game->allowsDuplicates() || !$stateMachine->isDuplicateSubmission($round, $s->text, $team->id)
        )->values();

        if ($available->isEmpty()) {
            self::clearRunoffMode($round->id, $team->id);
            return ['action' => 'timeout'];
        }

        $votes = TeamSuggestionVote::where('round_id', $round->id)
            ->whereIn('team_member_id', $activeMemberIds)
            ->whereIn('team_suggestion_id', $available->pluck('id'))
            ->get();

        $irv = $this->computeInstantRunoff($available, $votes);

        if ($irv['winner'] !== null) {
            self::clearRunoffMode($round->id, $team->id);
            return ['action' => 'lock', 'text' => $irv['winner']->text];
        }

        // Tie or 0 ballots cast -> force a clean 15s runoff vote on ONLY the tied contenders!
        $contenderIds = !empty($irv['tiedIds']) ? $irv['tiedIds'] : $available->pluck('id')->all();
        $mode = $irv['totalBallots'] > 0 ? 'tie' : 'no_votes';

        DB::transaction(function () use ($round, $team, $contenderIds) {
            TeamSuggestion::where('round_id', $round->id)
                ->where('player_id', $team->id)
                ->whereNotIn('id', $contenderIds)
                ->delete();

            TeamSuggestionVote::where('round_id', $round->id)
                ->whereIn('team_suggestion_id', $contenderIds)
                ->delete();
        });

        Cache::put(self::runoffCacheKey($round->id, $team->id), $mode, now()->addMinutes(10));
        safe_broadcast(new TeamHuddleUpdated($game, $team->id));

        return ['action' => 'runoff', 'mode' => $mode];
    }

    /**
     * Build private huddle state for a teammate's device UI.
     */
    public function getHuddleState(GameStateMachine $stateMachine, Round $round, Player $team, ?TeamMember $viewer = null): array
    {
        $game = $stateMachine->getGame();
        $activeMemberIds = $team->activeTeamMembers()->pluck('id');
        $deviceCount = $team->activeTeamMembers()->whereNotNull('session_token')->count();
        $memberCount = $deviceCount > 0 ? $deviceCount : $activeMemberIds->count();
        $needed = $this->majorityNeeded($team);

        // Intro signals
        $signals = TeamRoundSignal::where('round_id', $round->id)
            ->where('player_id', $team->id)
            ->whereIn('team_member_id', $activeMemberIds)
            ->get();

        $mySignal = $viewer ? $signals->firstWhere('team_member_id', $viewer->id) : null;
        $doubleYesCount = $signals->where('vote_double', true)->count();
        $doubleLocked = RoundDouble::where('round_id', $round->id)
            ->where('player_id', $team->id)
            ->exists();

        // Collecting suggestions + ranked-choice votes
        $votes = TeamSuggestionVote::where('round_id', $round->id)
            ->whereIn('team_member_id', $activeMemberIds)
            ->orderBy('rank')
            ->get();

        $myRanksBySuggestion = [];
        if ($viewer) {
            foreach ($votes->where('team_member_id', $viewer->id) as $v) {
                $myRanksBySuggestion[$v->team_suggestion_id] = (int) $v->rank;
            }
        }

        $firstChoiceCounts = $votes->where('rank', 1)->groupBy('team_suggestion_id')->map->count();
        $totalRankMentions = $votes->groupBy('team_suggestion_id')->map->count();

        $allSuggestions = TeamSuggestion::where('round_id', $round->id)
            ->where('player_id', $team->id)
            ->orderBy('created_at')
            ->get();

        $availableSuggestions = $allSuggestions->filter(
            fn (TeamSuggestion $s) => $game->allowsDuplicates() || !$stateMachine->isDuplicateSubmission($round, $s->text, $team->id)
        )->values();

        $irvPreview = $this->computeInstantRunoff($availableSuggestions, $votes);
        $irvLeaderId = $irvPreview['winner']?->id;

        $phaseInfo = $this->getHuddlePhaseInfo($stateMachine, $round, $team, $availableSuggestions->isNotEmpty());

        $suggestions = $allSuggestions
            ->map(function (TeamSuggestion $s) use (
                $firstChoiceCounts,
                $totalRankMentions,
                $myRanksBySuggestion,
                $needed,
                $game,
                $stateMachine,
                $round,
                $team,
                $irvLeaderId
            ) {
                $firstVotes = (int) ($firstChoiceCounts[$s->id] ?? 0);
                $allVotes = (int) ($totalRankMentions[$s->id] ?? 0);
                $isTaken = !$game->allowsDuplicates() && $stateMachine->isDuplicateSubmission($round, $s->text, $team->id);
                $myRank = $myRanksBySuggestion[$s->id] ?? null;

                return [
                    'id' => $s->id,
                    'text' => $s->text,
                    'confidence' => $s->confidence,
                    'votes' => $firstVotes,
                    'total_ranked' => $allVotes,
                    'my_rank' => $myRank,
                    'voted_by_me' => $myRank !== null,
                    'is_taken' => $isTaken,
                    'is_irv_leader' => !$isTaken && $irvLeaderId === $s->id,
                    'has_majority' => !$isTaken && $firstVotes >= $needed,
                ];
            })
            ->sortByDesc('votes')
            ->values()
            ->all();

        $votersCastCount = $votes->pluck('team_member_id')->unique()->count();

        return [
            'memberCount' => $memberCount,
            'majorityNeeded' => $needed,
            'phase' => $phaseInfo['phase'],
            'pitchSecondsLeft' => $phaseInfo['pitchSecondsLeft'],
            'readyToVote' => [
                'count' => $phaseInfo['readyCount'],
                'needed' => $phaseInfo['readyNeeded'],
                'mine' => $viewer ? in_array($viewer->id, $phaseInfo['readyMemberIds'], true) : false,
            ],
            'votersCastCount' => $votersCastCount,
            'myRankedCount' => count($myRanksBySuggestion),
            'roundConfidence' => [
                'low' => $signals->where('confidence', 'low')->count(),
                'medium' => $signals->where('confidence', 'medium')->count(),
                'high' => $signals->where('confidence', 'high')->count(),
                'mine' => $mySignal?->confidence,
            ],
            'doubleVotes' => [
                'count' => $doubleYesCount,
                'needed' => $needed,
                'active' => $doubleLocked,
                'mine' => (bool) ($mySignal?->vote_double ?? false),
                'canUse' => $team->canUseDouble(),
            ],
            'suggestions' => $suggestions,
            'runoffMode' => self::getRunoffMode($round->id, $team->id),
        ];
    }
}
