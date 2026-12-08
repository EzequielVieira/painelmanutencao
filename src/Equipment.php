<?php

namespace GlpiPlugin\Painelmanutencao;

use CommonDBTM;
use Item_Ticket;
use Item_TicketRecurrent;
use Session;
use TicketRecurrent;

/**
 * Equipamentos do painel, identificados por "Tipo:ID".
 */
final class Equipment
{
    public static function key(string $itemtype, int $items_id): string
    {
        return "$itemtype:$items_id";
    }

    /** @return array{0: string, 1: int}|null */
    public static function parse(string $key): ?array
    {
        $cut = strrpos($key, ':');
        if ($cut === false) {
            return null;
        }
        $itemtype = substr($key, 0, $cut);
        $items_id = (int) substr($key, $cut + 1);
        return self::isType($itemtype) && $items_id > 0 ? [$itemtype, $items_id] : null;
    }

    /** O tipo pode ser de um plugin removido ou de um ativo personalizado apagado. */
    public static function isType(string $itemtype): bool
    {
        return $itemtype !== '' && is_a($itemtype, CommonDBTM::class, true) && getItemForItemtype($itemtype) !== false;
    }

    /** @return array<string, string> tipos já vinculados a algum chamado ou recorrente */
    public static function types(): array
    {
        global $DB;

        $types = [];
        foreach ([Item_Ticket::getTable(), Item_TicketRecurrent::getTable(), Rules::TABLE] as $table) {
            foreach ($DB->request(['SELECT' => 'itemtype', 'DISTINCT' => true, 'FROM' => $table]) as $row) {
                $itemtype = (string) $row['itemtype'];
                if (!isset($types[$itemtype]) && self::isType($itemtype)) {
                    $types[$itemtype] = $itemtype::getTypeName(Session::getPluralNumber());
                }
            }
        }
        asort($types, SORT_LOCALE_STRING);
        return $types;
    }

    /**
     * Opções do filtro: equipamentos com chamado ou recorrente nas entidades ativas.
     *
     * @return array<string, array<string, string>> tipo => chave => nome
     */
    public static function options(Rules $rules): array
    {
        global $DB;

        $keys = [];
        $links = [
            Item_Ticket::getTable()          => ['glpi_tickets', 'tickets_id', ['glpi_tickets.is_deleted' => 0]],
            Item_TicketRecurrent::getTable() => [TicketRecurrent::getTable(), 'ticketrecurrents_id', []],
        ];
        foreach ($links as $table => [$parent, $field, $where]) {
            $rows = $DB->request([
                'SELECT'     => ["$table.itemtype", "$table.items_id"],
                'DISTINCT'   => true,
                'FROM'       => $table,
                'INNER JOIN' => [$parent => ['ON' => [$parent => 'id', $table => $field]]],
                'WHERE'      => $where + getEntitiesRestrictCriteria($parent),
            ]);
            foreach ($rows as $row) {
                if ($rules->isVisible((string) $row['itemtype'], (int) $row['items_id'])) {
                    $keys[self::key((string) $row['itemtype'], (int) $row['items_id'])] = true;
                }
            }
        }

        $options = [];
        foreach (self::describe(array_keys($keys)) as $key => $equipment) {
            $options[$equipment['type']][$key] = $equipment['name'];
        }
        ksort($options, SORT_LOCALE_STRING);
        foreach ($options as &$names) {
            asort($names, SORT_NATURAL | SORT_FLAG_CASE);
        }
        return $options;
    }

    /**
     * Nomes em lote. Equipamento que não existe mais fica de fora.
     *
     * @param string[] $keys
     * @return array<string, array{name: string, type: string, itemtype: string, items_id: int}>
     */
    public static function describe(array $keys): array
    {
        global $DB;

        $by_type = [];
        foreach ($keys as $key) {
            if (($parsed = self::parse((string) $key)) !== null) {
                $by_type[$parsed[0]][] = $parsed[1];
            }
        }

        $found = [];
        foreach ($by_type as $itemtype => $ids) {
            $table  = $itemtype::getTable();
            $label  = $itemtype::getTypeName(1);
            $column = $itemtype::getNameField();
            $named  = $DB->fieldExists($table, $column);
            foreach (array_chunk($ids, 1000) as $chunk) {
                $rows = $DB->request(['SELECT' => $named ? ['id', $column] : ['id'], 'FROM' => $table, 'WHERE' => ['id' => $chunk]]);
                foreach ($rows as $row) {
                    $name = $named ? trim((string) $row[$column]) : '';
                    $found[self::key($itemtype, (int) $row['id'])] = [
                        'name'     => $name !== '' ? $name : "$label {$row['id']}",
                        'type'     => $label,
                        'itemtype' => $itemtype,
                        'items_id' => (int) $row['id'],
                    ];
                }
            }
        }
        return $found;
    }
}
