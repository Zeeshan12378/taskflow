<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * Reads a one-line task such as "Fix login bug @sara tomorrow !high #web".
 *
 * Tokens may appear anywhere: @person, #project, !priority and a due date
 * ("today", "tomorrow", a weekday, "next week", "in 3 days" or 2026-12-31).
 * Whatever is left becomes the title. Names are returned as typed; the caller
 * matches them against people and projects the user can see.
 */
class QuickAddParser
{
    private const PRIORITY_ALIASES = [
        'low' => 'low', 'l' => 'low',
        'medium' => 'medium', 'med' => 'medium', 'm' => 'medium',
        'high' => 'high', 'h' => 'high',
        'urgent' => 'urgent', 'u' => 'urgent', '!' => 'urgent',
    ];

    private const WEEKDAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    /**
     * @return array{title: string, person: ?string, project: ?string, priority: ?string, due_date: ?string}
     */
    public static function parse(string $input, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $text = ' '.(string) preg_replace('/\s+/', ' ', trim($input)).' ';
        $result = ['title' => '', 'person' => null, 'project' => null, 'priority' => null, 'due_date' => null];

        $text = (string) preg_replace_callback('/\s@([\p{L}\p{N}._-]+)(?=\s)/u', function (array $match) use (&$result): string {
            $result['person'] ??= $match[1];

            return ' ';
        }, $text);

        $text = (string) preg_replace_callback('/\s#([\p{L}\p{N}._-]+)(?=\s)/u', function (array $match) use (&$result): string {
            $result['project'] ??= $match[1];

            return ' ';
        }, $text);

        $text = (string) preg_replace_callback('/\s!([a-z]*!?)(?=\s)/i', function (array $match) use (&$result): string {
            $priority = self::PRIORITY_ALIASES[strtolower($match[1])] ?? null;

            if ($priority === null) {
                return $match[0];
            }

            $result['priority'] ??= $priority;

            return ' ';
        }, $text);

        $datePatterns = [
            '/\s(\d{4}-\d{2}-\d{2})(?=\s)/' => fn (array $m): ?CarbonImmutable => self::dateFromIso($m[1]),
            '/\sin (\d{1,3}) (day|days|week|weeks)(?=\s)/i' => fn (array $m): CarbonImmutable => str_starts_with(strtolower($m[2]), 'week')
                ? $today->addWeeks((int) $m[1])
                : $today->addDays((int) $m[1]),
            '/\snext week(?=\s)/i' => fn (): CarbonImmutable => $today->next('monday'),
            '/\s(today|tomorrow|tmrw)(?=\s)/i' => fn (array $m): CarbonImmutable => strtolower($m[1]) === 'today' ? $today : $today->addDay(),
            '/\s(?:on |next )?('.implode('|', self::WEEKDAYS).')(?=\s)/i' => fn (array $m): CarbonImmutable => $today->next(strtolower($m[1])),
        ];

        foreach ($datePatterns as $pattern => $resolve) {
            if ($result['due_date'] !== null) {
                break;
            }

            $text = (string) preg_replace_callback($pattern, function (array $match) use (&$result, $resolve): string {
                $date = $resolve($match);

                if ($date === null || $result['due_date'] !== null) {
                    return $match[0];
                }

                $result['due_date'] = $date->toDateString();

                return ' ';
            }, $text, 1);
        }

        $result['title'] = trim((string) preg_replace('/\s+/', ' ', $text));

        return $result;
    }

    private static function dateFromIso(string $value): ?CarbonImmutable
    {
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (InvalidFormatException) {
            return null;
        }

        return $date?->format('Y-m-d') === $value ? $date : null;
    }
}
