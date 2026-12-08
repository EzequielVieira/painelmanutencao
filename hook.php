<?php

/**
 * Instalação e desinstalação.
 *
 * @license GPL-3.0-or-later
 */

use GlpiPlugin\Painelmanutencao\Origin;
use GlpiPlugin\Painelmanutencao\Rules;

function plugin_painelmanutencao_install(): bool
{
    global $DB;

    $options = sprintf(
        'ENGINE=InnoDB DEFAULT CHARSET=%s COLLATE=%s ROW_FORMAT=DYNAMIC',
        DBConnection::getDefaultCharset(),
        DBConnection::getDefaultCollation()
    );
    $sign = DBConnection::getDefaultPrimaryKeySignOption();

    // De qual recorrente veio cada chamado. Quem não está aqui é corretiva.
    $DB->doQuery("CREATE TABLE IF NOT EXISTS `glpi_plugin_painelmanutencao_origins` (
        `id` int $sign NOT NULL AUTO_INCREMENT,
        `tickets_id` int $sign NOT NULL DEFAULT '0',
        `ticketrecurrents_id` int $sign NOT NULL DEFAULT '0',
        `logs_id` int $sign NOT NULL DEFAULT '0',
        `run_date` timestamp NULL DEFAULT NULL,
        `shift` int NOT NULL DEFAULT '0',
        PRIMARY KEY (`id`),
        UNIQUE KEY `tickets_id` (`tickets_id`),
        KEY `run` (`ticketrecurrents_id`, `run_date`),
        KEY `logs_id` (`logs_id`),
        KEY `shift` (`shift`)
    ) $options");

    // Regras próprias de um tipo (items_id = 0) ou de um equipamento. NULL = herda.
    $DB->doQuery("CREATE TABLE IF NOT EXISTS `glpi_plugin_painelmanutencao_rules` (
        `id` int $sign NOT NULL AUTO_INCREMENT,
        `itemtype` varchar(255) NOT NULL,
        `items_id` int $sign NOT NULL DEFAULT '0',
        `is_visible` tinyint DEFAULT NULL,
        `tolerance` int DEFAULT NULL,
        `goal` int DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `unicity` (`itemtype`, `items_id`),
        KEY `items_id` (`items_id`)
    ) $options");

    // Reconhece também as preventivas criadas antes da instalação.
    Origin::sync();

    return true;
}

function plugin_painelmanutencao_uninstall(): bool
{
    global $DB;

    foreach (['origins', 'rules'] as $name) {
        $DB->dropTable("glpi_plugin_painelmanutencao_$name", true);
    }
    Rules::clear();

    return true;
}
