<?php

namespace Tests\Feature;

use App\DTOs\GameStateDTO;
use App\Enums\RoundStatus;
use App\Models\Answer;
use App\Models\Category;
use App\Models\Game;
use App\Models\Player;
use App\Models\PlayerAnswer;
use App\Models\Round;
use App\Models\RoundDouble;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\GameStateMachine;
use App\Services\PlayerConnectionService;
use App\Services\TeamHuddleService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Volt\Volt;
use Tests\TestCase;

class GameModesTest extends TestCase
{
    use RefreshDatabase;

    private function createCategoryWithAnswers(): Category
    {
        $category = Category::factory()->create(['title' => 'Top 10 Countries']);
        $items = [
            1 => 'United States',
            2 => 'China',
            3 => 'Japan',
            4 => 'Germany',
            5 => 'France',
            6 => 'United Kingdom',
            7 => 'Italy',
            8 => 'Canada',
            9 => 'Spain',
            10 => 'South Korea',
            11 => 'Brazil',
            12 => 'Australia',
        ];

        foreach ($items as $pos => $text) {
            Answer::factory()->create([
                'category_id' => $category->id,
                'text' => $text,
                'position' => $pos,
                'points' => $pos <= 10 ? $pos : -5,
                'is_friction' => $pos > 10,
            ]);
        }

        return $category;
    }

    public function test_classic_mode_locks_double_during_intro_and_blocks_duplicates(): void
    {
        Event::fake();

        $category = $this->createCategoryWithAnswers();
        $game = Game::factory()->create([
            'mode' => Game::MODE_CLASSIC,
            'allow_duplicates' => false,
            'status' => 'playing',
            'current_round' => 1,
            'total_rounds' => 2,
            'player_count' => 2,
            'doubles_per_player' => 1,
            'double_multiplier' => 2,
        ]);

        $p1 = Player::factory()->create(['game_id' => $game->id, 'name' => 'Alice', 'position' => 1]);
        $p2 = Player::factory()->create(['game_id' => $game->id, 'name' => 'Bob', 'position' => 2]);

        $round = Round::factory()->create([
            'game_id' => $game->id,
            'round_number' => 1,
            'category_id' => $category->id,
            'status' => RoundStatus::Intro->value,
        ]);

        $sm = new GameStateMachine($game);

        // Toggle 2x during Intro -> succeeds
        $this->assertTrue($sm->toggleRoundDouble($p1->id));
        $this->assertTrue($sm->hasRoundDouble($round, $p1->id));

        // Transition to Collecting
        $sm->startCollecting();
        $round->refresh();

        // Attempting to toggle 2x during Collecting is rejected
        $this->assertFalse($sm->toggleRoundDouble($p2->id));
        $this->assertFalse($sm->hasRoundDouble($round, $p2->id));

        // Player 1 submits via Livewire phone UI -> 2x is automatically applied from Intro lock-in
        $this->mock(PlayerConnectionService::class, function ($mock) use ($p1, $p2) {
            $mock->shouldReceive('heartbeat')->andReturn(null);
            $mock->shouldReceive('isActive')->andReturn(true);
            $mock->shouldReceive('getActivePlayers')->andReturn(collect([$p1, $p2]));
        });

        session(['player_token' => 'tok-1', 'player_id' => $p1->id]);
        Volt::test('pages.player.play', ['game' => $game])
            ->set('answerText', 'France')
            ->call('submitAnswer')
            ->assertSet('hasSubmitted', true);

        $p1Answer = PlayerAnswer::where('round_id', $round->id)->where('player_id', $p1->id)->first();
        $this->assertNotNull($p1Answer);
        $this->assertTrue((bool) $p1Answer->was_doubled);
        $this->assertSame(10, $p1Answer->points_awarded); // #5 * 2 = 10

        // Player 2 tries submitting duplicate "France" -> blocked with inline error
        session(['player_token' => 'tok-2', 'player_id' => $p2->id]);
        Volt::test('pages.player.play', ['game' => $game])
            ->set('answerText', 'france')
            ->call('submitAnswer')
            ->assertSet('hasSubmitted', false)
            ->assertSet('submitError', 'That answer was already taken — you have a fresh 15s to enter a new answer!');

        $this->assertDatabaseMissing('player_answers', [
            'round_id' => $round->id,
            'player_id' => $p2->id,
        ]);
    }

