<?php

namespace GlpiPlugin\Painelmanutencao;

use Item_Ticket;
use Session;
use Ticket;

/**
 * Uma preventiva ou corretiva de um equipamento. Chamado com três equipamentos vira três.
 */
final class Maintenance
{
    public function __construct(
        public readonly Situation $situation,
        public readonly string $itemtype,
        public readonly int $items_id,
        /** Data planejada da preventiva ou de abertura da corretiva. */
        public readonly int $date,
        public readonly ?int $due = null,
        public readonly ?int $done = null,
        public readonly int $tickets_id = 0,
        /** Nome do recorrente, na preventiva que ainda não virou chamado. */
        public readonly string $name = '',
    ) {}

    public function key(): string
    {
        return Equipment::key($this->itemtype, $this->items_id);
    }

    /**
     * Tudo o que cai no período, nas entidades ativas do usuário.
     *
     * @param string[] $only chaves de equipamentos; vazio = todos
     * @return iterable<self>
     */
    public static function find(Period $period, Rules $rules, string $itemtype = '', array $only = []): iterable
    {
        yield from self::fromTickets($period, $rules, $itemtype, $only);
        foreach (Schedule::upcoming($period) as $planned) {
            $matches = ($itemtype === '' || $planned['itemtype'] === $itemtype)
                && ($only === [] || in_array(Equipment::key($planned['itemtype'], $planned['items_id']), $only, true));
            if ($matches) {
                // Com as ações automáticas paradas, o prazo pode vencer antes de o chamado existir.
                $due       = self::dueByTolerance($planned['date'], $rules, $planned['itemtype'], $planned['items_id']);
                $situation = strtotime(Session::getCurrentTime()) > $due ? Situation::Missed : Situation::Planned;
                yield new self($situation, $planned['itemtype'], $planned['items_id'], $planned['date'], name: $planned['name']);
            }
        }
    }

    /**
     * @param string[] $only
     * @return iterable<self>
     */
    private static function fromTickets(Period $period, Rules $rules, string $itemtype, array $only): iterable
    {
        global $DB;

        $link   = Item_Ticket::getTable();
        $origin = Origin::TABLE;
        $where  = ['glpi_tickets.is_deleted' => 0] + getEntitiesRestrictCriteria('glpi_tickets');
        if ($itemtype !== '') {
            $where["$link.itemtype"] = $itemtype;
        }
        if ($only !== []) {
            $equipments = array_filter(array_map(Equipment::parse(...), $only));
            $where[] = ['OR' => array_map(
                static fn(array $e): array => ["$link.itemtype" => $e[0], "$link.items_id" => $e[1]],
                array_values($equipments)
            ) ?: [['glpi_tickets.id' => 0]]];
        }

        $dates = [
            [
                ['glpi_tickets.date' => ['>=', date('Y-m-d H:i:s', $period->from)]],
                ['glpi_tickets.date' => ['<=', date('Y-m-d H:i:s', $period->to)]],
                ['OR' => [["$origin.shift" => null], ["$origin.shift" => 0]]],
            ],
            // A data gravada nestes não é a planejada: veja Origin.
            [["$origin.shift" => ['>', 0]]],
        ];
        foreach ($dates as $criteria) {
            $rows = $DB->request([
                'SELECT'    => [
                    'glpi_tickets.id', 'glpi_tickets.date', 'glpi_tickets.type', 'glpi_tickets.status',
                    'glpi_tickets.solvedate', 'glpi_tickets.closedate', 'glpi_tickets.time_to_resolve', 'glpi_tickets.begin_waiting_date',
                    "$link.itemtype", "$link.items_id", "$origin.ticketrecurrents_id", "$origin.shift",
                ],
                'FROM'      => 'glpi_tickets',
                'LEFT JOIN' => [
                    $link   => ['ON' => [$link => 'tickets_id', 'glpi_tickets' => 'id']],
                    $origin => ['ON' => [$origin => 'tickets_id', 'glpi_tickets' => 'id']],
                ],
                'WHERE'     => [...$where, ...$criteria],
            ]);
            foreach ($rows as $row) {
                $maintenance = self::fromRow($row, $rules);
                if ($maintenance !== null && $period->contains($maintenance->date)) {
                    yield $maintenance;
                }
            }
        }
    }

    /** @param array<string, mixed> $row */
    private static function fromRow(array $row, Rules $rules): ?self
    {
        $itemtype = (string) $row['itemtype'];
        $items_id = (int) $row['items_id'];
        $shift    = (int) $row['shift'];
        $date     = strtotime($row['date']) - $shift;
        $solved   = in_array((int) $row['status'], [...Ticket::getSolvedStatusArray(), ...Ticket::getClosedStatusArray()], true);
        $done     = $solved ? strtotime($row['solvedate'] ?? $row['closedate'] ?? $row['date']) : null;

        if ($row['ticketrecurrents_id'] === null) {
            if ($rules->onlyIncidents() && (int) $row['type'] !== Ticket::INCIDENT_TYPE) {
                return null;
            }
            $situation = $solved ? Situation::CorrectiveDone : Situation::CorrectiveOpen;
            return new self($situation, $itemtype, $items_id, $date, null, $done, (int) $row['id']);
        }

        $limit = $row['time_to_resolve'];
        $due   = $limit !== null
            ? strtotime($limit) - $shift
            : self::dueByTolerance($date, $rules, $itemtype, $items_id);
        // Como no GLPI, o "tempo para solução" não corre com o chamado pendente.
        $paused = $limit !== null && (int) $row['status'] === Ticket::WAITING && $row['begin_waiting_date'] !== null;
        $now    = strtotime($paused ? $row['begin_waiting_date'] : Session::getCurrentTime());

        $situation = match (true) {
            $solved     => $done <= $due ? Situation::OnTime : Situation::Late,
            $now > $due => Situation::Missed,
            default     => Situation::Open,
        };
        return new self($situation, $itemtype, $items_id, $date, $due, $done, (int) $row['id']);
    }

    /** O prazo vai até o fim do último dia de tolerância. */
    private static function dueByTolerance(int $date, Rules $rules, string $itemtype, int $items_id): int
    {
        return strtotime(sprintf('+%d days 23:59:59', $rules->tolerance($itemtype, $items_id)), $date);
    }
}
