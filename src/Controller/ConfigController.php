<?php

namespace GlpiPlugin\Painelmanutencao\Controller;

use Glpi\Controller\AbstractController;
use Glpi\Http\Firewall;
use Glpi\Http\RedirectResponse;
use Glpi\Security\Attribute\SecurityStrategy;
use GlpiPlugin\Painelmanutencao\Equipment;
use GlpiPlugin\Painelmanutencao\Period;
use GlpiPlugin\Painelmanutencao\Rules;
use InvalidArgumentException;
use Session;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Ticket;

/**
 * Regras do painel. Só entra quem pode alterar a configuração geral do GLPI.
 */
#[SecurityStrategy(Firewall::STRATEGY_ADMIN_ACCESS)]
final class ConfigController extends AbstractController
{
    private const MAX_TOLERANCE = 365;

    #[Route('/config', name: 'config', methods: ['GET'])]
    public function show(): Response
    {
        $rules = Rules::load();
        return $this->render('@painelmanutencao/config.html.twig', [
            'rules'       => $rules,
            'presets'     => array_diff_key(Period::PRESETS, ['livre' => true]),
            'types'       => Equipment::types(),
            'equipments'  => Equipment::describe(array_keys($rules->ofEquipments())),
            'selectable'  => array_keys(Ticket::getAllTypesForHelpdesk()),
            'max'         => self::MAX_TOLERANCE,
        ]);
    }

    /**
     * Endereço próprio e sem `methods: ['POST']`: até a versão 11.0.6, o GLPI compara todo envio
     * a plugins como se fosse GET. O POST é exigido aqui, porque o GLPI não confere o token
     * CSRF nos outros métodos.
     */
    #[Route('/config/salvar', name: 'config_save')]
    public function save(Request $request): Response
    {
        $back = self::url('/config');
        if ($request->getRealMethod() !== Request::METHOD_POST) {
            return new RedirectResponse($back);
        }
        $form = $request->request;
        try {
            $message = match ($form->getString('action')) {
                'general'   => $this->saveGeneral($form),
                'types'     => $this->saveTypes($form),
                'equipment' => $this->saveEquipment($form),
                'remove'    => $this->removeEquipment($form),
                default     => throw new BadRequestHttpException(),
            };
            Session::addMessageAfterRedirect(htmlescape($message));
        } catch (InvalidArgumentException $error) {
            Session::addMessageAfterRedirect(htmlescape($error->getMessage()), false, ERROR);
        }
        // Vindo da página do equipamento, volta para ela.
        $item = $form->getString('voltar');
        if (Equipment::parse($item) !== null) {
            $back = self::url('/equipamento?') . http_build_query(['item' => $item] + Period::of(
                $form->getString('periodo'),
                $form->getString('de'),
                $form->getString('ate')
            )->query());
        }
        return new RedirectResponse($back);
    }

    /** @param InputBag<mixed> $form */
    private function saveGeneral(InputBag $form): string
    {
        $period = $form->getString('period');
        Rules::saveGeneral([
            'tolerance'      => self::number($form->getString('tolerance'), self::MAX_TOLERANCE) ?? throw new InvalidArgumentException('Informe a tolerância, em dias.'),
            'goal'           => self::number($form->getString('goal'), 100) ?? throw new InvalidArgumentException('Informe a meta de aderência.'),
            'only_incidents' => (int) $form->getBoolean('only_incidents'),
            'with_unlinked'  => (int) $form->getBoolean('with_unlinked'),
            'period'         => isset(Period::PRESETS[$period]) && $period !== 'livre' ? $period : throw new BadRequestHttpException(),
        ]);
        return 'Regras gerais salvas.';
    }

    /** @param InputBag<mixed> $form */
    private function saveTypes(InputBag $form): string
    {
        // Confere tudo antes de gravar a primeira linha.
        $rules = [];
        foreach ($form->all('types') as $type) {
            $itemtype = is_array($type) ? (string) ($type['itemtype'] ?? '') : '';
            if (!Equipment::isType($itemtype)) {
                throw new BadRequestHttpException();
            }
            $rules[] = [
                $itemtype,
                0,
                empty($type['visible']) ? false : null,
                self::number((string) ($type['tolerance'] ?? ''), self::MAX_TOLERANCE),
                self::number((string) ($type['goal'] ?? ''), 100),
            ];
        }
        foreach ($rules as $rule) {
            Rules::saveSpecific(...$rule);
        }
        return 'Regras por tipo salvas.';
    }

    /** @param InputBag<mixed> $form */
    private function saveEquipment(InputBag $form): string
    {
        $key = Equipment::key($form->getString('itemtype'), $form->getInt('items_id'));
        $equipment = Equipment::describe([$key])[$key] ?? throw new InvalidArgumentException('Escolha o equipamento.');

        $visible   = match ($form->getString('visible')) {
            '1'     => true,
            '0'     => false,
            default => null,
        };
        $tolerance = self::number($form->getString('tolerance'), self::MAX_TOLERANCE);
        $goal      = self::number($form->getString('goal'), 100);
        Rules::saveSpecific($equipment['itemtype'], $equipment['items_id'], $visible, $tolerance, $goal);
        return $visible === null && $tolerance === null && $goal === null
            ? "\"{$equipment['name']}\" segue as regras do tipo."
            : "Regras de \"{$equipment['name']}\" salvas.";
    }

    /** @param InputBag<mixed> $form */
    private function removeEquipment(InputBag $form): string
    {
        [$itemtype, $items_id] = Equipment::parse($form->getString('item')) ?? throw new BadRequestHttpException();
        Rules::saveSpecific($itemtype, $items_id, null, null, null);
        return 'O equipamento voltou a seguir as regras do tipo.';
    }

    /** Vazio = herda a regra de cima. */
    private static function number(string $value, int $max): ?int
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (!ctype_digit($value) || (int) $value > $max) {
            throw new InvalidArgumentException("Use números inteiros de 0 a $max.");
        }
        return (int) $value;
    }

    private static function url(string $path): string
    {
        global $CFG_GLPI;

        return $CFG_GLPI['root_doc'] . '/plugins/painelmanutencao' . $path;
    }
}
