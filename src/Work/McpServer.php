<?php

namespace Villermen\Toolbox\Work;

use Villermen\Toolbox\Profile;

/**
 * @see https://modelcontextprotocol.io/specification/2025-06-18
 */
class McpServer
{
    private const DATE = ['type' => 'string', 'description' => 'YYYY-MM-DD'];
    private const TIME = ['type' => 'string', 'description' => 'HH:MM'];

    public function __construct(
        private WorkApp $app,
        private Profile $profile,
    ) {
    }

    public function handleRequest(array $request): array
    {
        return match ($request['method'] ?? null) {
            'initialize' => ['result' => [
                'protocolVersion' => '2025-06-18',
                'capabilities' => ['tools' => new \stdClass()],
                'serverInfo' => ['name' => 'toolbox', 'version' => '1.0.0'],
            ]],
            'ping' => ['result' => new \stdClass()],
            'tools/list' => ['result' => ['tools' => $this->getTools()]],
            'tools/call' => ['result' => $this->callTool(
                $request['params']['name'] ?? '',
                $request['params']['arguments'] ?? []
            )],
            default => ['error' => ['code' => -32601, 'message' => 'Method not found.']],
        };
    }

    private function getTools(): array
    {
        return [
            $this->createTool(
                'get_workdays',
                'Get worked and scheduled hours per day. A range without end is still running and counts until now.',
                ['from' => self::DATE, 'to' => self::DATE],
                ['from', 'to']
            ),
            $this->createTool(
                'checkin',
                'Check in, or check out when already checked in. Leave out date and time to use the current time.',
                ['date' => self::DATE, 'time' => self::TIME],
                []
            ),
            $this->createTool(
                'add_range',
                'Add worked time after the existing ranges of a day. Not possible while checked in.',
                ['date' => self::DATE, 'start' => self::TIME, 'end' => self::TIME],
                ['date', 'start', 'end']
            ),
            $this->createTool(
                'add_full_day',
                'Add the scheduled hours to an empty day.',
                [
                    'date' => self::DATE,
                    'type' => ['type' => 'string', 'enum' => array_column(WorkrangeType::cases(), 'name')],
                ],
                ['date', 'type']
            ),
            $this->createTool(
                'clear_workday',
                'Permanently remove all ranges of a day.',
                ['date' => self::DATE],
                ['date']
            ),
        ];
    }

    private function createTool(string $name, string $description, array $properties, array $required): array
    {
        return [
            'name' => $name,
            'description' => $description,
            'inputSchema' => ['type' => 'object', 'properties' => $properties, 'required' => $required],
        ];
    }

    private function callTool(string $name, array $arguments): array
    {
        try {
            $result = match ($name) {
                'get_workdays' => $this->getWorkdays($arguments),
                'checkin' => $this->formatWorkday($this->app->addCheckin(
                    $this->profile,
                    ($arguments
                        ? $this->parseTime($arguments, 'time')
                        : new \DateTimeImmutable('now', $this->profile->getTimezone())
                    )
                )),
                'add_range' => $this->formatWorkday($this->app->addRange(
                    $this->profile,
                    $this->parseTime($arguments, 'start'),
                    $this->parseTime($arguments, 'end')
                )),
                'add_full_day' => $this->formatWorkday($this->app->addFullDay(
                    $this->profile,
                    $this->parseDate($arguments, 'date'),
                    $this->parseType($arguments)
                )),
                'clear_workday' => $this->formatWorkday($this->app->clearWorkday(
                    $this->profile,
                    $this->parseDate($arguments, 'date')
                )),
                default => throw new \InvalidArgumentException('Tool does not exist.'),
            };
        } catch (\InvalidArgumentException $exception) {
            return ['content' => [['type' => 'text', 'text' => $exception->getMessage()]], 'isError' => true];
        }

        return ['content' => [['type' => 'text', 'text' => json_encode($result)]]];
    }

    private function getWorkdays(array $arguments): array
    {
        $day = $this->parseDate($arguments, 'from');
        $to = $this->parseDate($arguments, 'to');

        $workdays = [];
        while ($day <= $to) {
            $workdays[] = $this->formatWorkday($this->profile->getOrCreateWorkday($day));
            $day = $day->modify('+1 day');
        }

        return [
            'workdays' => $workdays,
            'totalHours' => round(array_sum(array_column($workdays, 'hours')), 2),
            'totalScheduledHours' => array_sum(array_column($workdays, 'scheduledHours')),
        ];
    }

    private function formatWorkday(Workday $workday): array
    {
        $now = new \DateTimeImmutable('now', $this->profile->getTimezone());
        $workSettings = $this->profile->getWorkSettings();

        return [
            'date' => $workday->getDate()->format('Y-m-d'),
            'ranges' => array_map(fn (Workrange $range): array => [
                'type' => $range->getType()->name,
                'start' => $range->getStart()->format('H:i'),
                'end' => $range->getEnd()?->format('H:i'),
            ], $workday->getRanges()),
            'hours' => round($workday->getTotalDurationAt($now, $workSettings) / 3600, 2),
            'scheduledHours' => $workSettings->getSchedule()[(int)$workday->getDate()->format('N') - 1],
        ];
    }

    private function parseDate(array $arguments, string $name): \DateTimeImmutable
    {
        return $this->parse('!Y-m-d', $arguments[$name] ?? '');
    }

    private function parseTime(array $arguments, string $name): \DateTimeImmutable
    {
        return $this->parse('Y-m-d H:i', sprintf('%s %s', $arguments['date'] ?? '', $arguments[$name] ?? ''));
    }

    private function parse(string $format, string $value): \DateTimeImmutable
    {
        return (
            \DateTimeImmutable::createFromFormat($format, $value, $this->profile->getTimezone()) ?:
            throw new \InvalidArgumentException(sprintf('Invalid date or time "%s".', $value))
        );
    }

    private function parseType(array $arguments): WorkrangeType
    {
        $types = array_column(WorkrangeType::cases(), null, 'name');
        return ($types[$arguments['type'] ?? ''] ?? throw new \InvalidArgumentException('Invalid type.'));
    }
}
