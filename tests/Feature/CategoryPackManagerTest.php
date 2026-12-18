<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use App\Support\CategoryPackManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class CategoryPackManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_packs_can_be_imported_and_removed_independently(): void
    {
        $user = User::factory()->create();

        // Create a custom user category to verify packs never touch it
        $custom = Category::factory()->create([
            'user_id' => $user->id,
            'title' => 'My Custom Category',
            'is_starter' => false,
            'pack_key' => null,
        ]);

        // Import both Core Starter Pack and Christmas Pack
        $starterCount = CategoryPackManager::importForUser('starter', $user->id);
        $christmasCount = CategoryPackManager::importForUser('christmas', $user->id);

        $this->assertSame(75, $starterCount);
        $this->assertSame(40, $christmasCount);
        $this->assertSame(75 + 40 + 1, $user->categories()->count());

        // Verify every Christmas category has metadata & 15 answers
        $christmasCategories = $user->categories()->where('pack_key', 'christmas')->with('answers', 'topic')->get();
        $this->assertCount(40, $christmasCategories);
        foreach ($christmasCategories as $cat) {
            $this->assertNotEmpty($cat->source);
            $this->assertNotEmpty($cat->as_of);
            $this->assertNotEmpty($cat->description);
            $this->assertSame('Christmas', $cat->topic?->name);
            $this->assertCount(15, $cat->answers);
            $this->assertSame(10, $cat->answers->where('is_friction', false)->count());
            $this->assertSame(5, $cat->answers->where('is_friction', true)->count());
        }

        // Removing Christmas Pack archives only Christmas categories + empty Christmas topic
        $removed = CategoryPackManager::removeForUser('christmas', $user);
        $this->assertSame(40, $removed);
        $this->assertSame(0, $user->categories()->where('pack_key', 'christmas')->count());
        $this->assertSame(75, $user->categories()->where('pack_key', 'starter')->count());
        $this->assertTrue($user->categories()->where('id', $custom->id)->exists());
        $this->assertFalse($user->topics()->where('name', 'Christmas')->exists());

        // Re-importing Christmas Pack restores existing rows cleanly with zero duplicates
        CategoryPackManager::importForUser('christmas', $user->id);
        $this->assertSame(40, $user->categories()->withTrashed()->where('pack_key', 'christmas')->count());
        $this->assertSame(40, $user->categories()->where('pack_key', 'christmas')->count());
        $this->assertTrue($user->topics()->where('name', 'Christmas')->exists());
    }

    public function test_categories_page_pack_manager_ui_imports_and_removes_packs(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);

        Volt::test('pages.categories.index')
            ->call('openPacksModal')
            ->assertSet('showPacksModal', true)
            ->assertSee('Core Starter Pack')
            ->assertSee('Christmas Pack')
            ->call('importPack', 'christmas')
            ->assertSee('Imported 40 categories from Christmas Pack.')
            ->call('requestRemovePack', 'christmas')
            ->assertSet('confirmingRemovePackKey', 'christmas')
            ->call('removePack', 'christmas')
            ->assertSee('Archived 40 categories from Christmas Pack.');

        $this->assertSame(0, $user->categories()->where('pack_key', 'christmas')->count());
        $this->assertSame(40, $user->categories()->onlyTrashed()->where('pack_key', 'christmas')->count());
    }
}