    public function test_blind_mode_allows_simultaneous_duplicates_hides_answers_in_dto_and_times_out_all_remaining(): void
    {
        Event::fake();

        $category = $this->createCategoryWithAnswers();
        $game = Game::factory()->create([
            'mode' => Game::MODE_BLIND,
            'allow_duplicates' => true,
            'status' => 'playing',
            'current_round' => 1,
            'total_rounds' => 10,
            'player_count' => 3,
            'thinking_time' => 45,
            'turn_time' => 0,
            'not_on_list_penalty' => -3,
        ]);

        $p1 = Player::factory()->create(['game_id' => $game->id, 'name' => 'Alpha', 'position' => 1]);
        $p2 = Player::factory()->create(['game_id' => $game->id, 'name' => 'Beta', 'position' => 2]);
        $p3 = Player::factory()->create(['game_id' => $game->id, 'name' => 'Gamma', 'position' => 3]);

        $round = Round::factory()->create([
            'game_id' => $game->id,
            'round_number' => 1,
            'category_id' => $category->id,
            'status' => RoundStatus::Intro->value,
        ]);

        $sm = new GameStateMachine($game);
        $sm->startCollecting();

        // Player 2 submits BEFORE Player 1 (simultaneous!) and Player 1 submits the exact same answer
        $sm->submitPlayerAnswer($p2->id, 'South Korea');
        $sm->submitPlayerAnswer($p1->id, 'South Korea');

        $this->assertDatabaseCount('player_answers', 2);
        $this->assertSame(10, PlayerAnswer::where('player_id', $p1->id)->first()->points_awarded);
        $this->assertSame(10, PlayerAnswer::where('player_id', $p2->id)->first()->points_awarded);

        // During Collecting, GameStateDTO MUST hide answerText for Blind Mode
        $dto = $sm->buildState();
        $this->assertSame(Game::MODE_BLIND, $dto['gameMode']);
        $this->assertTrue($dto['allowDuplicates']);
        $this->assertCount(2, $dto['collectedAnswers']);
        foreach ($dto['collectedAnswers'] as $ca) {
            $this->assertNull($ca['answerText']);
            $this->assertTrue($ca['hidden']);
        }

        // Expire the shared timer -> Player 3 automatically receives null input_text (No Answer Provided, -3)
        $game->update(['timer_started_at' => now()->subSeconds(60)]);
        $sm->refresh();
        $this->assertTrue($sm->checkAndHandleTimeout());

        $p3Answer = PlayerAnswer::where('round_id', $round->id)->where('player_id', $p3->id)->first();
        $this->assertNotNull($p3Answer);
        $this->assertNull($p3Answer->input_text);
        $this->assertSame(-3, $p3Answer->points_awarded);
    }

