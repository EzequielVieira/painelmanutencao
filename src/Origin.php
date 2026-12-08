<?php

namespace GlpiPlugin\Painelmanutencao;

use CommonDBTM;
use Log;
use TicketRecurrent;

/**
 * De qual recorrente veio cada chamado.
 *
 * O GLPI não grava isso no chamado, só no histórico do recorrente ("Chamado 123 foi criado com
 * sucesso"). Ler o histórico vale para os chamados novos e para os anteriores à instalação.
 */
final class Origin
{
    public const TABLE = 'glpi_plugin_painelmanutencao_origins';

    /** Lê o que entrou no histórico desde a última leitura. Também é chamado por gancho. */
    public static function sync(?CommonDBTM $item = null): void
    {
        global $DB;

        $last = $DB->request(['SELECT' => ['MAX' => 'logs_id AS id'], 'FROM' => self::TABLE])->current()['id'] ?? 0;
        $logs = $DB->request([
            'SELECT' => ['id', 'items_id', 'new_value', 'date_mod'],
            'FROM'   => Log::getTable(),
            'WHERE'  => [
                'itemtype'      => TicketRecurrent::class,
                'linked_action' => Log::HISTORY_LOG_SIMPLE_MESSAGE,
                'id'            => ['>', (int) $last],
            ],
            'ORDER'  => 'id',
        ]);

        $starts = [];
        foreach ($logs as $log) {
            // O texto muda com o idioma, mas o único número é o do chamado. Falha não traz número.
            if (preg_match('/\d+/', (string) $log['new_value'], $match) !== 1) {
                continue;
            }
            $ticket = $DB->request([
                'SELECT' => 'date',
                'FROM'   => 'glpi_tickets',
                'WHERE'  => ['id' => (int) $match[0]],
            ])->current();
            if (!$ticket) {
                continue;
            }

            // Até o GLPI 11.0.6, ao menos, o recorrente que cria um chamado por equipamento data
            // certo só o primeiro: os seguintes saem com a data da próxima ocorrência. Todos os
            // da mesma execução valem pela data do primeiro.
            $run   = $log['items_id'] . ' ' . $log['date_mod'];
            $date  = strtotime((string) $ticket['date']);
            $start = $starts[$run] ??= self::startOfRun((int) $log['items_id'], (string) $log['date_mod']) ?? $date;

            $DB->updateOrInsert(self::TABLE, [
                'ticketrecurrents_id' => $log['items_id'],
                'logs_id'             => $log['id'],
                'run_date'            => $log['date_mod'],
                'shift'               => max(0, $date - $start),
            ], ['tickets_id' => (int) $match[0]]);
        }
    }

    public static function ticketPurged(CommonDBTM $ticket): void
    {
        global $DB;

        $DB->delete(self::TABLE, ['tickets_id' => $ticket->getID()]);
    }

    /** Data do primeiro chamado da execução, se ele já foi lido antes. */
    private static function startOfRun(int $recurrent, string $run_date): ?int
    {
        global $DB;

        $first = $DB->request([
            'SELECT'     => ['glpi_tickets.date', self::TABLE . '.shift'],
            'FROM'       => self::TABLE,
            'INNER JOIN' => ['glpi_tickets' => ['ON' => ['glpi_tickets' => 'id', self::TABLE => 'tickets_id']]],
            'WHERE'      => [self::TABLE . '.ticketrecurrents_id' => $recurrent, self::TABLE . '.run_date' => $run_date],
            'ORDER'      => self::TABLE . '.logs_id',
            'LIMIT'      => 1,
        ])->current();
        return $first ? strtotime($first['date']) - (int) $first['shift'] : null;
    }
}
