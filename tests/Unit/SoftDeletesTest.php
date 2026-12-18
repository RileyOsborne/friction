<?php

namespace Tests\Unit;

use App\Models\Topic;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\StarterPackSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SoftDeletesTest extends TestCase
{
    use RefreshDatabase;

    public function test_topic_can_be_soft_deleted()
    {
        $topic = Topic::factory()->create();
        $topic->delete();

        $this->assertSoftDeleted('topics', ['id' => $topic->id]);
        $this->assertCount(0, Topic::all());
        $this->assertCount(1, Topic::withTrashed()->get());
    }

    public function test_category_can_be_soft_deleted()
    {
        $category = Category::factory()->create();
        $category->delete();

        $this->assertSoftDeleted('categories', ['id' => $category->id]);
        $this->assertCount(0, Category::all());
        $this->assertCount(1, Category::withTrashed()->get());
    }

    public function test_topic_deletion_does_not_cascade_to_category_soft_delete()
    {
        // This confirms our structural decision: 
        // We don't want hard deletes, and soft deletes should be managed.
        $topic = Topic::factory()->create();
        $category = Category::factory()->create(['topic_id' => $topic->id]);

        $topic->delete();

        // Category should still exist (not soft deleted automatically)
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'deleted_at' => null]);
    }

    public function test_starter_pack_can_be_removed_and_reimported()
    {
        $user = User::factory()->create();

        (new StarterPackSeeder())->run($user->id);
        $initialCount = $user->categories()->where('is_starter', true)->count();
        $this->assertGreaterThan(0, $initialCount);

        // Simulate "Remove Starter Pack" (soft delete categories and topics)
        $user->categories()->where('is_starter', true)->delete();
        $user->topics()->delete();
        $this->assertSame(0, $user->categories()->where('is_starter', true)->count());

        // Re-import should restore both topics and categories
        (new StarterPackSeeder())->run($user->id);
        $this->assertSame($initialCount, $user->categories()->where('is_starter', true)->count());
        $this->assertGreaterThan(0, $user->topics()->count());

        // Every starter category should include structured source & as_of metadata
        $netflix = $user->categories()->where('title', 'Most Streamed TV Shows on Netflix')->first();
        $this->assertNotNull($netflix);
        $this->assertSame('Netflix Top 10', $netflix->source);
        $this->assertSame('Dec 2024', $netflix->as_of);
        $this->assertSame('Netflix Top 10 · As of Dec 2024', $netflix->attribution);
        $this->assertSame(0, $user->categories()->where('is_starter', true)->whereNull('source')->count());
        $this->assertSame(0, $user->categories()->where('is_starter', true)->whereNull('as_of')->count());
    }
}