    public function test_team_mode_full_flow_join_intro_huddle_majority_lock_timeout_and_no_teammate_names_on_tv(): void
    {
        Event::fake();

        $user = User::factory()->create();
        $category = $this->createCategoryWithAnswers();

        $game = Game::factory()->create([
            'user_id' => $user->id,
            'mode' => Game::MODE_CLASSIC,
            'status' => 'draft',
            'join_code' => 'TEAM99',
            'player_count' => 0,
        ]);

        // GM switches game to Team Mode via Livewire Setup component -> sets 90/30/2 defaults without pre-filling teams
        $this->actingAs($user);
        Volt::test('pages.games.show', ['game' => $game])
            ->call('setGameMode', Game::MODE_TEAM)
            ->set('newPlayerName', 'Red Rockets')
            ->call('addPlayer')
            ->set('newPlayerName', 'Blue Comets')
            ->call('addPlayer');

        $game->refresh();
        $this->assertSame(Game::MODE_TEAM, $game->mode);
        $this->assertSame(90, $game->thinking_time);
        $this->assertSame(30, $game->turn_time);
        $this->assertSame(2, $game->doubles_per_player);
        $this->assertCount(2, $game->players);

        $teamA = $game->players()->orderBy('position')->first();
        $teamB = $game->players()->orderBy('position')->skip(1)->first();

        // 3 players join Team A, 2 players join Team B via PlayerJoinController
        $this->withoutMiddleware(ValidateCsrfToken::class)
            ->post(route('player.register', $game->join_code), ['name' => 'SecretAlice', 'team_id' => $teamA->id])
            ->assertRedirect(route('player.play', $game));
        $this->withoutMiddleware(ValidateCsrfToken::class)
            ->post(route('player.register', $game->join_code), ['name' => 'SecretBob', 'team_id' => $teamA->id])
            ->assertRedirect(route('player.play', $game));
        $this->withoutMiddleware(ValidateCsrfToken::class)
            ->post(route('player.register', $game->join_code), ['name' => 'SecretCarol', 'team_id' => $teamA->id])
            ->assertRedirect(route('player.play', $game));

        // Auto-assign balances remaining joiners into Team B
        $this->withoutMiddleware(ValidateCsrfToken::class)
            ->post(route('player.register', $game->join_code), ['name' => 'SecretDave', 'team_id' => '__auto__'])
            ->assertRedirect(route('player.play', $game));
        $this->withoutMiddleware(ValidateCsrfToken::class)
            ->post(route('player.register', $game->join_code), ['name' => 'SecretEve', 'team_id' => '__auto__'])
            ->assertRedirect(route('player.play', $game));

        $this->assertSame(3, $teamA->activeTeamMembers()->count());
        $this->assertSame(2, $teamB->activeTeamMembers()->count());

        $alice = TeamMember::where('name', 'SecretAlice')->first();
        $bob = TeamMember::where('name', 'SecretBob')->first();
        $carol = TeamMember::where('name', 'SecretCarol')->first();
        $dave = TeamMember::where('name', 'SecretDave')->first();

        // Start Round 1 in Intro phase
        $game->update(['status' => 'playing', 'current_round' => 1, 'total_rounds' => 2]);
        $round = Round::factory()->create([
            'game_id' => $game->id,
            'round_number' => 1,
            'category_id' => $category->id,
            'status' => RoundStatus::Intro->value,
        ]);

        $huddle = new TeamHuddleService();
        $sm = new GameStateMachine($game);

        // Team A (3 members -> majority = 2): Alice votes High + 2x (1/2, not locked yet)
        $huddle->updateIntroSignal($game, $round, $alice, 'high', true);
        $this->assertFalse($sm->hasRoundDouble($round, $teamA->id));

        // Bob votes High + 2x (2/2 -> strict majority locks 2x for Team A!)
        $huddle->updateIntroSignal($game, $round, $bob, 'high', true);
        $this->assertTrue($sm->hasRoundDouble($round, $teamA->id));

        // Transition to Collecting (Team A is up first!)
        $sm->startCollecting();
        $round->refresh();

        // Team B (waiting, NOT their turn) pitches "Italy" (starts at 0 votes) & Dave votes for it (1/2) -> does not lock Team B early
        $resB = $huddle->pitchSuggestion($sm, $round, $dave, 'Italy', 'confident');
        $this->assertTrue($resB['ok']);
        $this->assertFalse($resB['locked']);
        $stateB = $huddle->getHuddleState($sm, $round, $teamB, $dave);
        $italySuggestion = collect($stateB['suggestions'])->firstWhere('text', 'Italy');
        $this->assertSame(0, $italySuggestion['votes']);
        $huddle->voteSuggestion($sm, $round, $dave, $italySuggestion['id']);
        $this->assertDatabaseMissing('player_answers', ['round_id' => $round->id, 'player_id' => $teamB->id]);

        // Team A (on turn): Alice pitches "Japan" (starts at 0 votes -> not locked)
        $resA1 = $huddle->pitchSuggestion($sm, $round, $alice, 'Japan', 'guess');
        $this->assertTrue($resA1['ok']);
        $this->assertFalse($resA1['locked']);

        // Bob pitches "South Korea" as 'certain' (starts at 0 votes -> not locked)
        $resA2 = $huddle->pitchSuggestion($sm, $round, $bob, 'South Korea', 'certain');
        $this->assertTrue($resA2['ok']);
        $this->assertFalse($resA2['locked']);

        // Bob votes for "South Korea" (1/2 -> not locked yet), then Carol votes for it -> hits 2/3 majority -> AUTO-LOCKS Team A!
        $stateA = $huddle->getHuddleState($sm, $round, $teamA, $carol);
        $skSuggestion = collect($stateA['suggestions'])->firstWhere('text', 'South Korea');
        $this->assertNotNull($skSuggestion);
        $this->assertSame(0, $skSuggestion['votes']);

        $resA2Vote = $huddle->voteSuggestion($sm, $round, $bob, $skSuggestion['id']);
        $this->assertTrue($resA2Vote['ok']);
        $this->assertFalse($resA2Vote['locked']);

        $resA3 = $huddle->voteSuggestion($sm, $round, $carol, $skSuggestion['id']);
        $this->assertTrue($resA3['ok']);
        $this->assertTrue($resA3['locked']);

        $teamAAnswer = PlayerAnswer::where('round_id', $round->id)->where('player_id', $teamA->id)->first();
        $this->assertNotNull($teamAAnswer);
        $this->assertSame('South Korea', $teamAAnswer->input_text);
        $this->assertTrue((bool) $teamAAnswer->was_doubled);
        $this->assertSame(20, $teamAAnswer->points_awarded); // #10 * 2 = 20

        // Now it's Team B's turn! Expire Team B's timer -> Dave's "Italy" has a clear 1-0 lead, so it auto-locks (#7)!
        $game->refresh();
        $game->update(['timer_started_at' => now()->subSeconds(60)]);
        $sm->refresh();
        $this->assertTrue($sm->checkAndHandleTimeout());

        $teamBAnswer = PlayerAnswer::where('round_id', $round->id)->where('player_id', $teamB->id)->first();
        $this->assertNotNull($teamBAnswer);
        $this->assertSame('Italy', $teamBAnswer->input_text);
        $this->assertSame(7, $teamBAnswer->points_awarded);

        // Verify GameStateDTO and Presentation page NEVER leak teammate names — only Team Names!
        $dtoJson = json_encode($sm->buildState());
        $this->assertStringContainsString('Red Rockets', $dtoJson);
        $this->assertStringContainsString('Blue Comets', $dtoJson);
        foreach (['SecretAlice', 'SecretBob', 'SecretCarol', 'SecretDave', 'SecretEve'] as $secretName) {
            $this->assertStringNotContainsString($secretName, $dtoJson);
        }

        $presentResponse = $this->get(route('games.present', $game));
        $presentResponse->assertOk();
        $presentResponse->assertSee('Red Rockets');
        $presentResponse->assertSee('Blue Comets');
        $presentResponse->assertDontSee('SecretAlice');
        $presentResponse->assertDontSee('SecretDave');

        // Verify all game URLs use the 6-char join_code cleanly with no ULID fallbacks
        $this->assertStringEndsWith('/games/' . $game->join_code, route('games.show', $game));
        $this->assertStringEndsWith('/control/' . $game->join_code, route('games.control', $game));
        $this->assertStringEndsWith('/present/' . $game->join_code, route('games.present', $game));
        $this->assertStringEndsWith('/play/' . $game->join_code, route('player.play', $game));
        $this->assertStringEndsWith('/join/' . $game->join_code, route('player.select', $game));

        $this->get(route('games.present.index'))->assertOk()->assertSee('TV / Display Presentation');
        $this->get(route('games.present', strtolower($game->join_code)))
            ->assertOk()
            ->assertSee('Red Rockets')
            ->assertDontSee('SecretAlice');
    }

