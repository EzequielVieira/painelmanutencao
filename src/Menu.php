<?php

namespace GlpiPlugin\Painelmanutencao;

use CommonGLPI;
use Session;

/**
 * Entrada "Painel de Manutenção" no menu Assistência.
 */
class Menu extends CommonGLPI
{
    public static function getTypeName($nb = 0)
    {
        return 'Painel de Manutenção';
    }

    /** Vê o painel quem já vê as estatísticas do GLPI. */
    public static function isAvailable(): bool
    {
        return Session::getCurrentInterface() === 'central' && Session::haveRight('statistic', READ);
    }

    public static function getMenuContent()
    {
        if (!self::isAvailable()) {
            return false;
        }
        return [
            'title' => self::getTypeName(),
            'page'  => '/plugins/painelmanutencao/',
            'icon'  => 'ti ti-chart-bar',
        ];
    }
}
