<?php

namespace Tests\Unit;

use App\Support\QuickAddParser;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class QuickAddParserTest extends TestCase
{
    private CarbonImmutable $thursday;

    protected function setUp(): void
    {
        parent::setUp();
        $this->thursday = CarbonImmutable::parse('2026-12-17');
    }

    public function test_it_reads_person_project_priority_and_date_anywhere_in_the_line(): void
    {
        $this->assertSame([
            'title' => 'Fix login bug',
            'person' => 'sara',
            'project' => 'web',
            'priority' => 'high',
            'due_date' => '2026-12-18',
        ], QuickAddParser::parse('Fix login bug @sara tomorrow !high #web', $this->thursday));
    }

    public function test_it_understands_weekdays_relative_and_iso_dates(): void
    {
        $this->assertSame('2026-12-18', QuickAddParser::parse('Ship it friday', $this->thursday)['due_date']);
        $this->assertSame('2026-12-21', QuickAddParser::parse('Retro next week', $this->thursday)['due_date']);
        $this->assertSame('2026-12-31', QuickAddParser::parse('Plan in 2 weeks', $this->thursday)['due_date']);
        $this->assertSame('2027-01-05', QuickAddParser::parse('Renew 2027-01-05', $this->thursday)['due_date']);
        $this->assertNull(QuickAddParser::parse('Fix 2027-02-30 bug', $this->thursday)['due_date']);
    }

    public function test_unknown_bang_words_stay_in_the_title(): void
    {
        $parsed = QuickAddParser::parse('Price is !important', $this->thursday);

        $this->assertSame('Price is !important', $parsed['title']);
        $this->assertNull($parsed['priority']);
    }
}