    public function test_players_persist_across_team_clear_and_mode_switches_and_404s_are_branded(): void
    {
        Event::fake();

        $user = User::factory()->create();
        $game = Game::factory()->create([
            'user_id' => $user->id,
            'mode' => Game::MODE_TEAM,
            'status' => 'draft',
            'join_code' => 'PERS01',
            'player_count' => 0,
        ]);

        $team = Player::factory()->create(['game_id' => $game->id, 'name' => 'Alpha', 'position' => 1]);

        // Player joins Team Mode on a device
        $this->withoutMiddleware(ValidateCsrfToken::class)
            ->post(route('player.register', $game->join_code), ['name' => 'Riley', 'team_id' => $team->id])
            ->assertRedirect(route('player.play', $game));

        $member = TeamMember::where('game_id', $game->id)->where('name', 'Riley')->firstOrFail();
        $originalToken = $member->session_token;

        // GM deletes the team while Riley is in the lobby -> Riley persists as unassigned (no 404, not removed)
        $this->actingAs($user);
        Volt::test('pages.games.show', ['game' => $game])
            ->call('removePlayer', $team->id);

        $member->refresh();
        $this->assertNull($member->player_id);

        session(['team_member_token' => $originalToken, 'team_member_id' => $member->id, 'player_id' => null]);
        Volt::test('pages.player.play', ['game' => $game])
            ->call('loadCurrentState')
            ->assertSee('Waiting For Team')
            ->assertDontSee("You've Been Removed");

        // GM switches Team Mode -> Blind Mode -> Riley automatically migrates to a solo Player + PlayerSession with same token!
        Volt::test('pages.games.show', ['game' => $game->fresh()])
            ->call('setGameMode', Game::MODE_BLIND);

        $game->refresh();
        $this->assertSame(Game::MODE_BLIND, $game->mode);
        $migratedPlayer = $game->players()->where('name', 'Riley')->first();
        $this->assertNotNull($migratedPlayer);
        $this->assertDatabaseHas('player_sessions', [
            'game_id' => $game->id,
            'player_id' => $migratedPlayer->id,
            'session_token' => $originalToken,
        ]);

        // Player's still-open /play/{game} screen recovers seamlessly on next poll!
        Volt::test('pages.player.play', ['game' => $game])
            ->call('loadCurrentState')
            ->assertSee("You're In", false)
            ->assertSee('Blind Mode')
            ->assertDontSee("You've Been Removed", false);

        // Branded 404s for players, GM, and unknown routes
        $this->get('/play/01missinggameid00000000000')
            ->assertStatus(404)
            ->assertSee('Game No Longer Exists')
            ->assertSee('Join a New Game');

        $this->get('/join/NOPE99')
            ->assertStatus(404)
            ->assertSee('Game No Longer Exists')
            ->assertSee('Join a New Game');

        $this->actingAs($user)
            ->get('/games/01missinggameid00000000000')
            ->assertStatus(404)
            ->assertSee('Game Not Found')
            ->assertSee('Back to Games Dashboard')
            ->assertDontSee('Host Sign In');

        $this->actingAs($user)
            ->get('/nonexistent-route-xyz')
            ->assertStatus(404)
            ->assertSee('Page Not Found')
            ->assertSee('Back to Games Dashboard')
            ->assertDontSee('Host Sign In');
    }

