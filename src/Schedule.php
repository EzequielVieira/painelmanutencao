<?php

namespace GlpiPlugin\Painelmanutencao;

use Calendar;
use TicketRecurrent;
use TicketTemplatePredefinedField;

/**
 * Preventivas que os recorrentes ainda vão gerar, pelas mesmas contas de
 * CommonITILRecurrent::computeNextCreationDate().
 */
final class Schedule
{
    /** Por recorrente: evita que um recorrente de hora em hora domine a página. */
    private const LIMIT = 2000;

    /**
     * @return iterable<array{date: int, name: string, itemtype: string, items_id: int}>
     */
    public static function upcoming(Period $period): iterable
    {
        global $DB;

        $recurrents = $DB->request([
            'FROM'  => TicketRecurrent::getTable(),
            'WHERE' => [
                'is_active'          => 1,
                // Sem modelo, o GLPI não cria o chamado.
                'tickettemplates_id' => ['>', 0],
                'NOT'                => ['next_creation_date' => null],
                ...getEntitiesRestrictCriteria(TicketRecurrent::getTable()),
            ],
        ]);
        foreach ($recurrents as $recurrent) {
            $dates = self::dates($recurrent, $period->from, $period->to);
            if ($dates === []) {
                continue;
            }
            $targets = self::targets($recurrent);
            foreach ($dates as $date) {
                foreach ($targets as [$itemtype, $items_id]) {
                    yield ['date' => $date, 'name' => (string) $recurrent['name'], 'itemtype' => $itemtype, 'items_id' => $items_id];
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $recurrent
     * @return int[] datas planejadas dentro do intervalo
     */
    public static function dates(array $recurrent, int $from, int $to): array
    {
        $next        = strtotime((string) $recurrent['next_creation_date']);
        $begin       = strtotime((string) $recurrent['begin_date']);
        $before      = (int) $recurrent['create_before'];
        $periodicity = (string) $recurrent['periodicity'];
        $end         = $recurrent['end_date'] !== null ? min($to, strtotime($recurrent['end_date'])) : $to;

        if (preg_match('/^(\d+)(MONTH|YEAR)$/', $periodicity, $match) === 1) {
            $seconds = (int) $match[1] * MONTH_TIMESTAMP;
            $step    = "+ {$match[1]} {$match[2]}";
        } else {
            $seconds = (int) $periodicity;
            $step    = $seconds % DAY_TIMESTAMP === 0
                ? '+ ' . intdiv($seconds, DAY_TIMESTAMP) . ' DAY'
                : '+ ' . intdiv($seconds, HOUR_TIMESTAMP) . ' HOUR';
        }
        if ($next === false || $begin === false || $seconds < HOUR_TIMESTAMP) {
            return [];
        }

        $calendar = new Calendar();
        $has_calendar = $recurrent['calendars_id'] > 0
            && $calendar->getFromDB($recurrent['calendars_id'])
            && $calendar->hasAWorkingDay();

        $dates = [];
        if ($has_calendar && $seconds < DAY_TIMESTAMP) {
            $date = $next + $before;
            while ($date <= $end && count($dates) < self::LIMIT) {
                if ($date >= $from) {
                    $dates[] = $date;
                }
                $following = strtotime($calendar->computeEndDate(date('Y-m-d H:i:s', $date), $seconds));
                if ($following <= $date) {
                    break;
                }
                $date = $following;
            }
            return $dates;
        }

        for ($creation = $begin - $before; $creation + $before <= $end && count($dates) < self::LIMIT; $creation = strtotime($step, $creation)) {
            // O calendário só adia: muito antes da próxima criação não há o que calcular.
            if ($creation < $next - MONTH_TIMESTAMP) {
                continue;
            }
            $date = $has_calendar ? self::workingTime($calendar, $creation + $before) : $creation + $before;
            if ($date - $before >= $next && $date >= $from && $date <= $end) {
                // Sábado, domingo e segunda podem cair na mesma segunda: o GLPI cria um só.
                $dates[$date] = $date;
            }
        }
        return array_values($dates);
    }

    private static function workingTime(Calendar $calendar, int $date): int
    {
        for ($days = 0; $days < 366 && ($calendar->isHoliday(date('Y-m-d', $date)) || !$calendar->isAWorkingDay($date)); $days++) {
            $date = strtotime('+ 1 day', $date);
        }
        return $calendar->isAWorkingHour($date)
            ? $date
            : strtotime($calendar->computeEndDate(date('Y-m-d 00:00:00', $date), 0));
    }

    /**
     * Equipamentos dos chamados que uma ocorrência gera: os vinculados ao recorrente e os
     * predefinidos no modelo.
     *
     * @param array<string, mixed> $recurrent
     * @return array<int, array{0: string, 1: int}>
     */
    private static function targets(array $recurrent): array
    {
        $item = new TicketRecurrent();
        $item->fields = $recurrent;
        $linked    = self::flatten($item->getRelatedElements());
        $predefined = (new TicketTemplatePredefinedField())->getPredefinedFields((int) $recurrent['tickettemplates_id'], true);
        $template  = self::flatten((array) ($predefined['items_id'] ?? []));

        if ($recurrent['ticket_per_item']) {
            $targets = [];
            foreach ($linked as $target) {
                $targets = [...$targets, ...array_unique([$target, ...$template], SORT_REGULAR)];
            }
            return $targets;
        }
        return array_values(array_unique([...$linked, ...$template], SORT_REGULAR)) ?: [['', 0]];
    }

    /**
     * @param array<string, array<int>> $items
     * @return array<int, array{0: string, 1: int}>
     */
    private static function flatten(array $items): array
    {
        $list = [];
        foreach ($items as $itemtype => $ids) {
            foreach ((array) $ids as $id) {
                $list[] = [(string) $itemtype, (int) $id];
            }
        }
        return $list;
    }
}
