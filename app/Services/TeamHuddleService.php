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
use Illuminate\Support\Facades\DB;

class TeamHuddleService
{
    protected AnswerMatcher $matcher;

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
     * Pitch a new answer suggestion (or vote on it if already pitched) during Collecting.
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

        $suggestion = DB::transaction(function () use ($round, $team, $member, $text, $confidence, $normalized) {
            // Check if an equivalent suggestion was already pitched by this team
            $existing = TeamSuggestion::where('round_id', $round->id)
                ->where('player_id', $team->id)
                ->get()
                ->first(fn ($s) => $this->matcher->normalize($s->text) === $normalized);

            if (!$existing) {
                $existing = TeamSuggestion::create([
                    'round_id' => $round->id,
                    'player_id' => $team->id,
                    'team_member_id' => $member->id,
                    'text' => $text,
                    'confidence' => $confidence,
                ]);
            }

            // Automatically cast this teammate's vote for the pitched suggestion
            TeamSuggestionVote::updateOrCreate(
                [
                    'round_id' => $round->id,
                    'team_member_id' => $member->id,
                ],
                [
                    'team_suggestion_id' => $existing->id,
                ]
            );

            return $existing;
        });

        $locked = $this->tryLockMajorityOnTurn($stateMachine, $round, $team, $suggestion);
        safe_broadcast(new TeamHuddleUpdated($game, $team->id));

        return ['ok' => true, 'locked' => $locked, 'error' => null];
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

        $stateMachine->submitPlayerAnswer($team->id, $suggestion->text, null);
        $stateMachine->broadcast();

        return true;
    }

    /**
     * When a team's countdown expires without hitting majority, pick the highest-voted
     * available suggestion (earliest pitched breaks ties) so teams don't time out unnecessarily.
     */
    public function resolveTopSuggestionForTimeout(GameStateMachine $stateMachine, Round $round, Player $team): ?string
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

        foreach ($suggestions as $suggestion) {
            if ($game->allowsDuplicates() || !$stateMachine->isDuplicateSubmission($round, $suggestion->text, $team->id)) {
                return $suggestion->text;
            }
        }

        return null;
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
        ];
    }
}