    public function test_topic_tag_filter_supports_exclude_and_only_selection_for_randomize(): void
    {
        $user = User::factory()->create();
        $history = \App\Models\Topic::create(['user_id' => $user->id, 'name' => 'History']);
        $christmas = \App\Models\Topic::create(['user_id' => $user->id, 'name' => 'Christmas']);
        $science = \App\Models\Topic::create(['user_id' => $user->id, 'name' => 'Science']);
        $movies = \App\Models\Topic::create(['user_id' => $user->id, 'name' => 'Movies']);

        $makeCat = function (string $title, \App\Models\Topic $topic) use ($user): Category {
            $cat = Category::factory()->create(['user_id' => $user->id, 'topic_id' => $topic->id, 'title' => $title]);
            for ($i = 1; $i <= 10; $i++) {
                Answer::create([
                    'category_id' => $cat->id,
                    'text' => "{$title} Item {$i}",
                    'display_text' => "{$title} Item {$i}",
                    'position' => $i,
                    'points' => $i,
                    'is_friction' => false,
                ]);
            }
            return $cat;
        };

        $cHist = $makeCat('Ancient Wars', $history);
        $cXmas = $makeCat('Christmas Songs', $christmas);
        $cSci = $makeCat('Chemical Elements', $science);
        $cMov = $makeCat('Top Films', $movies);

        $game = Game::factory()->create([
            'user_id' => $user->id,
            'mode' => Game::MODE_BLIND,
            'total_rounds' => 2,
            'status' => 'draft',
        ]);
        Player::factory()->create(['game_id' => $game->id, 'name' => 'Alice', 'position' => 1]);

        $this->actingAs($user);

        // 1. Exclude History & Christmas -> Randomize All only picks from Science & Movies
        $component = Volt::test('pages.games.show', ['game' => $game])
            ->call('toggleTopicTag', $history->id)
            ->call('toggleTopicTag', $christmas->id)
            ->call('randomizeAllCategories');

        $pickedIds = array_values($component->get('roundCategories'));
        $this->assertCount(2, $pickedIds);
        $this->assertNotContains($cHist->id, $pickedIds);
        $this->assertNotContains($cXmas->id, $pickedIds);
        $this->assertEqualsCanonicalizing([$cSci->id, $cMov->id], $pickedIds);

        // 2. Clear All, then select ONLY Christmas & Science -> Randomize All only picks those two
        $component
            ->call('clearAllTopics')
            ->call('toggleTopicTag', $christmas->id)
            ->call('toggleTopicTag', $science->id)
            ->call('randomizeAllCategories');

        $onlyPicked = array_values($component->get('roundCategories'));
        $this->assertEqualsCanonicalizing([$cXmas->id, $cSci->id], $onlyPicked);
    }

    public function test_fuzzy_duplicate_collision_blocks_answer_and_grants_fresh_turn_timer(): void
    {
        Event::fake();

        $user = User::factory()->create();
        $category = Category::factory()->create(['user_id' => $user->id, 'title' => 'Famous Paintings']);
        Answer::create([
            'category_id' => $category->id,
            'position' => 1,
            'text' => 'The Starry Night',
            'display_text' => 'The Starry Night',
            'points' => 1,
            'is_friction' => false,
        ]);
        Answer::create([
            'category_id' => $category->id,
            'position' => 2,
            'text' => 'Mona Lisa',
            'display_text' => 'Mona Lisa',
            'points' => 2,
            'is_friction' => false,
        ]);

        $game = Game::factory()->create([
            'user_id' => $user->id,
            'mode' => Game::MODE_CLASSIC,
            'status' => 'playing',
            'show_rules' => false,
            'current_round' => 1,
            'total_rounds' => 1,
            'thinking_time' => 60,
            'turn_time' => 15,
            'join_code' => 'STAR01',
        ]);

        $p1 = Player::factory()->create(['game_id' => $game->id, 'name' => 'Wife', 'position' => 1, 'color' => '#38BDF8']);
        $p2 = Player::factory()->create(['game_id' => $game->id, 'name' => 'Riley', 'position' => 2, 'color' => '#F43F5E']);

        $round = Round::factory()->create([
            'game_id' => $game->id,
            'category_id' => $category->id,
            'round_number' => 1,
            'status' => RoundStatus::Collecting->value,
        ]);

        $sm = new GameStateMachine($game);
        $sm->submitPlayerAnswer($p1->id, 'Starry Night');

        // Simulate 12 seconds already elapsed on Player 2's 15s turn
        $oldStart = now()->subSeconds(12);
        $game->update([
            'timer_running' => true,
            'timer_started_at' => $oldStart,
        ]);

        // Fuzzy typo "starey nught" must be detected as duplicate of "The Starry Night"
        $this->assertTrue($sm->isDuplicateSubmission($round, 'starey nught', $p2->id));

        // Player 2 submits via Livewire Play screen -> rejected AND timer resets to fresh 15s
        $p2Token = 'p2-session-token';
        \App\Models\PlayerSession::create([
            'game_id' => $game->id,
            'player_id' => $p2->id,
            'session_token' => $p2Token,
            'last_seen_at' => now(),
        ]);

        session(['player_token' => $p2Token, 'player_id' => $p2->id]);

        Volt::test('pages.player.play', ['game' => $game])
            ->set('answerText', 'starey nught')
            ->call('submitAnswer')
            ->assertSet('hasSubmitted', false)
            ->assertSet('submitError', 'That answer was already taken — you have a fresh 15s to enter a new answer!')
            ->assertSee('fresh 15s');

        $game->refresh();
        $this->assertTrue($game->timer_started_at->timestamp > $oldStart->timestamp);
        $this->assertSame(0, PlayerAnswer::where('round_id', $round->id)->where('player_id', $p2->id)->count());
    }

