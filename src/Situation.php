<?php

namespace GlpiPlugin\Painelmanutencao;

/**
 * Situação de uma preventiva (as cinco primeiras) ou de uma corretiva.
 */
enum Situation: string
{
    case OnTime  = 'on_time';
    case Late    = 'late';
    case Missed  = 'missed';
    case Open    = 'open';
    case Planned = 'planned';

    case CorrectiveDone = 'corrective_done';
    case CorrectiveOpen = 'corrective_open';

    public function isPreventive(): bool
    {
        return $this !== self::CorrectiveDone && $this !== self::CorrectiveOpen;
    }

    public function label(): string
    {
        return match ($this) {
            self::OnTime         => 'Executada no prazo',
            self::Late           => 'Executada fora do prazo',
            self::Missed         => 'Não executada',
            self::Open           => 'Em aberto, no prazo',
            self::Planned        => 'Agendada',
            self::CorrectiveDone => 'Solucionada',
            self::CorrectiveOpen => 'Em aberto',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::OnTime, self::CorrectiveDone => 'ti-circle-check',
            self::Late                         => 'ti-clock-exclamation',
            self::Missed                       => 'ti-circle-x',
            self::Open, self::CorrectiveOpen   => 'ti-circle-dashed',
            self::Planned                      => 'ti-calendar',
        };
    }
}
