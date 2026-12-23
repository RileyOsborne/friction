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

    public function test_strict_numeric_year_and_sequel_protection()
    {
        $years = collect([
            new Answer(['text' => '2023', 'position' => 1, 'points' => 1]),
            new Answer(['text' => '2021', 'position' => 2, 'points' => 2]),
            new Answer(['text' => '2012', 'position' => 3, 'points' => 3]),
            new Answer(['text' => '2024', 'position' => 4, 'points' => 4]),
        ]);

        // Pure years MUST NEVER fuzzy-match a different year!
        $this->assertNull($this->matcher->match('2010', $years));
        $this->assertNull($this->matcher->match('1996', $years));
        $this->assertNull($this->matcher->match('2022', $years));
        $this->assertSame('2024', $this->matcher->match('2024', $years)?->text);

        // Sequel & console edition protection
        $consoles = collect([
            new Answer(['text' => 'Nintendo Switch (Q4 2017)', 'position' => 1, 'points' => 1]),
            new Answer(['text' => 'PlayStation 5 (Q4 2020)', 'position' => 4, 'points' => 4]),
            new Answer(['text' => 'PlayStation 4 (Q4 2013)', 'position' => 5, 'points' => 5]),
            new Answer(['text' => 'Nintendo Wii (Q4 2006)', 'position' => 7, 'points' => 7]),
            new Answer(['text' => 'Nintendo Wii U (Q4 2012)', 'position' => 8, 'points' => 8]),
        ]);

        $this->assertSame('Nintendo Wii (Q4 2006)', $this->matcher->match('Wii', $consoles)?->text);
        $this->assertSame('Nintendo Wii U (Q4 2012)', $this->matcher->match('Wii U', $consoles)?->text);
        $this->assertSame('PlayStation 4 (Q4 2013)', $this->matcher->match('ps4', $consoles)?->text);
        $this->assertNull($this->matcher->match('ps2', $consoles));

        $movies = collect([
            new Answer(['text' => 'Die Hard 2', 'position' => 11, 'points' => -5]),
            new Answer(['text' => 'Home Alone', 'position' => 2, 'points' => 2]),
        ]);
        $this->assertNull($this->matcher->match('Die Hard', $movies));
        $this->assertSame('Die Hard 2', $this->matcher->match('die hard 2', $movies)?->text);
    }

    public function test_multi_signal_diversity_compounds_synonyms_stems_and_aliases()
    {
        $teams = collect([
            new Answer(['text' => 'Green Bay Packers', 'position' => 5, 'points' => 5]),
            new Answer(['text' => 'Philadelphia 76ers', 'position' => 6, 'points' => 6]),
            new Answer(['text' => 'Phoenix Suns', 'position' => 8, 'points' => 8]),
        ]);
        $this->assertSame('Green Bay Packers', $this->matcher->match('Greenbay', $teams)?->text);
        $this->assertSame('Philadelphia 76ers', $this->matcher->match('86ers', $teams)?->text);
        $this->assertSame('Phoenix Suns', $this->matcher->match('Suns', $teams)?->text);

        $countries = collect([
            new Answer(['text' => 'United States', 'position' => 3, 'points' => 3]),
            new Answer(['text' => 'United Kingdom', 'position' => 7, 'points' => 7]),
        ]);
        $this->assertSame('United States', $this->matcher->match('Us', $countries)?->text);
        $this->assertSame('United Kingdom', $this->matcher->match('Great Britain', $countries)?->text);

        $markets = collect([
            new Answer(['text' => 'Strasbourg (France)', 'position' => 7, 'points' => 7]),
            new Answer(['text' => 'Frankfurt (Germany)', 'position' => 9, 'points' => 9]),
        ]);
        $this->assertNull($this->matcher->match('Paris, France', $markets));
        $this->assertSame('Frankfurt (Germany)', $this->matcher->match('Frankfurt', $markets)?->text);

        $injuries = collect([
            new Answer(['text' => 'Falling off ladders or roofs (hanging lights)', 'position' => 1, 'points' => 1, 'aliases' => 'ladders, roof, hanging lights']),
            new Answer(['text' => 'Cuts from broken glass ornaments', 'position' => 2, 'points' => 2, 'aliases' => 'broken glass, cuts']),
            new Answer(['text' => 'Knife cuts opening gift packaging & boxes', 'position' => 5, 'points' => 5, 'aliases' => 'knife, getting cut by a knife, box cutter']),
        ]);
        $this->assertSame('Cuts from broken glass ornaments', $this->matcher->match('cuts', $injuries)?->text);
        $this->assertSame('Knife cuts opening gift packaging & boxes', $this->matcher->match('getting cut by a knife', $injuries)?->text);
        $this->assertSame('Falling off ladders or roofs (hanging lights)', $this->matcher->match('Hanging lights', $injuries)?->text);

        $songs = collect([
            new Answer(['text' => 'All I Want for Christmas Is You (Mariah Carey)', 'position' => 1, 'points' => 1]),
            new Answer(['text' => 'Mistletoe (Justin Bieber)', 'position' => 9, 'points' => 9]),
            new Answer(['text' => 'I Want a Hippopotamus for Christmas', 'position' => 12, 'points' => -5]),
        ]);
        $this->assertSame('All I Want for Christmas Is You (Mariah Carey)', $this->matcher->match('Maria carrey', $songs)?->text);
        $this->assertSame('Mistletoe (Justin Bieber)', $this->matcher->match('Mistletoe bieber', $songs)?->text);
        $this->assertSame('I Want a Hippopotamus for Christmas', $this->matcher->match('The hippopotamus song', $songs)?->text);

        $fights = collect([
            new Answer(['text' => 'Intrusive questions (dating, marriage, kids)', 'position' => 6, 'points' => 6]),
            new Answer(['text' => 'What to watch on TV / sports', 'position' => 10, 'points' => 10]),
        ]);
        $this->assertSame('What to watch on TV / sports', $this->matcher->match('TV', $fights)?->text);
        $this->assertSame('Intrusive questions (dating, marriage, kids)', $this->matcher->match('When are you getting marries', $fights)?->text);
    }
}