    public function test_classic_collecting_shows_raw_answers_on_presentation_and_marks_null_as_no_answer(): void
    {
        Event::fake();

        $user = User::factory()->create();
        $category = $this->createCategoryWithAnswers();

        $game = Game::factory()->create([
            'user_id' => $user->id,
            'mode' => Game::MODE_CLASSIC,
            'status' => 'playing',
            'current_round' => 1,
            'total_rounds' => 1,
            'thinking_time' => 30,
            'turn_time' => 15,
            'not_on_list_penalty' => -3,
            'join_code' => 'HIDE01',
        ]);

        $p1 = Player::factory()->create(['game_id' => $game->id, 'name' => 'Alice', 'position' => 1]);
        $p2 = Player::factory()->create(['game_id' => $game->id, 'name' => 'Bob', 'position' => 2]);

        $round = Round::factory()->create([
            'game_id' => $game->id,
            'category_id' => $category->id,
            'round_number' => 1,
            'status' => RoundStatus::Collecting->value,
        ]);

        $sm = new GameStateMachine($game);
        $sm->submitPlayerAnswer($p1->id, 'typpo answeer');

        // Timeout Bob -> stored as null input_text
        $game->update(['timer_running' => true, 'timer_started_at' => now()->subSeconds(20)]);
        $sm->refresh();
        $this->assertTrue($sm->checkAndHandleTimeout());

        // During Collecting in Classic mode, presentation DTO shows Alice's raw answer and flags Bob as noAnswer
        $collectingDto = $sm->buildState();
        $aliceCollected = collect($collectingDto['collectedAnswers'])->firstWhere('playerId', $p1->id);
        $bobCollected = collect($collectingDto['collectedAnswers'])->firstWhere('playerId', $p2->id);

        $this->assertSame('typpo answeer', $aliceCollected['answerText']);
        $this->assertFalse($aliceCollected['hidden']);
        $this->assertFalse($aliceCollected['noAnswer']);

        $this->assertNull($bobCollected['answerText']);
        $this->assertFalse($bobCollected['hidden']);
        $this->assertTrue($bobCollected['noAnswer']);

        // During Reveal, Off-List answers expose Alice's raw text and Bob's null/noAnswer flag
        $sm->startRevealing();
        $revealDto = $sm->buildState();
        $aliceOff = collect($revealDto['offListAnswers'])->firstWhere('playerId', $p1->id);
        $bobOff = collect($revealDto['offListAnswers'])->firstWhere('playerId', $p2->id);

        $this->assertSame('typpo answeer', $aliceOff['answerText']);
        $this->assertFalse($aliceOff['noAnswer']);
        $this->assertNull($bobOff['answerText']);
        $this->assertTrue($bobOff['noAnswer']);

        // Rules & Presentation both communicate Smart Matching & GM override
        $this->get('/rules')
            ->assertOk()
            ->assertSee('Smart Matching')
            ->assertSee('Game Master can override');

        $this->get('/present/' . $game->join_code)
            ->assertOk()
            ->assertSee('Smart Matching')
            ->assertSee('Game Master can override')
            ->assertSee('lastRevealFingerprint');
    }

