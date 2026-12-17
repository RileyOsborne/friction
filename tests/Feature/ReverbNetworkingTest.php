<?php

namespace Tests\Feature;

use App\Events\GameStateUpdated;
use App\Models\Game;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ReverbNetworkingTest extends TestCase
{
    use RefreshDatabase;

    public function test_reverb_broadcaster_defaults_to_internal_loopback(): void
    {
        $options = config('broadcasting.connections.reverb.options');

        $this->assertSame('127.0.0.1', $options['host']);
        $this->assertSame(8989, $options['port']);
        $this->assertSame('http', $options['scheme']);
        $this->assertFalse($options['useTLS']);
        $this->assertNotEmpty(config('broadcasting.connections.reverb.key'));
    }

    public function test_layouts_inject_runtime_reverb_config(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'runtime-test-key',
            'reverb.client.host' => null,
            'reverb.client.port' => null,
            'reverb.client.scheme' => null,
        ]);

        // App layout (join page)
        $joinResponse = $this->get(route('player.join'));
        $joinResponse->assertOk();
        $joinResponse->assertSee('window.__FRICTION_REVERB__', false);
        $joinResponse->assertSee('"key":"runtime-test-key"', false);
        $joinResponse->assertSee('"enabled":true', false);

        // Presentation layout
        $user = User::factory()->create();
        $game = Game::factory()->create(['user_id' => $user->id]);

        $presentResponse = $this->get('http://203.0.113.10:8888/games/' . $game->id . '/present');
        $presentResponse->assertOk();
        $presentResponse->assertSee('window.__FRICTION_REVERB__', false);
        $presentResponse->assertSee('"key":"runtime-test-key"', false);
        $presentResponse->assertSee('Join at 203.0.113.10:8888');
        $presentResponse->assertSee(".listen('.state.updated'", false);
    }

    public function test_safe_broadcast_dispatches_events_normally(): void
    {
        Event::fake([GameStateUpdated::class]);

        $user = User::factory()->create();
        $game = Game::factory()->create(['user_id' => $user->id]);

        safe_broadcast(new GameStateUpdated($game, ['gameStatus' => 'playing']));

        Event::assertDispatched(GameStateUpdated::class);
    }

    public function test_safe_broadcast_swallows_broadcast_exception_and_logs_warning(): void
    {
        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn (string $message, array $context) => str_contains($message, 'Broadcast failed')
                && ($context['error'] ?? '') === 'Connection refused');

        Event::listen(GameStateUpdated::class, function () {
            throw new BroadcastException('Connection refused');
        });

        $user = User::factory()->create();
        $game = Game::factory()->create(['user_id' => $user->id]);

        // Must not throw
        safe_broadcast(new GameStateUpdated($game, ['gameStatus' => 'playing']));

        $this->assertTrue(true);
    }
}
