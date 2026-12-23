<?php

namespace App\Support;

use App\Models\Answer;
use App\Models\Category;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CategoryPackManager
{
    /**
     * Registry of all built-in category packs.
     * Add new themed packs here alongside a matching data file in database/data/.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function registry(): array
    {
        return [
            'starter' => [
                'key' => 'starter',
                'name' => 'Core Starter Pack',
                'badge' => 'Core',
                'accent' => 'signal',
                'description' => 'All-around party trivia spanning Movies, Sports, Geography, Pop Culture, Food, Science & Tech.',
                'data_path' => database_path('data/starter-pack.php'),
            ],
            'christmas' => [
                'key' => 'christmas',
                'name' => 'Christmas Pack',
                'badge' => 'Seasonal',
                'accent' => 'friction',
                'description' => 'Strictly Christmas-specific movies, music, food, holiday console launches, NOAA weather, sports, Nativity & absurd holiday stats.',
                'data_path' => database_path('data/christmas-pack.php'),
            ],
        ];
    }

    /**
     * Return all packs enriched with category counts, topic previews, and user import status.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listForUser(User $user): array
    {
        $importedCounts = $user->categories()
            ->where(function ($query) {
                $query->whereNotNull('pack_key')->orWhere('is_starter', true);
            })
            ->selectRaw("COALESCE(pack_key, 'starter') as resolved_pack_key, COUNT(*) as total")
            ->groupBy('resolved_pack_key')
            ->pluck('total', 'resolved_pack_key')
            ->all();

        $packs = [];
        foreach (self::registry() as $key => $meta) {
            $data = self::loadPackData($meta['data_path']);
            $categories = $data['categories'] ?? [];
            $topics = array_values(array_unique(array_filter(array_map(
                fn (array $cat) => $cat['topic'] ?? null,
                $categories
            ))));
            sort($topics);

            $importedCount = (int) ($importedCounts[$key] ?? 0);

            $packs[] = [
                'key' => $key,
                'name' => $meta['name'],
                'badge' => $meta['badge'],
                'accent' => $meta['accent'],
                'description' => $meta['description'],
                'category_count' => count($categories),
                'topics' => $topics,
                'imported_count' => $importedCount,
                'is_imported' => $importedCount > 0,
            ];
        }

        return $packs;
    }

    /**
     * Find metadata for a single pack key.
     *
     * @return array<string, mixed>|null
     */
    public static function find(string $packKey): ?array
    {
        return self::registry()[$packKey] ?? null;
    }

    /**
     * Import or restore a pack for a given user.
     */
    public static function importForUser(string $packKey, ?int $userId): int
    {
        $meta = self::find($packKey);
        if (!$meta) {
            throw new \InvalidArgumentException("Unknown category pack: {$packKey}");
        }

        $data = self::loadPackData($meta['data_path']);
        $categories = $data['categories'] ?? [];

        if (empty($categories)) {
            return 0;
        }

        DB::transaction(function () use ($categories, $packKey, $userId) {
            $topicCache = [];
            $now = now();

            foreach ($categories as $catData) {
                $topicId = null;
                if (!empty($catData['topic'])) {
                    $topicName = $catData['topic'];
                    if (!isset($topicCache[$topicName])) {
                        $topic = Topic::withTrashed()->firstOrCreate([
                            'name' => $topicName,
                            'user_id' => $userId,
                        ]);
                        if ($topic->trashed()) {
                            $topic->restore();
                        }
                        $topicCache[$topicName] = $topic->id;
                    }
                    $topicId = $topicCache[$topicName];
                }

                $category = Category::withTrashed()->updateOrCreate(
                    [
                        'title' => $catData['title'],
                        'user_id' => $userId,
                    ],
                    [
                        'source' => $catData['source'] ?? null,
                        'as_of' => $catData['as_of'] ?? null,
                        'description' => $catData['description'] ?? null,
                        'topic_id' => $topicId,
                        'is_starter' => true,
                        'pack_key' => $packKey,
                    ]
                );

                if ($category->trashed()) {
                    $category->restore();
                }

                $category->answers()->delete();

                $rows = [];
                foreach ($catData['answers'] as $index => $answerData) {
                    $position = $index + 1;
                    $isFriction = $position > 10;

                    $rows[] = [
                        'id' => strtolower((string) Str::ulid()),
                        'category_id' => $category->id,
                        'text' => $answerData['text'],
                        'stat' => $answerData['stat'] ?? null,
                        'aliases' => $answerData['aliases'] ?? null,
                        'position' => $position,
                        'is_friction' => $isFriction,
                        'points' => $isFriction ? -5 : $position,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if (!empty($rows)) {
                    Answer::insert($rows);
                }
            }
        });

        return count($categories);
    }

    /**
     * Archive (soft-delete) all active categories belonging to a specific pack for a user.
     */
    public static function removeForUser(string $packKey, User $user): int
    {
        $query = $user->categories()->where(function ($q) use ($packKey) {
            $q->where('pack_key', $packKey);
            if ($packKey === 'starter') {
                $q->orWhere(function ($legacy) {
                    $legacy->where('is_starter', true)->whereNull('pack_key');
                });
            }
        });

        $topicIds = (clone $query)->whereNotNull('topic_id')->pluck('topic_id')->unique()->all();
        $count = (clone $query)->count();

        if ($count > 0) {
            $query->delete();

            // Archive topics that belonged to this pack if they now have zero active categories
            if (!empty($topicIds)) {
                $user->topics()
                    ->whereIn('id', $topicIds)
                    ->whereDoesntHave('categories')
                    ->delete();
            }
        }

        return $count;
    }

    /**
     * @return array<string, mixed>
     */
    protected static function loadPackData(string $path): array
    {
        if (!file_exists($path)) {
            return ['categories' => []];
        }

        $data = require $path;

        return is_array($data) ? $data : ['categories' => []];
    }
}