    public function test_team_mode_forced_voting_and_tiebreaker_runoff(): void
    {
        Event::fake();

        $user = User::factory()->create();
        $category = $this->createCategoryWithAnswers();

        $game = Game::factory()->create([
            'user_id' => $user->id,
            'mode' => Game::MODE_TEAM,
            'status' => 'playing',
            'show_rules' => false,
            'current_round' => 1,
            'total_rounds' => 1,
            'thinking_time' => 90,
            'turn_time' => 30,
            'not_on_list_penalty' => -3,
            'join_code' => 'TIE001',
        ]);

        $teamA = Player::factory()->create(['game_id' => $game->id, 'name' => 'Alpha', 'position' => 1, 'color' => '#38BDF8']);
        $teamB = Player::factory()->create(['game_id' => $game->id, 'name' => 'Beta', 'position' => 2, 'color' => '#F43F5E']);

        $alice = TeamMember::create(['game_id' => $game->id, 'player_id' => $teamA->id, 'name' => 'Alice', 'session_token' => 'tok-a', 'last_seen_at' => now()]);
        $bob = TeamMember::create(['game_id' => $game->id, 'player_id' => $teamA->id, 'name' => 'Bob', 'session_token' => 'tok-b', 'last_seen_at' => now()]);
        $carol = TeamMember::create(['game_id' => $game->id, 'player_id' => $teamA->id, 'name' => 'Carol', 'session_token' => 'tok-c', 'last_seen_at' => now()]);
        TeamMember::create(['game_id' => $game->id, 'player_id' => $teamB->id, 'name' => 'Dave', 'session_token' => 'tok-d', 'last_seen_at' => now()]);

        $round = Round::factory()->create([
            'game_id' => $game->id,
            'category_id' => $category->id,
            'round_number' => 1,
            'status' => RoundStatus::Collecting->value,
        ]);

        $sm = new GameStateMachine($game);
        $huddle = new TeamHuddleService();

        // 1. All 3 teammates pitch different answers -> all start at 0 votes!
        $huddle->pitchSuggestion($sm, $round, $alice, 'Japan', 'confident');
        $huddle->pitchSuggestion($sm, $round, $bob, 'France', 'confident');
        $huddle->pitchSuggestion($sm, $round, $carol, 'Italy', 'guess');

        $state0 = $huddle->getHuddleState($sm, $round, $teamA, $alice);
        $this->assertCount(3, $state0['suggestions']);
        foreach ($state0['suggestions'] as $s) {
            $this->assertSame(0, $s['votes']);
        }

        // 2. Timer expires with 0 votes -> forces a 15s 'no_votes' runoff instead of auto-locking or timing out
        $game->update(['timer_running' => true, 'timer_started_at' => now()->subSeconds(95)]);
        $sm->refresh();
        $this->assertTrue($sm->checkAndHandleTimeout());
        $this->assertDatabaseMissing('player_answers', ['round_id' => $round->id, 'player_id' => $teamA->id]);

        $stateNoVotes = $huddle->getHuddleState($sm, $round, $teamA, $alice);
        $this->assertSame('no_votes', $stateNoVotes['runoffMode']);

        // Clock was reset to ~15s remaining on Team A's 90s turn
        $game->refresh();
        $remaining = 90 - (now()->timestamp - $game->timer_started_at->timestamp);
        $this->assertGreaterThanOrEqual(13, $remaining);
        $this->assertLessThanOrEqual(16, $remaining);

        // 3. Each teammate votes for a DIFFERENT answer (1-1-1 tie!) -> expires -> forces 'tie' runoff!
        $byText = collect($stateNoVotes['suggestions'])->keyBy('text');
        $huddle->voteSuggestion($sm, $round, $alice, $byText['Japan']['id']);
        $huddle->voteSuggestion($sm, $round, $bob, $byText['France']['id']);
        $huddle->voteSuggestion($sm, $round, $carol, $byText['Italy']['id']);

        $game->update(['timer_running' => true, 'timer_started_at' => now()->subSeconds(95)]);
        $sm->refresh();
        $this->assertTrue($sm->checkAndHandleTimeout());
        $this->assertDatabaseMissing('player_answers', ['round_id' => $round->id, 'player_id' => $teamA->id]);

        // Tiebreaker runoff cleared votes on the 3 tied contenders and blocked new pitches
        $stateTie = $huddle->getHuddleState($sm, $round, $teamA, $alice);
        $this->assertSame('tie', $stateTie['runoffMode']);
        $this->assertCount(3, $stateTie['suggestions']);
        foreach ($stateTie['suggestions'] as $s) {
            $this->assertSame(0, $s['votes']);
        }
        $blockedPitch = $huddle->pitchSuggestion($sm, $round, $alice, 'Germany', 'guess');
        $this->assertFalse($blockedPitch['ok']);

        // 4. Alice & Bob break the tie by voting for 'Japan' -> hits 2/3 majority -> locks immediately & clears runoff!
        $tieByText = collect($stateTie['suggestions'])->keyBy('text');
        $huddle->voteSuggestion($sm, $round, $alice, $tieByText['Japan']['id']);
        $lockRes = $huddle->voteSuggestion($sm, $round, $bob, $tieByText['Japan']['id']);
        $this->assertTrue($lockRes['ok']);
        $this->assertTrue($lockRes['locked']);
        $this->assertNull(TeamHuddleService::getRunoffMode($round->id, $teamA->id));

        $teamAAnswer = PlayerAnswer::where('round_id', $round->id)->where('player_id', $teamA->id)->first();
        $this->assertSame('Japan', $teamAAnswer->input_text);

        // 5. Team B pitched nothing at all -> timer expires -> records null (No Answer Provided, -3)
        $game->update(['timer_running' => true, 'timer_started_at' => now()->subSeconds(35)]);
        $sm->refresh();
        $this->assertTrue($sm->checkAndHandleTimeout());

        $teamBAnswer = PlayerAnswer::where('round_id', $round->id)->where('player_id', $teamB->id)->first();
        $this->assertNotNull($teamBAnswer);
        $this->assertNull($teamBAnswer->input_text);
        $this->assertSame(-3, $teamBAnswer->points_awarded);
    }

