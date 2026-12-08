<?php

namespace GlpiPlugin\Painelmanutencao;

use Config;

/**
 * Regras do painel: gerais, por tipo e por equipamento. Vale sempre a mais específica.
 */
final class Rules
{
    public const TABLE = 'glpi_plugin_painelmanutencao_rules';

    private const CONTEXT  = 'plugin:painelmanutencao';
    private const DEFAULTS = [
        'tolerance'      => 7,
        'goal'           => 90,
        'only_incidents' => 0,
        'with_unlinked'  => 0,
        'period'         => '6m',
    ];

    /**
     * @param array<string, int|string> $general
     * @param array<string, array{itemtype: string, items_id: int, is_visible: ?int, tolerance: ?int, goal: ?int}> $specific
     */
    private function __construct(private readonly array $general, private readonly array $specific) {}

    public static function load(): self
    {
        global $DB;

        $saved = Config::getConfigurationValues(self::CONTEXT, array_keys(self::DEFAULTS));
        $specific = [];
        foreach ($DB->request(['FROM' => self::TABLE, 'ORDER' => 'id']) as $row) {
            $specific[Equipment::key($row['itemtype'], (int) $row['items_id'])] = $row;
        }
        return new self($saved + self::DEFAULTS, $specific);
    }

    /** Dias depois da data planejada, para chamado sem "tempo para solução". */
    public function tolerance(string $itemtype = '', int $items_id = 0): int
    {
        return (int) $this->pick('tolerance', $itemtype, $items_id);
    }

    /** Aderência mínima, em %. */
    public function goal(string $itemtype = '', int $items_id = 0): int
    {
        return (int) $this->pick('goal', $itemtype, $items_id);
    }

    public function isVisible(string $itemtype, int $items_id = 0): bool
    {
        return (bool) ($itemtype === ''
            ? $this->general['with_unlinked']
            : $this->own($itemtype, $items_id)['is_visible'] ?? $this->own($itemtype)['is_visible'] ?? true);
    }

    public function onlyIncidents(): bool
    {
        return (bool) $this->general['only_incidents'];
    }

    public function withUnlinked(): bool
    {
        return (bool) $this->general['with_unlinked'];
    }

    public function period(): string
    {
        return (string) $this->general['period'];
    }

    /** @return array{itemtype: string, items_id: int, is_visible: ?int, tolerance: ?int, goal: ?int}|null */
    public function own(string $itemtype, int $items_id = 0): ?array
    {
        return $this->specific[Equipment::key($itemtype, $items_id)] ?? null;
    }

    /** @return array<string, array<string, mixed>> regras de equipamentos, sem as de tipos */
    public function ofEquipments(): array
    {
        return array_filter($this->specific, static fn(array $rule): bool => $rule['items_id'] > 0);
    }

    /** @param array<string, int|string> $values */
    public static function saveGeneral(array $values): void
    {
        Config::setConfigurationValues(self::CONTEXT, array_intersect_key($values, self::DEFAULTS));
    }

    /** Sem nenhum valor próprio, a regra deixa de existir. */
    public static function saveSpecific(string $itemtype, int $items_id, ?bool $visible, ?int $tolerance, ?int $goal): void
    {
        global $DB;

        $where = ['itemtype' => $itemtype, 'items_id' => $items_id];
        if ($visible === null && $tolerance === null && $goal === null) {
            $DB->delete(self::TABLE, $where);
            return;
        }
        $DB->updateOrInsert(self::TABLE, [
            'is_visible' => $visible === null ? null : (int) $visible,
            'tolerance'  => $tolerance,
            'goal'       => $goal,
        ], $where);
    }

    public static function clear(): void
    {
        Config::deleteConfigurationValues(self::CONTEXT, array_keys(self::DEFAULTS));
    }

    private function pick(string $name, string $itemtype, int $items_id): int|string
    {
        return $this->own($itemtype, $items_id)[$name] ?? $this->own($itemtype)[$name] ?? $this->general[$name];
    }
}
