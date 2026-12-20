<?php

namespace Tests\Unit;

use App\Models\Answer;
use App\Services\AnswerMatcher;
use Illuminate\Support\Collection;
use Tests\TestCase;

class AnswerMatcherTest extends TestCase
{
    private AnswerMatcher $matcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->matcher = new AnswerMatcher();
    }

    public function test_normalization_removes_articles_and_punctuation()
    {
        $this->assertEquals('apple', $this->matcher->normalize('The Apple'));
        $this->assertEquals('apple', $this->matcher->normalize('An Apple!'));
        $this->assertEquals('big apple', $this->matcher->normalize('  the  Big   Apple...  '));
    }

    public function test_exact_match()
    {
        $answers = collect([
            new Answer(['text' => 'Apple', 'display_text' => 'Apple', 'points' => 10, 'position' => 1]),
            new Answer(['text' => 'Banana', 'display_text' => 'Banana', 'points' => 8, 'position' => 2]),
        ]);

        $match = $this->matcher->match('Apple', $answers);
        $this->assertEquals('Apple', $match->text);
    }

    public function test_fuzzy_match_levenshtein()
    {
        $answers = collect([
            new Answer(['text' => 'Apple', 'display_text' => 'Apple', 'points' => 10, 'position' => 1]),
        ]);

        // "Aple" should match "Apple"
        $match = $this->matcher->match('Aple', $answers);
        $this->assertEquals('Apple', $match->text);
    }

    public function test_fuzzy_match_normalization()
    {
        $answers = collect([
            new Answer(['text' => 'The Big Apple', 'display_text' => 'The Big Apple', 'points' => 10, 'position' => 1]),
        ]);

        $match = $this->matcher->match('big apple', $answers);
        $this->assertEquals('The Big Apple', $match->text);
    }

    public function test_fuzzy_match_handles_typos_in_leading_articles_and_longer_titles()
    {
        $answers = collect([
            new Answer(['text' => 'The Matrix', 'display_text' => 'The Matrix', 'points' => -5, 'position' => 15]),
            new Answer(['text' => 'The Shawshank Redemption', 'display_text' => 'The Shawshank Redemption', 'points' => 1, 'position' => 1]),
            new Answer(['text' => 'The Good, the Bad and the Ugly', 'display_text' => 'The Good, the Bad and the Ugly', 'points' => 10, 'position' => 10]),
            new Answer(['text' => 'The Godfather Part II', 'display_text' => 'The Godfather Part II', 'points' => 4, 'position' => 4]),
            new Answer(['text' => 'Home Alone', 'display_text' => 'Home Alone', 'points' => 6, 'position' => 6]),
            new Answer(['text' => 'Spider-Man', 'display_text' => 'Spider-Man', 'points' => 7, 'position' => 7]),
        ]);

        $this->assertEquals('The Matrix', $this->matcher->match('Tye Matrux', $answers)?->text);
        $this->assertEquals('The Shawshank Redemption', $this->matcher->match('Teh Shawshnk Redemtion', $answers)?->text);
        $this->assertEquals('The Good, the Bad and the Ugly', $this->matcher->match('The Good the bad and the tugly', $answers)?->text);
        $this->assertEquals('The Godfather Part II', $this->matcher->match('Godfather Part 2', $answers)?->text);
        $this->assertEquals('Home Alone', $this->matcher->match('homealone', $answers)?->text);
        $this->assertEquals('Spider-Man', $this->matcher->match('spider man', $answers)?->text);
        $this->assertNull($this->matcher->match('John Wick', $answers));
    }

    public function test_no_match_returns_null()
    {
        $answers = collect([
            new Answer(['text' => 'Apple', 'display_text' => 'Apple', 'points' => 10, 'position' => 1]),
        ]);

        $match = $this->matcher->match('Orange', $answers);
        $this->assertNull($match);
    }
}
