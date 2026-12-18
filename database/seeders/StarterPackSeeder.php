<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Topic;
use App\Models\Answer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StarterPackSeeder extends Seeder
{
    /**
     * Seed the starter pack categories.
     */
    public function run(?int $userId = null): void
    {
        $data = require database_path('data/starter-pack.php');

        DB::transaction(function () use ($data, $userId) {
            $topicCache = [];

            foreach ($data['categories'] as $catData) {
                // Find or create topic (cached per run)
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

                // Create or restore category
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
                    ]
                );
                if ($category->trashed()) {
                    $category->restore();
                }

                // Sync answers
                // Delete existing answers and recreate them to ensure they match the starter pack
                $category->answers()->delete();

                foreach ($catData['answers'] as $index => $answerData) {
                    $position = $index + 1;
                    $isFriction = $position > 10;

                    Answer::create([
                        'category_id' => $category->id,
                        'text' => $answerData['text'],
                        'stat' => $answerData['stat'] ?? null,
                        'position' => $position,
                        'is_friction' => $isFriction,
                        'points' => $isFriction ? -5 : $position,
                    ]);
                }
            }
        });
    }
}
