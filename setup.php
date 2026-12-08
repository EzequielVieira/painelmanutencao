<?php

/**
 * Painel de Manutenção - plugin para GLPI 11
 *
 * Compara, por equipamento, as preventivas (chamados recorrentes) com as corretivas.
 *
 * @license GPL-3.0-or-later
 */

use Glpi\Plugin\Hooks;
use GlpiPlugin\Painelmanutencao\Menu;
use GlpiPlugin\Painelmanutencao\Origin;

define('PLUGIN_PAINELMANUTENCAO_VERSION', '1.0.0');

function plugin_version_painelmanutencao(): array
{
    return [
        'name'         => 'Painel de Manutenção',
        'version'      => PLUGIN_PAINELMANUTENCAO_VERSION,
        'author'       => 'Painel de Manutenção contributors',
        'license'      => 'GPLv3+',
        'homepage'     => '',
        'requirements' => [
            'glpi' => ['min' => '11.0.0', 'max' => '11.0.99'],
            'php'  => ['min' => '8.2'],
        ],
    ];
}

function plugin_init_painelmanutencao(): void
{
    global $PLUGIN_HOOKS;

    if (!Plugin::isPluginActive('painelmanutencao')) {
        return;
    }

    $PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['painelmanutencao'] = 'config';
    $PLUGIN_HOOKS[Hooks::MENU_TOADD]['painelmanutencao']  = ['helpdesk' => Menu::class];

    // O painel lê o histórico dos recorrentes ao abrir. Ler também aqui, a cada execução, evita
    // perder a origem dos chamados se o GLPI expurgar o histórico antes de alguém abrir o painel.
    $PLUGIN_HOOKS[Hooks::ITEM_UPDATE]['painelmanutencao'] = [
        TicketRecurrent::class => [Origin::class, 'sync'],
    ];
    $PLUGIN_HOOKS[Hooks::ITEM_PURGE]['painelmanutencao'] = [
        Ticket::class => [Origin::class, 'ticketPurged'],
    ];
}