    public function test_two_phase_ranked_choice_irv_breaks_first_choice_ties_and_end_game_stats_render(): void
    {
        Event::fake();

        $user = User::factory()->create();
        $category = $this->createCategoryWithAnswers();

        $game = Game::factory()->create([
            'user_id' => $user->id,
            'mode' => Game::MODE_TEAM,
            'status' => 'playing',
            'show_rules' => false,
            'current_round' => 1,
            'total_rounds' => 1,
            'thinking_time' => 60,
            'turn_time' => 30,
            'join_code' => 'IRV001',
        ]);

        $teamA = Player::factory()->create(['game_id' => $game->id, 'name' => 'Alpha', 'position' => 1, 'color' => '#38BDF8']);
        $alice = TeamMember::create(['game_id' => $game->id, 'player_id' => $teamA->id, 'name' => 'Alice', 'session_token' => 'irv-a', 'last_seen_at' => now()]);
        $bob = TeamMember::create(['game_id' => $game->id, 'player_id' => $teamA->id, 'name' => 'Bob', 'session_token' => 'irv-b', 'last_seen_at' => now()]);
        $carol = TeamMember::create(['game_id' => $game->id, 'player_id' => $teamA->id, 'name' => 'Carol', 'session_token' => 'irv-c', 'last_seen_at' => now()]);

        $round = Round::factory()->create([
            'game_id' => $game->id,
            'category_id' => $category->id,
            'round_number' => 1,
            'status' => RoundStatus::Collecting->value,
        ]);

        $game->update(['timer_running' => true, 'timer_started_at' => now()]);
        $sm = new GameStateMachine($game);
        $huddle = new TeamHuddleService();

        // Phase 1: Pitching (starts in 'pitching' before 50% time or Ready majority)
        $huddle->pitchSuggestion($sm, $round, $alice, 'Japan', 'confident');
        $huddle->pitchSuggestion($sm, $round, $bob, 'France', 'confident');
        $huddle->pitchSuggestion($sm, $round, $carol, 'Italy', 'guess');

        $phase1 = $huddle->getHuddleState($sm, $round, $teamA, $alice);
        $this->assertSame('pitching', $phase1['phase']);

        // Majority clicks Ready to Vote (2/3) -> switches immediately to Phase 2: 'voting'
        $huddle->toggleReadyToVote($game, $round, $alice);
        $huddle->toggleReadyToVote($game, $round, $bob);
        $phase2 = $huddle->getHuddleState($sm, $round, $teamA, $alice);
        $this->assertSame('voting', $phase2['phase']);

        // 1-1-1 split on #1 choices, BUT both Alice and Carol rank 'France' as #2!
        // IRV must automatically elect 'France' without triggering a runoff!
        $byText = collect($phase2['suggestions'])->keyBy('text');
        $huddle->voteSuggestion($sm, $round, $alice, $byText['Japan']['id']);   // #1 Japan
        $huddle->voteSuggestion($sm, $round, $alice, $byText['France']['id']);  // #2 France
        $huddle->voteSuggestion($sm, $round, $bob, $byText['France']['id']);    // #1 France
        $huddle->voteSuggestion($sm, $round, $bob, $byText['Italy']['id']);     // #2 Italy
        $huddle->voteSuggestion($sm, $round, $carol, $byText['Italy']['id']);   // #1 Italy
        $huddle->voteSuggestion($sm, $round, $carol, $byText['France']['id']);  // #2 France

        $game->update(['timer_running' => true, 'timer_started_at' => now()->subSeconds(65)]);
        $sm->refresh();
        $this->assertTrue($sm->checkAndHandleTimeout());

        $ans = PlayerAnswer::where('round_id', $round->id)->where('player_id', $teamA->id)->first();
        $this->assertNotNull($ans);
        $this->assertSame('France', $ans->input_text);

        // Complete game and verify GameStatsService + End Game & Back to Games button + Presentation awards
        $sm->completeGame();
        $stats = app(\App\Services\GameStatsService::class)->forGame($game->fresh());
        $this->assertSame(1, $stats['totals']['answers']);
        $this->assertCount(1, $stats['players']);

        $this->actingAs($user);
        Volt::test('gm.completed-game', ['game' => $game->fresh()])
            ->assertSee('End Game & Back to Games')
            ->assertSee('Play Again (Restart)')
            ->assertSee('Player Breakdown');

        $this->get('/present/' . $game->join_code)
            ->assertOk()
            ->assertSee('final-awards-container');
    }
}
