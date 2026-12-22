<?php

namespace Tests\Unit;

use App\Support\TitleMatcher;
use PHPUnit\Framework\TestCase;

class TitleMatcherTest extends TestCase
{
    public function test_it_ranks_a_close_typo_variant_above_unrelated_titles(): void
    {
        $query = 'أحكام النوازل في الإنجاب';

        $correct = TitleMatcher::score($query, 'احكام النزول في الانجاب 1-3');
        $unrelated = TitleMatcher::score($query, 'النوازل الطبية');
        $other = TitleMatcher::score($query, 'النوازل في الحج');

        $this->assertGreaterThan($unrelated, $correct);
        $this->assertGreaterThan($other, $correct);
    }

    public function test_search_query_removes_punctuation_and_parentheses(): void
    {
        $this->assertSame(
            'الواضح مختصر في أصول الفقه',
            TitleMatcher::searchQuery('  الواضح (مختصر في أصول الفقه)!!  '),
        );
        $this->assertSame('كتاب في الفقه 1 2', TitleMatcher::searchQuery('«كتاب» في الفقه - 1/2'));
    }

    public function test_exact_prefix_wins_over_longer_unrelated_text(): void
    {
        $query = 'معجم المؤلفين';

        $this->assertSame(1.15, TitleMatcher::score($query, 'معجم المؤلفين تراجم مصنفي الكتب العربية 1/4'));
        $this->assertSame(0.5, TitleMatcher::score($query, 'معجم مقاييس اللغة 1/6'));
    }
}
