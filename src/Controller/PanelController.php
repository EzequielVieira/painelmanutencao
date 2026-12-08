<?php

namespace GlpiPlugin\Painelmanutencao\Controller;

use Glpi\Controller\AbstractController;
use Glpi\Exception\Http\AccessDeniedHttpException;
use Glpi\Exception\Http\NotFoundHttpException;
use Glpi\Http\Firewall;
use Glpi\Security\Attribute\SecurityStrategy;
use GlpiPlugin\Painelmanutencao\Equipment;
use GlpiPlugin\Painelmanutencao\Maintenance;
use GlpiPlugin\Painelmanutencao\Menu;
use GlpiPlugin\Painelmanutencao\Origin;
use GlpiPlugin\Painelmanutencao\Period;
use GlpiPlugin\Painelmanutencao\Report;
use GlpiPlugin\Painelmanutencao\Rules;
use Session;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Ticket;

#[SecurityStrategy(Firewall::STRATEGY_CENTRAL_ACCESS)]
final class PanelController extends AbstractController
{
    private const MAX_ROWS    = 500;
    private const MAX_TICKETS = 200;

    #[Route('/', name: 'panel', methods: ['GET'])]
    public function panel(Request $request): Response
    {
        $this->start();
        $rules    = Rules::load();
        $period   = $this->period($request, $rules);
        $options  = Equipment::options($rules);
        $types    = [];
        foreach ($options as $label => $equipments) {
            $types[Equipment::parse((string) array_key_first($equipments))[0]] = $label;
        }
        $itemtype = $request->query->getString('tipo');
        $itemtype = isset($types[$itemtype]) ? $itemtype : '';
        $chosen   = array_values(array_intersect(
            array_filter($request->query->all('equipamentos'), is_string(...)),
            array_merge([], ...array_map(array_keys(...), array_values($options)))
        ));

        $report  = new Report(Maintenance::find($period, $rules, $itemtype, $chosen), $period, $rules);
        $by_type = $request->query->getString('ver') === 'tipo';
        $rows    = $by_type ? $report->rowsByType() : $report->rows();
        return $this->render('@painelmanutencao/panel.html.twig', [
            'period'     => $period,
            'presets'    => Period::PRESETS,
            'types'      => $types,
            'itemtype'   => $itemtype,
            'options'    => $options,
            'chosen'     => $chosen,
            'report'     => $report,
            'by_type'    => $by_type,
            'rows'       => array_slice($rows, 0, self::MAX_ROWS),
            'total_rows' => count($rows),
            'rules'      => $rules,
            'can_config' => self::canConfig(),
        ]);
    }

    #[Route('/equipamento', name: 'equipment', methods: ['GET'])]
    public function equipment(Request $request): Response
    {
        $this->start();
        $key = $request->query->getString('item');
        [$itemtype, $items_id] = Equipment::parse($key) ?? throw new NotFoundHttpException();
        $equipment = Equipment::describe([$key])[$key] ?? throw new NotFoundHttpException();

        $rules  = Rules::load();
        $period = $this->period($request, $rules);
        $list   = iterator_to_array(Maintenance::find($period, $rules, $itemtype, [$key]), false);
        $item   = getItemForItemtype($itemtype);
        $can_view = $item->can($items_id, READ);
        if (!$can_view && $list === []) {
            throw new AccessDeniedHttpException();
        }

        usort($list, static fn(Maintenance $a, Maintenance $b): int => $b->date <=> $a->date);
        $preventives = array_filter($list, static fn(Maintenance $m): bool => $m->situation->isPreventive());
        $correctives = array_filter($list, static fn(Maintenance $m): bool => !$m->situation->isPreventive());
        return $this->render('@painelmanutencao/equipment.html.twig', [
            'key'         => $key,
            'equipment'   => $equipment,
            'url'         => $can_view ? $item->getLinkURL() : '',
            'period'      => $period,
            'presets'     => Period::PRESETS,
            'report'      => new Report($list, $period, $rules, true),
            'preventives' => $this->withTickets($preventives),
            'correctives' => $this->withTickets($correctives),
            'limit'       => self::MAX_TICKETS,
            'rules'       => $rules,
            'own'         => $rules->own($itemtype, $items_id),
            'can_config'  => self::canConfig(),
        ]);
    }

    private function start(): void
    {
        if (!Menu::isAvailable()) {
            throw new AccessDeniedHttpException();
        }
        Origin::sync();
    }

    private function period(Request $request, Rules $rules): Period
    {
        $query = $request->query;
        return Period::of($query->getString('periodo', $rules->period()), $query->getString('de'), $query->getString('ate'));
    }

    /**
     * O título só aparece para quem pode abrir o chamado.
     *
     * @param Maintenance[] $list
     * @return array{total: int, rows: array<int, array{maintenance: Maintenance, title: string, url: string}>}
     */
    private function withTickets(array $list): array
    {
        $rows = [];
        foreach (array_slice($list, 0, self::MAX_TICKETS) as $maintenance) {
            $ticket  = new Ticket();
            $visible = $maintenance->tickets_id > 0 && $ticket->can($maintenance->tickets_id, READ);
            $rows[]  = [
                'maintenance' => $maintenance,
                'title'       => $visible ? (string) $ticket->fields['name'] : $maintenance->name,
                'url'         => $visible ? Ticket::getFormURLWithID($maintenance->tickets_id) : '',
            ];
        }
        return ['total' => count($list), 'rows' => $rows];
    }

    private static function canConfig(): bool
    {
        return (bool) Session::haveRight('config', UPDATE);
    }
}
