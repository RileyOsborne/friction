<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\Player;
use App\Models\Round;
use App\Models\Category;
use App\Models\Answer;
use App\Enums\GameStatus;
use App\Enums\RoundStatus;
use App\Events\PlayerAnswerSubmitted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Livewire\Volt\Volt;
use Tests\TestCase;

class PlayerViewTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;
    private Player $player;

    protected function setUp(): void
    {
        parent::setUp();

        $this->game = Game::factory()->create([
            'status' => 'ready',
            'join_code' => 'ABCDEF',
            'player_count' => 0
        ]);
    }

    public function test_player_can_view_join_page()
    {
        $response = $this->get(route('player.join'));
        $response->assertStatus(200);
    }

    public function test_player_can_search_for_game()
    {
        $this->game->update(['status' => 'ready']);
        $response = $this->withoutMiddleware()->post(route('player.join.find'), ['join_code' => $this->game->join_code]);
        $response->assertRedirect(route('player.select', $this->game->join_code));
    }

    public function test_player_can_submit_answer_during_collecting_phase()
    {
        Event::fake();

        $this->game->update([
            'status' => 'playing',
            'player_count' => 1
        ]);
        
        $this->player = Player::factory()->create(['game_id' => $this->game->id]);
        
        $category = Category::factory()->create();
        for ($i = 1; $i <= 10; $i++) {
            Answer::factory()->create(['category_id' => $category->id, 'position' => $i]);
        }

        $round = Round::factory()->create([
            'game_id' => $this->game->id,
            'round_number' => 1,
            'category_id' => $category->id,
            'status' => RoundStatus::Collecting->value
        ]);

        // Simulating the player's session
        session(['player_token' => 'test-token', 'player_id' => $this->player->id]);

        // Mock the PlayerConnectionService to avoid heartbeat validation issues in tests
        $this->mock(\App\Services\PlayerConnectionService::class, function ($mock) {
            $mock->shouldReceive('heartbeat')->andReturn(null);
            $mock->shouldReceive('isActive')->andReturn(true);
            $mock->shouldReceive('getActivePlayers')->andReturn(collect());
        });

        Volt::test('pages.player.play', ['game' => $this->game])
            ->set('answerText', 'Player Answer')
            ->call('submitAnswer');

        $this->assertDatabaseHas('player_answers', [
            'player_id' => $this->player->id,
            'round_id' => $round->id,
            'input_text' => 'Player Answer'
        ]);

        Event::assertDispatched(PlayerAnswerSubmitted::class, function ($event) {
            return $event->game->id === $this->game->id &&
                   $event->player->id === $this->player->id &&
                   $event->answerText === 'Player Answer';
        });
    }

    public function test_player_view_keeps_raw_input_even_when_fuzzy_matched()
    {
        Event::fake();

        $this->game->update([
            'status' => 'playing',
            'current_round' => 1,
            'player_count' => 1,
        ]);

        $this->player = Player::factory()->create(['game_id' => $this->game->id]);

        $category = Category::factory()->create();
        $answer = Answer::factory()->create([
            'category_id' => $category->id,
            'text' => 'United States of America',
            'position' => 1,
            'points' => 1,
        ]);

        Round::factory()->create([
            'game_id' => $this->game->id,
            'round_number' => 1,
            'category_id' => $category->id,
            'status' => RoundStatus::Collecting->value,
        ]);

        session(['player_token' => 'test-token', 'player_id' => $this->player->id]);

        $this->mock(\App\Services\PlayerConnectionService::class, function ($mock) {
            $mock->shouldReceive('heartbeat')->andReturn(null);
            $mock->shouldReceive('isActive')->andReturn(true);
            $mock->shouldReceive('getActivePlayers')->andReturn(collect());
        });

        $component = Volt::test('pages.player.play', ['game' => $this->game])
            ->set('answerText', 'united states')
            ->call('submitAnswer')
            ->call('loadCurrentState');

        $this->assertDatabaseHas('player_answers', [
            'player_id' => $this->player->id,
            'answer_id' => $answer->id,
            'input_text' => 'united states',
        ]);

        // Player phone still shows their exact raw entry, NOT "United States of America"
        $component->assertSet('submittedAnswer', 'united states');
        // Player phone header score stays 0 during collecting so their rank/points aren't spoiled early
        $component->assertViewHas('displayedScore', 0);
    }

    public function test_player_cannot_submit_before_their_turn()
    {
        Event::fake();

        $this->game->update([
            'status' => 'playing',
            'current_round' => 1,
            'player_count' => 2,
        ]);

        $player1 = Player::factory()->create([
            'game_id' => $this->game->id,
            'name' => 'Test1',
            'position' => 1,
        ]);
        $player2 = Player::factory()->create([
            'game_id' => $this->game->id,
            'name' => 'Test2',
            'position' => 2,
        ]);

        $category = Category::factory()->create();
        Answer::factory()->create([
            'category_id' => $category->id,
            'text' => 'Stranger Things',
            'position' => 1,
            'points' => 1,
        ]);

        $round = Round::factory()->create([
            'game_id' => $this->game->id,
            'round_number' => 1,
            'category_id' => $category->id,
            'status' => RoundStatus::Collecting->value,
        ]);

        $this->mock(\App\Services\PlayerConnectionService::class, function ($mock) use ($player1, $player2) {
            $mock->shouldReceive('heartbeat')->andReturn(null);
            $mock->shouldReceive('isActive')->andReturn(true);
            $mock->shouldReceive('getActivePlayers')->andReturn(collect([$player1, $player2]));
        });

        // Player 2 tries to submit while it is Player 1's turn -> must be blocked
        session(['player_token' => 'token-p2', 'player_id' => $player2->id]);
        $p2Component = Volt::test('pages.player.play', ['game' => $this->game])
            ->assertSet('currentTurnPlayerId', $player1->id)
            ->set('answerText', 'Black Mirror')
            ->call('submitAnswer')
            ->assertSet('hasSubmitted', false);

        $this->assertDatabaseMissing('player_answers', [
            'player_id' => $player2->id,
            'round_id' => $round->id,
        ]);

        // Player 1 submits on their turn -> succeeds
        session(['player_token' => 'token-p1', 'player_id' => $player1->id]);
        Volt::test('pages.player.play', ['game' => $this->game])
            ->assertSet('currentTurnPlayerId', $player1->id)
            ->set('answerText', 'Stranger Things')
            ->call('submitAnswer')
            ->assertSet('hasSubmitted', true);

        // Now Player 2 refreshes state and submits -> succeeds
        session(['player_token' => 'token-p2', 'player_id' => $player2->id]);
        $p2Component->call('loadCurrentState')
            ->assertSet('currentTurnPlayerId', $player2->id)
            ->set('answerText', 'Black Mirror')
            ->call('submitAnswer')
            ->assertSet('hasSubmitted', true);

        $this->assertDatabaseHas('player_answers', [
            'player_id' => $player2->id,
            'round_id' => $round->id,
            'input_text' => 'Black Mirror',
        ]);
    }

    public function test_joining_and_exit_setup_lock_once_round_one_starts()
    {
        $host = \App\Models\User::factory()->create();
        $this->game->update([
            'user_id' => $host->id,
            'status' => 'playing',
            'show_rules' => true,
            'current_round' => 1,
        ]);

        // During rules (before Round 1 begins), join is still open and Exit Setup + CODE are shown
        $this->assertFalse($this->game->isJoinLocked());
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('player.join.find'), ['join_code' => $this->game->join_code])
            ->assertRedirect(route('player.select', $this->game->join_code));

        $this->actingAs($host);
        Volt::test('pages.games.control', ['game' => $this->game])
            ->assertSee($this->game->join_code)
            ->assertSee('Show Join QR')
            ->assertSee('Restart Game')
            ->assertDontSee('Exit Setup')
            ->assertSee('Present');

        // Once Round 1 starts (rules dismissed), new player registration locks out, while select shows full/rejoin view
        $this->game->update(['show_rules' => false]);
        $this->assertTrue($this->game->isJoinLocked());

        $this->get(route('player.select', $this->game->join_code))
            ->assertOk()
            ->assertSee('In-Progress Game Is Full')
            ->assertDontSee('Join Game');

        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
            ->post(route('player.register', $this->game->join_code), ['name' => 'Latecomer'])
            ->assertRedirect(route('player.join'))
            ->assertSessionHasErrors('join_code');

        $this->assertDatabaseMissing('players', [
            'game_id' => $this->game->id,
            'name' => 'Latecomer',
        ]);

        // Join code chip persists in GM header, and toggling Show Join QR temporarily unlocks joining
        $control = Volt::test('pages.games.control', ['game' => $this->game->fresh()])
            ->assertSee($this->game->join_code)
            ->assertDontSee('Exit Setup')
            ->assertSee('Restart Game')
            ->assertSee('Present')
            ->call('toggleJoinOverlay')
            ->assertSee('Resume Presentation');

        $this->assertFalse($this->game->fresh()->isJoinLocked());
        $this->get(route('player.select', $this->game->join_code))->assertOk();

        // Resuming presentation re-locks joining cleanly
        $control->call('toggleJoinOverlay')->assertSee('Show Join QR');
        $this->assertTrue($this->game->fresh()->isJoinLocked());
    }

    public function test_gm_restart_game_resets_answers_and_scores_while_preserving_setup_and_players()
    {
        Event::fake();

        $host = \App\Models\User::factory()->create();
        $category = Category::factory()->create(['user_id' => $host->id]);
        $answer = Answer::factory()->create(['category_id' => $category->id, 'position' => 5, 'points' => 5]);

        $this->game->update([
            'user_id' => $host->id,
            'status' => 'playing',
            'show_rules' => false,
            'current_round' => 2,
            'total_rounds' => 2,
            'rounds_per_player' => 2,
        ]);

        $player = Player::factory()->create([
            'game_id' => $this->game->id,
            'name' => 'Alex',
            'total_score' => 15,
            'double_used' => true,
        ]);

        $round1 = Round::factory()->create([
            'game_id' => $this->game->id,
            'round_number' => 1,
            'category_id' => $category->id,
            'status' => RoundStatus::Complete->value,
            'current_slide' => 10,
        ]);

        $round2 = Round::factory()->create([
            'game_id' => $this->game->id,
            'round_number' => 2,
            'category_id' => $category->id,
            'status' => RoundStatus::Collecting->value,
            'current_slide' => 0,
        ]);

        \App\Models\PlayerAnswer::create([
            'round_id' => $round1->id,
            'player_id' => $player->id,
            'answer_id' => $answer->id,
            'input_text' => 'Test Answer',
            'points_awarded' => 10,
            'was_doubled' => true,
        ]);

        $this->actingAs($host);
        Volt::test('pages.games.control', ['game' => $this->game])
            ->call('confirmRestartGame')
            ->assertSet('showRestartModal', true)
            ->call('restartGame')
            ->assertRedirect(route('games.show', $this->game));

        $this->game->refresh();
        $player->refresh();
        $round1->refresh();
        $round2->refresh();

        // Game returned to ready/setup, Round 1, rules enabled, join unlocked
        $this->assertSame('ready', $this->game->status);
        $this->assertSame(1, $this->game->current_round);
        $this->assertTrue($this->game->show_rules);
        $this->assertFalse($this->game->isJoinLocked());

        // Players & categories preserved, scores/doubles/answers wiped
        $this->assertSame('Alex', $player->name);
        $this->assertSame(0, $player->total_score);
        $this->assertFalse($player->double_used);
        $this->assertSame($category->id, $round1->category_id);
        $this->assertSame($category->id, $round2->category_id);
        $this->assertSame(RoundStatus::Pending->value, $round1->status);
        $this->assertSame(0, $round1->current_slide);
        $this->assertSame(RoundStatus::Pending->value, $round2->status);
        $this->assertDatabaseCount('player_answers', 0);
    }
}
