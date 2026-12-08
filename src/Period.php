<?php

namespace GlpiPlugin\Painelmanutencao;

use DateTimeImmutable;
use Session;

/**
 * Intervalo analisado, dividido em semanas ou meses para os gráficos.
 */
final class Period
{
    public const PRESETS = [
        'mes'         => 'Este mês',
        'mes_passado' => 'Mês passado',
        '3m'          => 'Últimos 3 meses',
        '6m'          => 'Últimos 6 meses',
        '12m'         => 'Últimos 12 meses',
        'ano'         => 'Este ano',
        'livre'       => 'Escolher datas',
    ];

    private const MONTHS    = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    private const MAX_YEARS = 3;

    private function __construct(public readonly string $preset, public readonly int $from, public readonly int $to) {}

    /** Datas inválidas ou faltando caem no período deste mês. */
    public static function of(string $preset, string $from = '', string $to = ''): self
    {
        $month = (new DateTimeImmutable(Session::getCurrentTime()))->modify('first day of this month')->setTime(0, 0);
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        $end   = DateTimeImmutable::createFromFormat('!Y-m-d', $to);
        if (!isset(self::PRESETS[$preset]) || ($preset === 'livre' && ($start === false || $end === false))) {
            $preset = 'mes';
        }

        [$start, $end] = match ($preset) {
            'mes'         => [$month, $month->modify('last day of this month')],
            'mes_passado' => [$month->modify('-1 month'), $month->modify('-1 day')],
            '3m'          => [$month->modify('-2 months'), $month->modify('last day of this month')],
            '6m'          => [$month->modify('-5 months'), $month->modify('last day of this month')],
            '12m'         => [$month->modify('-11 months'), $month->modify('last day of this month')],
            'ano'         => [$month->modify('first day of january'), $month->modify('last day of december')],
            'livre'       => $start <= $end ? [$start, $end] : [$end, $start],
        };
        $end = min($end, $start->modify('+' . self::MAX_YEARS . ' years -1 day'));
        return new self($preset, $start->getTimestamp(), $end->setTime(23, 59, 59)->getTimestamp());
    }

    public function contains(int $date): bool
    {
        return $date >= $this->from && $date <= $this->to;
    }

    /** @return array<string, string> o que repassar nos links para manter o período */
    public function query(): array
    {
        return ['periodo' => $this->preset] + ($this->preset === 'livre'
            ? ['de' => date('Y-m-d', $this->from), 'ate' => date('Y-m-d', $this->to)]
            : []);
    }

    /** @return array<string, array{label: string, title: string}> */
    public function slices(): array
    {
        $slices = [];
        $date   = (new DateTimeImmutable())->setTimestamp($this->from);
        while ($date->getTimestamp() <= $this->to) {
            if ($this->byMonth()) {
                $month = self::MONTHS[(int) $date->format('n') - 1];
                // Em até um ano, basta o ano na primeira coluna e em janeiro.
                $year  = $slices === [] || $date->format('n') === '1' || $this->to - $this->from > 366 * DAY_TIMESTAMP ? $date->format('/y') : '';
                $slice = ['label' => $month . $year, 'title' => $month . $date->format('/Y')];
                $next  = $date->modify('first day of next month');
            } else {
                $next  = $date->modify('monday next week');
                $last  = min($next->getTimestamp() - DAY_TIMESTAMP / 2, $this->to);
                $slice = ['label' => $date->format('d/m'), 'title' => $date->format('d/m') . ' a ' . date('d/m', (int) $last)];
            }
            $slices[$this->slice($date->getTimestamp())] = $slice;
            $date = $next->setTime(0, 0);
        }
        return $slices;
    }

    /** Fatia em que a data cai. */
    public function slice(int $date): string
    {
        return date($this->byMonth() ? 'Y-m' : 'o-\WW', $date);
    }

    public function byMonth(): bool
    {
        return $this->to - $this->from > 62 * DAY_TIMESTAMP;
    }
}
