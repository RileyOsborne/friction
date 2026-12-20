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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TeamHuddleService
{
    public const RUNOFF_SECONDS = 15;

    protected AnswerMatcher $matcher;

    public static function runoffCacheKey(string $roundId, string $teamId): string
    {
        return "team_runoff:{$roundId}:{$teamId}";
    }

    public static function getRunoffMode(string $roundId, string $teamId): ?string
    {
        $val = Cache::get(self::runoffCacheKey($roundId, $teamId));
        return is_string($val) ? $val : null;
    }

    public static function clearRunoffMode(string $roundId, string $teamId): void
    {
        Cache::forget(self::runoffCacheKey($roundId, $teamId));
    }

    public function __construct()
    {
        $this->matcher = new AnswerMatcher();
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
     * Pitch a new answer suggestion (starts at 0 votes — teammates must explicitly tap to vote).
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
            return ['ok' => false, 'locked' => false, 'error' => 'Tiebreaker vote in progress — tap one of the tied answers below!'];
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
            return ['ok' => false, 'locked' => false, 'error' => 'That answer is already on the board — tap it below to cast your vote!'];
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
     * Cast or switch a teammate's vote to a pitched suggestion.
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

        TeamSuggestionVote::updateOrCreate(
            [
                'round_id' => $round->id,
                'team_member_id' => $member->id,
            ],
            [
                'team_suggestion_id' => $suggestion->id,
            ]
        );

        $locked = $this->tryLockMajorityOnTurn($stateMachine, $round, $team, $suggestion);
        safe_broadcast(new TeamHuddleUpdated($game, $team->id));

        return ['ok' => true, 'locked' => $locked, 'error' => null];
    }

    /**
     * If it is currently this team's turn and the given suggestion reached strict majority,
     * lock it in as the team's official answer and advance the turn.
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

        $votes = TeamSuggestionVote::where('team_suggestion_id', $suggestion->id)
            ->whereIn('team_member_id', $activeMemberIds)
            ->count();

        if ($votes < $needed) {
            return false;
        }

        self::clearRunoffMode($round->id, $team->id);
        $stateMachine->submitPlayerAnswer($team->id, $suggestion->text, null);
        $stateMachine->broadcast();

        return true;
    }

    /**
     * Decide what happens when a team's countdown expires without hitting strict majority:
     * - No valid (non-taken) suggestions -> 'timeout' (records null / No Answer Provided)
     * - Clear unique highest vote-getter (> 0 votes) -> 'lock' with that winning suggestion
     * - Tie at the top (e.g. 1-1-1, 2-2) OR 0 votes cast on existing pitches -> 'runoff'
     *   (prunes eliminated/taken pitches, resets votes on contenders, and forces a fresh 15s vote!)
     *
     * @return array{action: 'lock'|'runoff'|'timeout', text?: string, mode?: 'tie'|'no_votes'}
     */
    public function resolveTimeoutOutcome(GameStateMachine $stateMachine, Round $round, Player $team): array
    {
        $game = $stateMachine->getGame();
        $activeMemberIds = $team->activeTeamMembers()->pluck('id');

        $suggestions = TeamSuggestion::where('round_id', $round->id)
            ->where('player_id', $team->id)
            ->withCount([
                'votes as active_votes_count' => fn ($q) => $q->whereIn('team_member_id', $activeMemberIds),
            ])
            ->orderByDesc('active_votes_count')
            ->orderBy('created_at')
            ->get();

        $available = $suggestions->filter(
            fn (TeamSuggestion $s) => $game->allowsDuplicates() || !$stateMachine->isDuplicateSubmission($round, $s->text, $team->id)
        )->values();

        if ($available->isEmpty()) {
            self::clearRunoffMode($round->id, $team->id);
            return ['action' => 'timeout'];
        }

        $topVotes = (int) $available->first()->active_votes_count;
        $topContenders = $available->filter(fn (TeamSuggestion $s) => (int) $s->active_votes_count === $topVotes)->values();

        // Unique clear winner with at least 1 explicit vote -> lock it in!
        if ($topVotes > 0 && $topContenders->count() === 1) {
            self::clearRunoffMode($round->id, $team->id);
            return ['action' => 'lock', 'text' => $topContenders->first()->text];
        }

        // Tie (2+ tied leaders) or nobody cast a vote yet (0 votes) -> force a fresh runoff vote!
        $contenderIds = $topContenders->pluck('id')->all();
        $mode = $topVotes > 0 ? 'tie' : 'no_votes';

        DB::transaction(function () use ($round, $team, $contenderIds) {
            // Remove eliminated/taken suggestions so only the active runoff contenders remain
            TeamSuggestion::where('round_id', $round->id)
                ->where('player_id', $team->id)
                ->whereNotIn('id', $contenderIds)
                ->delete();

            // Clear votes on the remaining contenders so everyone casts a decisive runoff vote
            TeamSuggestionVote::where('round_id', $round->id)
                ->whereIn('team_suggestion_id', $contenderIds)
                ->delete();
        });

        Cache::put(self::runoffCacheKey($round->id, $team->id), $mode, now()->addMinutes(10));
        safe_broadcast(new TeamHuddleUpdated($game, $team->id));

        return ['action' => 'runoff', 'mode' => $mode];
    }

    /**
     * Build private huddle state for a teammate's phone UI.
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

        // Collecting suggestions + votes
        $votes = TeamSuggestionVote::where('round_id', $round->id)
            ->whereIn('team_member_id', $activeMemberIds)
            ->get();
        $myVotedSuggestionId = $viewer ? ($votes->firstWhere('team_member_id', $viewer->id)?->team_suggestion_id) : null;
        $votesBySuggestion = $votes->groupBy('team_suggestion_id')->map->count();

        $suggestions = TeamSuggestion::where('round_id', $round->id)
            ->where('player_id', $team->id)
            ->orderBy('created_at')
            ->get()
            ->map(function (TeamSuggestion $s) use ($votesBySuggestion, $myVotedSuggestionId, $needed, $game, $stateMachine, $round, $team) {
                $voteCount = (int) ($votesBySuggestion[$s->id] ?? 0);
                $isTaken = !$game->allowsDuplicates() && $stateMachine->isDuplicateSubmission($round, $s->text, $team->id);

                return [
                    'id' => $s->id,
                    'text' => $s->text,
                    'confidence' => $s->confidence,
                    'votes' => $voteCount,
                    'voted_by_me' => $myVotedSuggestionId === $s->id,
                    'is_taken' => $isTaken,
                    'has_majority' => !$isTaken && $voteCount >= $needed,
                ];
            })
            ->sortByDesc('votes')
            ->values()
            ->all();

        return [
            'memberCount' => $memberCount,
            'majorityNeeded' => $needed,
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
