<?php

namespace GlpiPlugin\Painelmanutencao;

/**
 * Soma as manutenções do período: no total, por equipamento, por tipo e por fatia de tempo.
 */
final class Report
{
    public readonly Tally $total;

    /** Chamados sem equipamento que ficaram fora da conta. */
    public readonly Tally $unlinked;

    /** @var array<string, Tally> */
    private array $equipments = [];

    /** @var array<string, Tally> */
    private array $slices = [];

    /** @param iterable<Maintenance> $maintenances */
    public function __construct(iterable $maintenances, private readonly Period $period, private readonly Rules $rules, bool $all = false)
    {
        $this->total    = new Tally();
        $this->unlinked = new Tally();
        foreach ($maintenances as $maintenance) {
            if (!$all && !$rules->isVisible($maintenance->itemtype, $maintenance->items_id)) {
                if ($maintenance->itemtype === '') {
                    $this->unlinked->add($maintenance->situation);
                }
                continue;
            }
            $slice = $period->slice($maintenance->date);
            foreach ([
                $this->total,
                $this->equipments[$maintenance->key()] ??= new Tally(),
                $this->slices[$slice] ??= new Tally(),
            ] as $tally) {
                $tally->add($maintenance->situation);
            }
        }
    }

    /**
     * Meta do conjunto: a dos equipamentos somados, se for a mesma para todos, ou a geral.
     */
    public function goal(): int
    {
        $goals = [];
        foreach (array_keys($this->equipments) as $key) {
            $goals[] = $this->rules->goal(...(Equipment::parse($key) ?? ['', 0]));
        }
        $goals = array_unique($goals);
        return count($goals) === 1 ? $goals[0] : $this->rules->goal();
    }

    /**
     * Linhas da tabela, dos piores resultados para os melhores.
     *
     * @return array<int, array{name: string, type: string, key: string, itemtype: string, goal: int, tally: Tally}>
     */
    public function rows(): array
    {
        $names = Equipment::describe(array_keys($this->equipments));
        $rows  = [];
        foreach ($this->equipments as $key => $tally) {
            $equipment = $names[$key] ?? null;
            $rows[] = [
                'key'      => $equipment !== null ? $key : '',
                'name'     => $equipment['name'] ?? (str_starts_with($key, ':') ? 'Sem equipamento vinculado' : 'Equipamento excluído'),
                'type'     => $equipment['type'] ?? '',
                'itemtype' => $equipment['itemtype'] ?? '',
                'goal'     => $this->rules->goal($equipment['itemtype'] ?? '', $equipment['items_id'] ?? 0),
                'tally'    => $tally,
            ];
        }
        return self::worstFirst($rows);
    }

    /**
     * As mesmas linhas, somadas por tipo de equipamento.
     *
     * @return array<int, array{name: string, type: string, key: string, itemtype: string, goal: int, tally: Tally}>
     */
    public function rowsByType(): array
    {
        $types = [];
        foreach ($this->rows() as $row) {
            $types[$row['itemtype']] ??= [
                'key'      => '',
                'name'     => $row['type'] !== '' ? $row['type'] : $row['name'],
                'type'     => '',
                'itemtype' => $row['itemtype'],
                'goal'     => $this->rules->goal($row['itemtype']),
                'tally'    => new Tally(),
            ];
            $types[$row['itemtype']]['tally']->merge($row['tally']);
        }
        return self::worstFirst(array_values($types));
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private static function worstFirst(array $rows): array
    {
        usort($rows, static fn(array $a, array $b): int =>
            [$b['tally']->violated(), $a['tally']->adherence() ?? 101, $b['tally']->corrective()]
            <=> [$a['tally']->violated(), $b['tally']->adherence() ?? 101, $a['tally']->corrective()]
            ?: strnatcasecmp($a['name'], $b['name']));
        return $rows;
    }

    /** @return array<string, mixed> colunas e escalas dos dois gráficos */
    public function chart(): array
    {
        $columns = [];
        foreach ($this->period->slices() as $key => $slice) {
            $columns[] = $slice + ['tally' => $this->slices[$key] ?? new Tally()];
        }
        $planned    = array_map(static fn(array $c): int => $c['tally']->planned(), $columns);
        $corrective = array_map(static fn(array $c): int => $c['tally']->corrective(), $columns);
        return [
            'columns' => $columns,
            // Rótulo em todas as colunas só até 12.
            'skip'    => max(1, (int) ceil(count($columns) / 12)),
            'status'  => self::scale(max([0, ...$planned])),
            'versus'  => self::scale(max([0, ...$planned, ...$corrective])),
        ];
    }

    /** @return array{top: int, ticks: int[]} eixo com até 5 divisões em números redondos */
    private static function scale(int $max): array
    {
        $step = 1;
        for ($power = 1; $step * 5 < $max; $power *= 10) {
            foreach ([1, 2, 5] as $factor) {
                $step = $factor * $power;
                if ($step * 5 >= $max) {
                    break;
                }
            }
        }
        $top = $step * max(1, (int) ceil($max / $step));
        return ['top' => $top, 'ticks' => range(0, $top, $step)];
    }
}
